<?php

date_default_timezone_set('Asia/Manila');

require_once __DIR__ . '/../config/Database.php';

class Booking
{
    private $connection;

    public function __construct()
    {
        $database = new Database();
        $this->connection = $database->connect();
    }

    public function getRoomByListing(int $listingId): ?array
    {
        $sql = "SELECT r.room_id, r.room_name, r.price_per_night, r.capacity,
                       p.property_id, p.property_name, p.address, p.city
                FROM rooms r
                INNER JOIN properties p ON p.property_id = r.property_id
                WHERE r.room_id = ? AND p.property_status = 'approved'
                  AND r.room_status = 'available'
                LIMIT 1";

        $statement = $this->connection->prepare($sql);
        $statement->bind_param('i', $listingId);
        $statement->execute();
        $room = $statement->get_result()->fetch_assoc();
        $statement->close();
        return $room ?: null;
    }

    public function create(
        int $guestId,
        int $roomId,
        string $checkIn,
        string $checkOut,
        int $guests,
        string $paymentMethod,
        string $specialRequests,
        ?string $paymentReference = null,
        ?string $proofOfPayment = null
    ): array {
        if ($guestId < 1 || $roomId < 1 || empty($checkIn) || empty($checkOut)) {
            return ['success' => false, 'message' => 'Choose a stay and enter both stay dates.'];
        }

        $room = $this->getRoomByListing($roomId);
        if (!$room) {
            return ['success' => false, 'message' => 'The selected accommodation is unavailable.'];
        }

        $nights = self::calculateNights($checkIn, $checkOut);
        if ($nights === null) {
            return [
                'success' => false,
                'message' => 'Enter valid stay dates: check-in must be today or later, and check-out must be after check-in.'
            ];
        }
        if ($guests < 1 || $guests > (int) $room['capacity']) {
            return ['success' => false, 'message' => 'Number of guests exceeds room capacity.'];
        }
        if (!in_array($paymentMethod, ['cash', 'bank_transfer', 'other'], true)) {
            return ['success' => false, 'message' => 'Invalid payment method.'];
        }
        if (strlen($paymentReference ?? '') > 100 || strlen($specialRequests) > 2000) {
            return ['success' => false, 'message' => 'Payment reference or special request is too long.'];
        }

        $priceBreakdown = self::calculatePriceBreakdown(
            (float) $room['price_per_night'],
            $nights
        );
        $totalPrice = $priceBreakdown['total'];
        $reference = 'HM-' . strtoupper(bin2hex(random_bytes(5)));
        $message = 'Booking submitted successfully.';
        if ($priceBreakdown['discount_percentage'] > 0) {
            $message .= ' A ' . number_format($priceBreakdown['discount_percentage'], 0)
                . '% long-stay discount saved you ₱'
                . number_format($priceBreakdown['discount_amount'], 2) . '.';
        }

        $this->connection->begin_transaction();

        try {
            $sql = "INSERT INTO bookings
                    (booking_reference, guest_id, room_id, check_in, check_out,
                     number_of_guests, price_per_night, total_price,
                     discount_percentage, discount_amount,
                     booking_status, special_requests)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending', ?)";
            $statement = $this->connection->prepare($sql);
            $statement->bind_param(
                'siissidddds',
                $reference,
                $guestId,
                $roomId,
                $checkIn,
                $checkOut,
                $guests,
                $room['price_per_night'],
                $totalPrice,
                $priceBreakdown['discount_percentage'],
                $priceBreakdown['discount_amount'],
                $specialRequests
            );
            $statement->execute();
            $bookingId = $statement->insert_id;
            $statement->close();

            $paymentSql = "INSERT INTO payments
                           (booking_id, amount, payment_method, payment_reference,
                            proof_of_payment, payment_status)
                           VALUES (?, ?, ?, ?, ?, 'pending')";
            $paymentStatement = $this->connection->prepare($paymentSql);
            $paymentStatement->bind_param(
                'idsss',
                $bookingId,
                $totalPrice,
                $paymentMethod,
                $paymentReference,
                $proofOfPayment
            );
            $paymentStatement->execute();
            $paymentStatement->close();

            $this->connection->commit();
            return [
                'success' => true,
                'message' => $message,
                'booking_reference' => $reference,
                'subtotal' => $priceBreakdown['subtotal'],
                'discount_percentage' => $priceBreakdown['discount_percentage'],
                'discount_amount' => $priceBreakdown['discount_amount'],
                'total_price' => $totalPrice
            ];
        } catch (Throwable $e) {
            $this->connection->rollback();
            error_log($e->getMessage());
            return ['success' => false, 'message' => 'Unable to save the booking.'];
        }
    }

    public static function calculateNights(string $checkIn, string $checkOut): ?int
    {
        $checkInDate = self::parseDate($checkIn);
        $checkOutDate = self::parseDate($checkOut);
        $today = new DateTimeImmutable('today', new DateTimeZone('Asia/Manila'));

        if (
            $checkInDate === null
            || $checkOutDate === null
            || $checkInDate < $today
            || $checkOutDate <= $checkInDate
        ) {
            return null;
        }

        return (int) $checkInDate->diff($checkOutDate)->days;
    }

    public static function discountPercentageForNights(int $nights): float
    {
        if ($nights >= 10) {
            return 20.0;
        } elseif ($nights > 5) {
            return 10.0;
        }

        return 0.0;
    }

    public static function calculatePriceBreakdown(float $pricePerNight, int $nights): array
    {
        if ($pricePerNight < 0 || $nights < 1) {
            throw new InvalidArgumentException('Price must be non-negative and nights must be positive.');
        }

        $subtotal = round($pricePerNight * $nights, 2);
        $discountPercentage = self::discountPercentageForNights($nights);
        $discountAmount = round($subtotal * ($discountPercentage / 100), 2);

        return [
            'subtotal' => $subtotal,
            'discount_percentage' => $discountPercentage,
            'discount_amount' => $discountAmount,
            'total' => round($subtotal - $discountAmount, 2)
        ];
    }

    private static function parseDate(string $value): ?DateTimeImmutable
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        $errors = DateTimeImmutable::getLastErrors();

        if (
            $date === false
            || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))
            || $date->format('Y-m-d') !== $value
        ) {
            return null;
        }

        return $date;
    }

    public function getGuestBookings(int $guestId): array
    {
        $sql = "SELECT b.booking_id, b.booking_reference, b.check_in, b.check_out,
                       DATEDIFF(b.check_out, b.check_in) AS nights,
                       b.number_of_guests, b.price_per_night, b.total_price,
                       b.discount_percentage, b.discount_amount, b.booking_status,
                       b.special_requests, p.property_name, r.room_name,
                       CASE
                           WHEN b.booking_status IN ('confirmed', 'checked_in')
                             AND b.check_out > CURDATE()
                           THEN 1 ELSE 0
                       END AS is_reportable_stay,
                       pay.payment_method, pay.payment_reference, pay.payment_status
                FROM bookings b
                INNER JOIN rooms r ON r.room_id = b.room_id
                INNER JOIN properties p ON p.property_id = r.property_id
                LEFT JOIN payments pay ON pay.booking_id = b.booking_id
                WHERE b.guest_id = ?
                ORDER BY b.created_at DESC";
        $statement = $this->connection->prepare($sql);
        $statement->bind_param('i', $guestId);
        $statement->execute();
        $result = $statement->get_result();
        $rows = $result->fetch_all(MYSQLI_ASSOC);
        $statement->close();
        return $rows;
    }
}