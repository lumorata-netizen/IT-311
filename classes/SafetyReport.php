<?php

require_once __DIR__ . '/../config/Database.php';

class SafetyReport
{
    private $connection;

    public function __construct()
    {
        $database = new Database();
        $this->connection = $database->connect();
    }

    public function create(
        int $guestId,
        int $bookingId,
        string $category,
        string $description,
        int $wantsRoomChange
    ): bool
    {
        $bookingStatement = $this->connection->prepare(
            "SELECT booking_id, room_id
             FROM bookings
             WHERE booking_id = ? AND guest_id = ?
               AND booking_status IN ('confirmed', 'checked_in')
               AND check_out > CURDATE()
             LIMIT 1"
        );
        $bookingStatement->bind_param('ii', $bookingId, $guestId);
        $bookingStatement->execute();
        $booking = $bookingStatement->get_result()->fetch_assoc();
        $bookingStatement->close();

        if (!$booking) {
            return false;
        }

        $statement = $this->connection->prepare(
            "INSERT INTO safety_reports
                (booking_id, guest_id, room_id, report_type, description, room_change_requested)
             VALUES (?, ?, ?, ?, ?, ?)"
        );
        $statement->bind_param(
            'iiissi',
            $bookingId,
            $guestId,
            $booking['room_id'],
            $category,
            $description,
            $wantsRoomChange
        );
        $created = $statement->execute();
        $statement->close();
        return $created;
    }

    public function getGuestReports($guestId)
    {
        $statement = $this->connection->prepare(
            "SELECT sr.report_id, sr.report_type AS category, sr.description,
                    sr.room_change_requested AS wants_room_change,
                    sr.status, sr.admin_notes AS admin_response,
                    sr.created_at, sr.resolved_at AS handled_at,
                    b.booking_reference, r.room_name AS reported_room,
                    p.property_name, current_room.room_name AS current_room
             FROM safety_reports sr
             INNER JOIN bookings b ON b.booking_id = sr.booking_id
             INNER JOIN rooms r ON r.room_id = sr.room_id
             INNER JOIN properties p ON p.property_id = r.property_id
             INNER JOIN rooms current_room ON current_room.room_id = b.room_id
             WHERE sr.guest_id = ?
             ORDER BY sr.created_at DESC"
        );
        $statement->bind_param('i', $guestId);
        $statement->execute();
        $reports = $statement->get_result()->fetch_all(MYSQLI_ASSOC);
        $statement->close();
        return $reports;
    }

    public function getAllReports()
    {
        $result = $this->connection->query(
            "SELECT sr.report_id, sr.booking_id, sr.report_type AS category,
                    sr.description,
                    sr.room_change_requested AS wants_room_change,
                    sr.status, sr.admin_notes AS admin_response,
                    sr.created_at, sr.resolved_at AS handled_at,
                    sr.transferred_to_room_id,
                    g.full_name AS guest_name, g.email AS guest_email,
                    b.booking_reference, b.check_in, b.check_out,
                    b.number_of_guests, r.room_name AS reported_room,
                    p.property_name, current_room.room_id AS current_room_id,
                    current_room.room_name AS current_room
             FROM safety_reports sr
             INNER JOIN users g ON g.user_id = sr.guest_id
             INNER JOIN bookings b ON b.booking_id = sr.booking_id
             INNER JOIN rooms r ON r.room_id = sr.room_id
             INNER JOIN properties p ON p.property_id = r.property_id
             INNER JOIN rooms current_room ON current_room.room_id = b.room_id
             ORDER BY FIELD(sr.status, 'pending', 'reviewed', 'resolved'),
                      sr.created_at DESC"
        );
        return $result->fetch_all(MYSQLI_ASSOC);
    }

    public function getAvailableRooms(int $bookingId): array
    {
        $statement = $this->connection->prepare(
            "SELECT candidate.room_id, candidate.room_name
             FROM bookings current_booking
             INNER JOIN rooms current_room ON current_room.room_id = current_booking.room_id
             INNER JOIN rooms candidate ON candidate.property_id = current_room.property_id
             INNER JOIN properties property ON property.property_id = candidate.property_id
             WHERE current_booking.booking_id = ?
               AND current_booking.booking_status IN ('confirmed', 'checked_in')
               AND current_booking.check_out > CURDATE()
               AND candidate.room_id <> current_booking.room_id
               AND candidate.room_status = 'available'
               AND candidate.capacity >= current_booking.number_of_guests
               AND property.property_status = 'approved'
               AND NOT EXISTS (
                   SELECT 1
                   FROM bookings other_booking
                   WHERE other_booking.room_id = candidate.room_id
                     AND other_booking.booking_id <> current_booking.booking_id
                     AND other_booking.booking_status IN ('pending', 'confirmed', 'checked_in')
                     AND other_booking.check_in < current_booking.check_out
                     AND other_booking.check_out > current_booking.check_in
               )
             ORDER BY candidate.room_name"
        );
        $statement->bind_param('i', $bookingId);
        $statement->execute();
        $rooms = $statement->get_result()->fetch_all(MYSQLI_ASSOC);
        $statement->close();
        return $rooms;
    }

