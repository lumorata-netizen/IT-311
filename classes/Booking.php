<<<<<<< HEAD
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

    public function getRoomByListing($listingId)
    {
        $listingId = (int) $listingId;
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

    public function create($guestId, $roomId, $checkIn, $checkOut, $guests, $paymentMethod, $specialRequests, $paymentReference = null, $proofOfPayment = null)
    {
        $room = $this->getRoomByListing($roomId);
        if (!$room) {
            return ['success' => false, 'message' => 'The selected accommodation is unavailable.'];
        }

        $checkInTime = strtotime($checkIn);
        $checkOutTime = strtotime($checkOut);
        $today = strtotime(date('Y-m-d'));

        $checkInDate = DateTime::createFromFormat('Y-m-d', $checkIn);
        $checkOutDate = DateTime::createFromFormat('Y-m-d', $checkOut);
        $validCheckInFormat = $checkInDate
            && $checkInDate->format('Y-m-d') === $checkIn;
        $validCheckOutFormat = $checkOutDate
            && $checkOutDate->format('Y-m-d') === $checkOut;

        if (!$validCheckInFormat || !$validCheckOutFormat
            || !$checkInTime || !$checkOutTime || $checkInTime < $today) {
            return ['success' => false, 'message' => 'Check-in must be today or a future date.'];
        }
        if ($checkOutTime <= $checkInTime) {
            return ['success' => false, 'message' => 'Check-out must be after check-in.'];
        }
        if ($guests < 1 || $guests > (int) $room['capacity']) {
            return ['success' => false, 'message' => 'Number of guests exceeds room capacity.'];
        }
        if (!in_array($paymentMethod, ['cash', 'bank_transfer', 'other'], true)) {
            return ['success' => false, 'message' => 'Invalid payment method.'];
        }

        $nights = (int) (($checkOutTime - $checkInTime) / 86400);
        $totalPrice = $nights * (float) $room['price_per_night'];
        $reference = 'HM-' . strtoupper(bin2hex(random_bytes(5)));

        $this->connection->begin_transaction();

        try {
            $sql = "INSERT INTO bookings
                    (booking_reference, guest_id, room_id, check_in, check_out,
                     number_of_guests, price_per_night, total_price,
                     booking_status, special_requests)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'pending', ?)";
            $statement = $this->connection->prepare($sql);
            $statement->bind_param(
                'siissidds',
                $reference,
                $guestId,
                $roomId,
                $checkIn,
                $checkOut,
                $guests,
                $room['price_per_night'],
                $totalPrice,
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
                'message' => 'Booking submitted successfully.',
                'booking_reference' => $reference,
                'total_price' => $totalPrice
            ];
        } catch (Throwable $e) {
            $this->connection->rollback();
            error_log($e->getMessage());
            return ['success' => false, 'message' => 'Unable to save the booking.'];
        }
    }

    public function getGuestBookings($guestId)
    {
        $sql = "SELECT b.booking_id, b.booking_reference, b.check_in, b.check_out,
                       DATEDIFF(b.check_out, b.check_in) AS nights,
                       b.number_of_guests, b.total_price, b.booking_status,
                       b.special_requests, p.property_name, r.room_name,
                       CASE
                           WHEN b.booking_status IN ('confirmed', 'checked_in')
                             AND b.check_in <= CURDATE() AND b.check_out > CURDATE()
                           THEN 1 ELSE 0
                       END AS is_active_stay,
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
=======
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

    public function getRoomByListing($listingId)
    {
        $listingId = (int) $listingId;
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

    public function create($guestId, $roomId, $checkIn, $checkOut, $guests, $paymentMethod, $specialRequests, $paymentReference = null, $proofOfPayment = null)
    {
        $room = $this->getRoomByListing($roomId);
        if (!$room) {
            return ['success' => false, 'message' => 'The selected accommodation is unavailable.'];
        }

        $checkInTime = strtotime($checkIn);
        $checkOutTime = strtotime($checkOut);
        $today = strtotime(date('Y-m-d'));

        $checkInDate = DateTime::createFromFormat('Y-m-d', $checkIn);
        $checkOutDate = DateTime::createFromFormat('Y-m-d', $checkOut);
        $validCheckInFormat = $checkInDate
            && $checkInDate->format('Y-m-d') === $checkIn;
        $validCheckOutFormat = $checkOutDate
            && $checkOutDate->format('Y-m-d') === $checkOut;

        if (!$validCheckInFormat || !$validCheckOutFormat
            || !$checkInTime || !$checkOutTime || $checkInTime < $today) {
            return ['success' => false, 'message' => 'Check-in must be today or a future date.'];
        }
        if ($checkOutTime <= $checkInTime) {
            return ['success' => false, 'message' => 'Check-out must be after check-in.'];
        }
        if ($guests < 1 || $guests > (int) $room['capacity']) {
            return ['success' => false, 'message' => 'Number of guests exceeds room capacity.'];
        }
        if (!in_array($paymentMethod, ['cash', 'bank_transfer', 'other'], true)) {
            return ['success' => false, 'message' => 'Invalid payment method.'];
        }

        $nights = (int) (($checkOutTime - $checkInTime) / 86400);
        $totalPrice = $nights * (float) $room['price_per_night'];
        $reference = 'HM-' . strtoupper(bin2hex(random_bytes(5)));

        $this->connection->begin_transaction();

        try {
            $sql = "INSERT INTO bookings
                    (booking_reference, guest_id, room_id, check_in, check_out,
                     number_of_guests, price_per_night, total_price,
                     booking_status, special_requests)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'pending', ?)";
            $statement = $this->connection->prepare($sql);
            $statement->bind_param(
                'siissidds',
                $reference,
                $guestId,
                $roomId,
                $checkIn,
                $checkOut,
                $guests,
                $room['price_per_night'],
                $totalPrice,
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
                'message' => 'Booking submitted successfully.',
                'booking_reference' => $reference,
                'total_price' => $totalPrice
            ];
        } catch (Throwable $e) {
            $this->connection->rollback();
            error_log($e->getMessage());
            return ['success' => false, 'message' => 'Unable to save the booking.'];
        }
    }

    public function getGuestBookings($guestId)
    {
        $sql = "SELECT b.booking_id, b.booking_reference, b.check_in, b.check_out,
                       DATEDIFF(b.check_out, b.check_in) AS nights,
                       b.number_of_guests, b.total_price, b.booking_status,
                       b.special_requests, p.property_name, r.room_name,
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
>>>>>>> ff4a8b4c497e59c6c5fac6925094ce196f914a17