    public function handle(
        int $reportId,
        int $adminId,
        string $status,
        string $response,
        int $targetRoomId
    ): array
    {
        if (!in_array($status, ['pending', 'reviewed', 'resolved'], true)) {
            return ['success' => false, 'message' => 'Select a valid report status.'];
        }

        $this->connection->begin_transaction();
        try {
            $reportStatement = $this->connection->prepare(
                "SELECT sr.booking_id, sr.room_change_requested AS wants_room_change,
                        sr.transferred_to_room_id,
                        b.room_id, b.check_in, b.check_out, b.number_of_guests,
                        b.booking_status
                 FROM safety_reports sr
                 INNER JOIN bookings b ON b.booking_id = sr.booking_id
                 WHERE sr.report_id = ?
                 FOR UPDATE"
            );
            $reportStatement->bind_param('i', $reportId);
            $reportStatement->execute();
            $report = $reportStatement->get_result()->fetch_assoc();
            $reportStatement->close();

            if (!$report) {
                $this->connection->rollback();
                return ['success' => false, 'message' => 'This report could not be found.'];
            }

            if ($targetRoomId > 0) {
                if (!(int) $report['wants_room_change']
                    || !in_array($report['booking_status'], ['confirmed', 'checked_in'], true)
                    || $report['check_out'] <= date('Y-m-d')) {
                    $this->connection->rollback();
                    return ['success' => false, 'message' => 'A room transfer was not requested or the confirmed stay has ended.'];
                }
                if ((int) $report['transferred_to_room_id'] > 0) {
                    $this->connection->rollback();
                    return ['success' => false, 'message' => 'This report already has a room transfer.'];
                }

                $roomStatement = $this->connection->prepare(
                    "SELECT candidate.room_id
                     FROM rooms current_room
                     INNER JOIN rooms candidate ON candidate.property_id = current_room.property_id
                     INNER JOIN properties property ON property.property_id = candidate.property_id
                     WHERE current_room.room_id = ?
                       AND candidate.room_id = ?
                       AND candidate.room_status = 'available'
                       AND candidate.capacity >= ?
                       AND property.property_status = 'approved'
                       AND NOT EXISTS (
                           SELECT 1
                           FROM bookings other_booking
                           WHERE other_booking.room_id = candidate.room_id
                             AND other_booking.booking_id <> ?
                             AND other_booking.booking_status IN ('pending', 'confirmed', 'checked_in')
                             AND other_booking.check_in < ?
                             AND other_booking.check_out > ?
                       )
                     FOR UPDATE"
                );
                $roomStatement->bind_param(
                    'iiiiss',
                    $report['room_id'],
                    $targetRoomId,
                    $report['number_of_guests'],
                    $report['booking_id'],
                    $report['check_out'],
                    $report['check_in']
                );
                $roomStatement->execute();
                $validRoom = $roomStatement->get_result()->fetch_assoc();
                $roomStatement->close();

                if (!$validRoom) {
                    $this->connection->rollback();
                    return ['success' => false, 'message' => 'That room is no longer available for these stay dates.'];
                }

                $bookingUpdate = $this->connection->prepare(
                    'UPDATE bookings SET room_id = ? WHERE booking_id = ? AND booking_status = ?'
                );
                $bookingUpdate->bind_param(
                    'iis',
                    $targetRoomId,
                    $report['booking_id'],
                    $report['booking_status']
                );
                $bookingUpdate->execute();
                if ($bookingUpdate->affected_rows !== 1) {
                    $bookingUpdate->close();
                    $this->connection->rollback();
                    return ['success' => false, 'message' => 'The booking changed before the transfer could be completed.'];
                }
                $bookingUpdate->close();
            }

            $update = $this->connection->prepare(
                "UPDATE safety_reports
                 SET status = ?, admin_notes = ?, resolved_by = ?,
                     resolved_at = CASE WHEN ? = 'resolved' THEN NOW() ELSE NULL END,
                     transferred_to_room_id = CASE WHEN ? > 0 THEN ? ELSE transferred_to_room_id END
                 WHERE report_id = ?"
            );
            $update->bind_param(
                'ssisiii',
                $status,
                $response,
                $adminId,
                $status,
                $targetRoomId,
                $targetRoomId,
                $reportId
            );
            $update->execute();
            $update->close();
            $this->connection->commit();
            return ['success' => true, 'message' => 'Safety report updated.'];
        } catch (Throwable $e) {
            $this->connection->rollback();
            error_log('Safety report update failed: ' . $e->getMessage());
            return ['success' => false, 'message' => 'Unable to update this report. Please try again.'];
        }
    }
}
