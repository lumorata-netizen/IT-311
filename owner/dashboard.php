<<<<<<< HEAD

<?php

date_default_timezone_set('Asia/Manila');

require_once __DIR__ . '/../classes/Auth.php';
require_once __DIR__ . '/../classes/StayImage.php';
require_once __DIR__ . '/../config/Database.php';

$auth = new Auth();

// Protect owner dashboard
if (!$auth->isLoggedIn()) {
    header('Location: ../login.php');
    exit;
}

// Only property owners can access this page
if (!$auth->hasRole('owner')) {

    $user = $auth->getUser();

    if ($user['role'] === 'guest') {
        header('Location: ../guest/dashboard.php');
    } elseif ($user['role'] === 'admin') {
        header('Location: ../admin/dashboard.php');
    } else {
        header('Location: ../login.php');
    }

    exit;
}

$user = $auth->getUser();
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['csrf_token'];

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$properties = [];
$reservations = [];
$rooms = [];
$guestAvailableRooms = [];
$upcomingReservations = [];
$stats = [
    'properties' => 0,
    'reservations' => 0,
    'pending_reservations' => 0,
    'available_rooms' => 0,
    'booking_value' => 0.0,
    'verified_payments' => 0
];
$paymentSummary = [
    'pending' => 0.0,
    'verified' => 0.0,
    'rejected' => 0.0
];

try {
    $database = new Database();
    $connection = $database->connect();
    $ownerId = (int) $user['id'];

    $propertyStatement = $connection->prepare(
        "SELECT p.property_name, p.address, p.property_status, p.property_image,
                MIN(r.price_per_night) AS price,
                COUNT(DISTINCT r.room_id) AS room_count,
                COUNT(DISTINCT b.booking_id) AS reservation_count
         FROM properties p
         LEFT JOIN rooms r ON r.property_id = p.property_id
         LEFT JOIN bookings b ON b.room_id = r.room_id
         WHERE p.owner_id = ?
         GROUP BY p.property_id, p.property_name, p.address,
                  p.property_status, p.property_image
         ORDER BY p.created_at DESC"
    );
    $propertyStatement->bind_param('i', $ownerId);
    $propertyStatement->execute();
    $propertyResult = $propertyStatement->get_result();
    if ($propertyResult) {
        while ($row = $propertyResult->fetch_assoc()) {
            $properties[] = [
                'name' => $row['property_name'],
                'location' => $row['address'],
                'type' => 'Accommodation',
                'price' => (float) ($row['price'] ?: 0),
                'status' => ucfirst($row['property_status']),
                'image' => StayImage::forProperty(
                    $row['property_name'],
                    $row['property_image']
                ),
                'rooms' => (int) $row['room_count'],
                'reservations' => (int) $row['reservation_count']
            ];
        }
    }
    $propertyStatement->close();

    $roomStatement = $connection->prepare(
        "SELECT r.room_name, r.price_per_night, r.capacity, r.room_status,
                p.property_name, p.address
         FROM rooms r
         INNER JOIN properties p ON p.property_id = r.property_id
         WHERE p.owner_id = ?
         ORDER BY p.property_name, r.room_name"
    );
    $roomStatement->bind_param('i', $ownerId);
    $roomStatement->execute();
    $roomResult = $roomStatement->get_result();
    while ($row = $roomResult->fetch_assoc()) {
        $rooms[] = [
            'name' => $row['room_name'],
            'property' => $row['property_name'],
            'location' => $row['address'],
            'price' => (float) $row['price_per_night'],
            'capacity' => (int) $row['capacity'],
            'status' => $row['room_status']
        ];
    }
    $roomStatement->close();

    $availableRoomStatement = $connection->prepare(
        "SELECT r.room_name, r.price_per_night, r.capacity,
                p.property_name, p.address
         FROM rooms r
         INNER JOIN properties p ON p.property_id = r.property_id
         WHERE p.owner_id = ?
           AND p.property_status = 'approved'
           AND r.room_status = 'available'
         ORDER BY p.property_name, r.room_name"
    );
    $availableRoomStatement->bind_param('i', $ownerId);
    $availableRoomStatement->execute();
    $availableRoomResult = $availableRoomStatement->get_result();
    while ($row = $availableRoomResult->fetch_assoc()) {
        $guestAvailableRooms[] = [
            'name' => $row['room_name'],
            'property' => $row['property_name'],
            'location' => $row['address'],
            'price' => (float) $row['price_per_night'],
            'capacity' => (int) $row['capacity']
        ];
    }
    $availableRoomStatement->close();

    $reservationSql = "SELECT b.booking_id, b.booking_reference,
                              b.number_of_guests, b.special_requests,
                              g.full_name AS guest_name, p.property_name,
                              r.room_name, b.check_in, b.check_out,
                              DATEDIFF(b.check_out, b.check_in) AS nights,
                              b.total_price, b.booking_status,
                              pay.payment_method, pay.payment_reference,
                              pay.payment_status
                       FROM bookings b
                       INNER JOIN users g ON g.user_id = b.guest_id
                       INNER JOIN rooms r ON r.room_id = b.room_id
                       INNER JOIN properties p ON p.property_id = r.property_id
                       LEFT JOIN payments pay ON pay.booking_id = b.booking_id
                       WHERE p.owner_id = ?
                       ORDER BY b.created_at DESC";
    $statement = $connection->prepare($reservationSql);
    $statement->bind_param('i', $ownerId);
    $statement->execute();
    $reservationResult = $statement->get_result();
    while ($row = $reservationResult->fetch_assoc()) {
        $reservations[] = [
            'id' => (int) $row['booking_id'],
            'reference' => $row['booking_reference'],
            'guest' => $row['guest_name'],
            'property' => $row['property_name'],
            'room' => $row['room_name'],
            'date' => date('M j', strtotime($row['check_in'])) . '–' . date('M j, Y', strtotime($row['check_out'])),
            'check_in' => $row['check_in'],
            'check_out' => $row['check_out'],
            'nights' => (int) $row['nights'],
            'guests' => (int) $row['number_of_guests'],
            'amount' => (float) $row['total_price'],
            'status' => ucfirst($row['booking_status']),
            'payment_method' => $row['payment_method'] ? ucwords(str_replace('_', ' ', $row['payment_method'])) : 'Not recorded',
            'payment_reference' => $row['payment_reference'] ?: '—',
            'payment_status' => $row['payment_status'] ? ucfirst($row['payment_status']) : 'Not recorded',
            'special_requests' => $row['special_requests'] ?: '—'
        ];
    }
    $statement->close();

    foreach ($reservations as $reservation) {
        if ($reservation['check_out'] >= date('Y-m-d')
            && in_array(strtolower($reservation['status']), ['pending', 'confirmed'], true)) {
            $upcomingReservations[] = $reservation;
        }
    }

    $stats['properties'] = count($properties);
    $stats['reservations'] = count($reservations);
    $stats['pending_reservations'] = count(array_filter(
        $reservations,
        static function ($reservation) {
            return strtolower($reservation['status']) === 'pending';
        }
    ));
    $stats['available_rooms'] = count($guestAvailableRooms);
    $stats['booking_value'] = array_sum(array_map(
        static function ($reservation) {
            return in_array(strtolower($reservation['status']), ['pending', 'confirmed', 'checked_in', 'completed'], true)
                ? $reservation['amount']
                : 0;
        },
        $reservations
    ));

    $paymentStatement = $connection->prepare(
        "SELECT pay.payment_status, COALESCE(SUM(pay.amount), 0) AS total_amount
         FROM payments pay
         INNER JOIN bookings b ON b.booking_id = pay.booking_id
         INNER JOIN rooms r ON r.room_id = b.room_id
         INNER JOIN properties p ON p.property_id = r.property_id
         WHERE p.owner_id = ?
         GROUP BY pay.payment_status"
    );
    $paymentStatement->bind_param('i', $ownerId);
    $paymentStatement->execute();
    $paymentResult = $paymentStatement->get_result();
    while ($row = $paymentResult->fetch_assoc()) {
        if (array_key_exists($row['payment_status'], $paymentSummary)) {
            $paymentSummary[$row['payment_status']] = (float) $row['total_amount'];
        }
    }
    $paymentStatement->close();
    $stats['verified_payments'] = $paymentSummary['verified'];
} catch (Throwable $e) {
    error_log($e->getMessage());
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>StayScape | Owner Dashboard</title>

<style>

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

:root {
    --background: #f8f7f3;
    --white: #ffffff;
    --dark: #252820;
    --muted: #85867e;
    --gold: #b69a69;
    --border: #eae8e1;
    --cream: #eeece4;
    --sidebar: #ffffff;
}

html {
    scroll-behavior: smooth;
}

body {
    font-family: 'DM Sans', sans-serif;
    background: var(--background);
    color: var(--dark);
}

a {
    text-decoration: none;
    color: inherit;
}

/* SIDEBAR */

.sidebar {
    width: 250px;
    height: 100vh;
    position: fixed;
    top: 0;
    left: 0;
    background: var(--sidebar);
    border-right: 1px solid var(--border);
    padding: 30px 20px;
    display: flex;
    flex-direction: column;
    z-index: 100;
}

.logo {
    font-family: 'Playfair Display', serif;
    font-size: 27px;
    font-weight: 700;
    margin: 0 10px 45px;
    letter-spacing: -1px;
}

.logo span {
    color: var(--gold);
}

.sidebar-label {
    font-size: 10px;
    color: var(--muted);
    letter-spacing: 2px;
    font-weight: 700;
    margin: 0 12px 15px;
}

.sidebar-nav {
    display: flex;
    flex-direction: column;
    gap: 7px;
}

.sidebar-nav a {
    padding: 13px 14px;
    border-radius: 7px;
    font-size: 13px;
    color: #73746d;
    transition: .2s;
}

.sidebar-nav a:hover,
.sidebar-nav a.active {
    background: var(--cream);
    color: var(--dark);
}

.sidebar-nav a.active {
    font-weight: 700;
    border-left: 3px solid var(--gold);
}

.sidebar-nav a span {
    margin-right: 12px;
}

.sidebar-bottom {
    margin-top: auto;
    border-top: 1px solid var(--border);
    padding-top: 20px;
}

.owner-profile {
    display: flex;
    align-items: center;
    gap: 11px;
    margin: 10px;
}

.avatar {
    width: 39px;
    height: 39px;
    background: var(--cream);
    color: #756548;
    border-radius: 50%;
    display: flex;
    justify-content: center;
    align-items: center;
    font-weight: 700;
}

.owner-profile strong {
    font-size: 12px;
    display: block;
}

.owner-profile small {
    color: var(--muted);
    font-size: 10px;
}

.logout {
    display: block;
    margin: 15px 10px 0;
    font-size: 12px;
    color: #9b6259;
}

/* MAIN */

.main {
    margin-left: 250px;
    padding: 35px 4%;
}

.topbar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 35px;
}

.topbar small {
    color: var(--muted);
    font-size: 11px;
}

.topbar h2 {
    font-family: 'Playfair Display', serif;
    font-size: 28px;
    font-weight: 500;
    margin-top: 5px;
}

.topbar-right {
    display: flex;
    align-items: center;
    gap: 18px;
}

.role-label {
    background: var(--cream);
    color: #786849;
    padding: 9px 13px;
    border-radius: 6px;
    font-size: 11px;
}

/* WELCOME */

.welcome {
    background:
        linear-gradient(90deg, rgba(25, 28, 25, .78), rgba(25, 28, 25, .2)),
        url('../img/hotelbc.jpg') center/cover;
    color: white;
    padding: 43px;
    border-radius: 12px;
    margin-bottom: 30px;
}

.welcome-label {
    color: #d8c5a0;
    font-size: 10px;
    letter-spacing: 2px;
    font-weight: 700;
    margin-bottom: 12px;
}

.welcome h1 {
    font-family: 'Playfair Display', serif;
    font-size: 34px;
    font-weight: 500;
    margin-bottom: 10px;
}

.welcome p {
    color: #e5e4df;
    font-size: 12px;
    line-height: 1.7;
}

/* STATISTICS */

.stats-grid {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 17px;
    margin-bottom: 45px;
}

.stat-card {
    background: white;
    padding: 23px;
    border: 1px solid var(--border);
    border-radius: 9px;
}

.stat-icon {
    font-size: 20px;
    margin-bottom: 15px;
}

.stat-card small {
    display: block;
    color: var(--muted);
    font-size: 11px;
    margin-bottom: 8px;
}

.stat-card h3 {
    font-size: 27px;
    font-weight: 600;
}

.stat-note {
    color: var(--gold);
    font-size: 10px;
    margin-top: 7px;
}

/* SECTION */

.section {
    margin-bottom: 48px;
    scroll-margin-top: 25px;
}

.section-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 22px;
}

.section-label {
    color: var(--gold);
    font-size: 10px;
    letter-spacing: 2px;
    font-weight: 700;
    margin-bottom: 8px;
}

.section-header h2 {
    font-family: 'Playfair Display', serif;
    font-size: 27px;
    font-weight: 500;
}

.section-link {
    color: var(--gold);
    font-size: 11px;
}

/* PROPERTIES */

.property-grid {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 20px;
}

.property-card {
    background: white;
    border: 1px solid var(--border);
    border-radius: 10px;
    overflow: hidden;
}

.property-image {
    height: 175px;
    position: relative;
    background: linear-gradient(135deg, #d6c6a9, #716b57);
}

.property-image img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.status {
    position: absolute;
    top: 13px;
    left: 13px;
    padding: 7px 11px;
    border-radius: 5px;
    font-size: 10px;
    font-weight: 600;
    background: white;
}

.status.active {
    color: #427b58;
}

.status.approved {
    color: #427b58;
}

.status.inactive,
.status.suspended {
    color: #9a4545;
}

.status.pending {
    color: #a47b36;
}

.property-info {
    padding: 17px;
}

.property-info small {
    color: var(--muted);
    font-size: 10px;
}

.property-info h3 {
    font-family: 'Playfair Display', serif;
    font-size: 18px;
    margin: 8px 0;
}

.property-price {
    border-top: 1px solid var(--border);
    padding-top: 13px;
    margin-top: 13px;
    font-size: 15px;
    font-weight: 700;
}

.property-price span {
    color: var(--muted);
    font-size: 10px;
    font-weight: 400;
}

.property-meta {
    display: flex;
    justify-content: space-between;
    gap: 12px;
    margin-top: 12px;
    padding-top: 12px;
    border-top: 1px solid var(--border);
    color: var(--muted);
    font-size: 11px;
}

/* TABLE */

.table-container {
    background: white;
    border: 1px solid var(--border);
    border-radius: 10px;
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
    min-width: 650px;
}

th {
    text-align: left;
    background: #f5f4ef;
    padding: 16px;
    color: var(--muted);
    font-size: 10px;
    letter-spacing: 1px;
    font-weight: 700;
}

td {
    padding: 17px 16px;
    border-top: 1px solid var(--border);
    font-size: 11px;
}

td strong {
    font-weight: 600;
}

.badge {
    display: inline-block;
    padding: 6px 10px;
    border-radius: 5px;
    font-size: 10px;
}

.badge.pending {
    background: #f8f0df;
    color: #98743b;
}

.badge.confirmed {
    background: #e8f3e9;
    color: #467c50;
}

.booking-action {
    border: 1px solid var(--border);
    background: white;
    border-radius: 5px;
    padding: 6px 8px;
    margin-left: 4px;
    cursor: pointer;
    font-size: 10px;
}

.booking-list {
    display: grid;
    gap: 16px;
}

.booking-card {
    overflow: hidden;
    background: var(--white);
    border: 1px solid var(--border);
    border-radius: 10px;
}

.booking-card-header {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 20px;
    padding: 20px 22px;
    border-bottom: 1px solid var(--border);
}

.booking-card-reference {
    display: block;
    margin-bottom: 7px;
    color: var(--muted);
    font-size: 10px;
    font-weight: 700;
    letter-spacing: .8px;
}

.booking-card-header h3 {
    margin-bottom: 5px;
    font-family: 'Playfair Display', serif;
    font-size: 19px;
}

.booking-subtitle {
    color: var(--muted);
    font-size: 12px;
}

.booking-card-heading {
    display: flex;
    align-items: center;
    gap: 10px;
}

.booking-card-total {
    text-align: right;
    white-space: nowrap;
}

.booking-card-total small {
    display: block;
    margin-bottom: 4px;
    color: var(--muted);
    font-size: 10px;
    text-transform: uppercase;
}

.booking-card-total strong {
    font-size: 17px;
}

.owner-booking-status {
    display: inline-block;
    padding: 6px 10px;
    border-radius: 20px;
    background: #f8f0df;
    color: #98743b;
    font-size: 10px;
    font-weight: 700;
    text-transform: capitalize;
}

.owner-booking-status.confirmed,
.owner-booking-status.completed,
.owner-booking-status.checked_in {
    background: #e8f3e9;
    color: #467c50;
}

.owner-booking-status.rejected,
.owner-booking-status.cancelled {
    background: #f8eaea;
    color: #9a4545;
}

.booking-details {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 10px;
    padding: 16px 22px;
}

.booking-detail {
    min-width: 0;
    padding: 12px;
    border-radius: 7px;
    background: #faf9f6;
}

.booking-detail span {
    display: block;
    margin-bottom: 6px;
    color: var(--muted);
    font-size: 9px;
    font-weight: 700;
    letter-spacing: .6px;
    text-transform: uppercase;
}

.booking-detail strong {
    display: block;
    overflow-wrap: anywhere;
    font-size: 11px;
    line-height: 1.5;
}

.booking-detail small {
    display: block;
    margin-top: 4px;
    color: var(--muted);
    font-size: 10px;
    line-height: 1.5;
}

.booking-request {
    margin: 0 22px 18px;
    padding: 12px 14px;
    border-left: 3px solid var(--gold);
    border-radius: 0 7px 7px 0;
    background: #faf9f6;
}

.booking-request span {
    display: block;
    margin-bottom: 5px;
    color: var(--muted);
    font-size: 9px;
    font-weight: 700;
    letter-spacing: .6px;
    text-transform: uppercase;
}

.booking-request p {
    font-size: 11px;
    line-height: 1.6;
    overflow-wrap: anywhere;
}

.booking-card-actions {
    display: flex;
    justify-content: flex-end;
    gap: 8px;
    padding: 0 22px 18px;
}

.booking-action {
    margin: 0;
    padding: 8px 12px;
    font-weight: 600;
}

.booking-action[data-action="confirmed"] {
    border-color: #467c50;
    background: #467c50;
    color: white;
}

.booking-action[data-action="rejected"] {
    color: #9a4545;
}

.room-status {
    display: inline-block;
    padding: 5px 8px;
    border-radius: 15px;
    background: #e8f3e9;
    color: #467c50;
    font-size: 10px;
    text-transform: capitalize;
}

.room-status.unavailable,
.room-status.maintenance {
    background: #f8eaea;
    color: #9a4545;
}

.availability-list {
    display: grid;
    gap: 10px;
}

.availability-section-title {
    margin: 20px 0 12px;
    color: var(--muted);
    font-size: 10px;
    font-weight: 700;
    letter-spacing: .8px;
    text-transform: uppercase;
}

.available-room-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 14px;
}

.available-room-card {
    padding: 17px;
    background: var(--white);
    border: 1px solid var(--border);
    border-radius: 9px;
}

.available-room-card h3 {
    margin: 9px 0 4px;
    font-family: 'Playfair Display', serif;
    font-size: 17px;
}

.available-room-card p {
    color: var(--muted);
    font-size: 11px;
}

.available-room-card .room-status {
    float: right;
}

.available-room-meta {
    display: flex;
    justify-content: space-between;
    gap: 10px;
    margin-top: 14px;
    padding-top: 12px;
    border-top: 1px solid var(--border);
    font-size: 11px;
}

.available-room-meta strong {
    font-size: 13px;
}

.available-room-meta small {
    display: block;
    margin-top: 3px;
    color: var(--muted);
    font-size: 10px;
}

.availability-row {
    display: grid;
    grid-template-columns: minmax(130px, 1.2fr) minmax(150px, 1.4fr) minmax(130px, 1fr) auto;
    align-items: center;
    gap: 16px;
    padding: 15px 18px;
    background: var(--white);
    border: 1px solid var(--border);
    border-radius: 8px;
    font-size: 12px;
}

.availability-row small {
    display: block;
    margin-top: 4px;
    color: var(--muted);
    font-size: 10px;
}

.payment-summary {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 16px;
}

.payment-summary-card {
    padding: 20px;
    background: var(--white);
    border: 1px solid var(--border);
    border-radius: 9px;
}

.payment-summary-card span {
    display: block;
    margin-bottom: 8px;
    color: var(--muted);
    font-size: 10px;
    font-weight: 700;
    letter-spacing: .6px;
    text-transform: uppercase;
}

.payment-summary-card strong {
    font-size: 20px;
}

.payment-summary-note {
    margin-top: 13px;
    color: var(--muted);
    font-size: 11px;
}

/* PLACEHOLDER */

.placeholder {
    background: white;
    border: 1px solid var(--border);
    padding: 35px;
    border-radius: 10px;
}

.placeholder p {
    color: var(--muted);
    font-size: 12px;
    line-height: 1.8;
}

/* FOOTER */

footer {
    border-top: 1px solid var(--border);
    padding: 22px 0;
    color: var(--muted);
    font-size: 10px;
}

/* RESPONSIVE */

@media(max-width: 1150px) {

    .stats-grid {
        grid-template-columns: repeat(2, 1fr);
    }

    .property-grid {
        grid-template-columns: repeat(2, 1fr);
    }

    .available-room-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

}

@media(max-width: 850px) {

    .sidebar {
        width: 190px;
    }

    .main {
        margin-left: 190px;
    }

    .property-grid {
        grid-template-columns: 1fr;
    }

    .booking-details {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

}

@media(max-width: 600px) {

    .sidebar {
        position: relative;
        width: 100%;
        height: auto;
        padding: 18px;
    }

    .logo {
        margin-bottom: 20px;
    }

    .sidebar-nav {
        display: grid;
        grid-template-columns: repeat(2, 1fr);
    }

    .sidebar-bottom {
        display: none;
    }

    .main {
        margin-left: 0;
        padding: 22px 5%;
    }

    .stats-grid {
        grid-template-columns: repeat(2, 1fr);
    }

    .welcome {
        padding: 28px 22px;
    }

    .welcome h1 {
        font-size: 27px;
    }

    .booking-card-header {
        flex-direction: column;
        padding: 17px;
    }

    .booking-card-heading {
        align-items: flex-start;
        flex-direction: column;
    }

    .booking-card-total {
        text-align: left;
    }

    .booking-details {
        grid-template-columns: 1fr;
        padding: 14px 17px;
    }

    .booking-request {
        margin: 0 17px 16px;
    }

    .booking-card-actions {
        padding: 0 17px 16px;
    }

    .availability-row {
        grid-template-columns: 1fr 1fr;
        gap: 10px;
    }

    .payment-summary {
        grid-template-columns: 1fr;
    }

    .available-room-grid {
        grid-template-columns: 1fr;
    }

    .topbar h2 {
        font-size: 23px;
    }

}

</style>

</head>

<body>

<!-- SIDEBAR -->

<aside class="sidebar">

    <a href="dashboard.php" class="logo">
        Stay<span>Scape.</span>
    </a>

    <div class="sidebar-label">OWNER WORKSPACE</div>

    <nav class="sidebar-nav">

        <a href="#overview" class="active">
            <span>⌂</span> Overview
        </a>

        <a href="#properties">
            <span>⌂</span> My Properties
        </a>

        <a href="#rooms">
            <span>▦</span> Room Management
        </a>

        <a href="#reservations">
            <span>▤</span> Reservations
        </a>

        <a href="#availability">
            <span>◷</span> Availability
        </a>

        <a href="#earnings">
            <span>₱</span> Earnings
        </a>

        <a href="#account">
            <span>○</span> Account Settings
        </a>

    </nav>

    <div class="sidebar-bottom">

        <div class="owner-profile">

            <div class="avatar">
                <?= strtoupper(substr($user['full_name'], 0, 1)) ?>
            </div>

            <div>
                <strong><?= e($user['full_name']) ?></strong>
                <small>Property Owner</small>
            </div>

        </div>

        <a href="../logout.php" class="logout">
            ↗ Sign Out
        </a>

    </div>

</aside>


<!-- MAIN CONTENT -->

<main class="main">

    <!-- TOPBAR -->

    <header class="topbar" id="overview">

        <div>

            <small>OWNER WORKSPACE / OVERVIEW</small>

            <h2>Dashboard Overview</h2>

        </div>

        <div class="topbar-right">

            <span class="role-label">PROPERTY OWNER</span>

        </div>

    </header>


    <!-- WELCOME -->

    <section class="welcome">

        <div class="welcome-label">
            YOUR PROPERTY MANAGEMENT SPACE
        </div>

        <h1>
            Welcome back,<br>
            <?= e($user['full_name']) ?>.
        </h1>

        <p>
            Manage your accommodations, monitor reservations,
            and keep your hospitality business organized.
        </p>

    </section>


    <!-- STATISTICS -->

    <section class="stats-grid">

        <div class="stat-card">

            <div class="stat-icon">⌂</div>

            <small>Total Properties</small>

            <h3><?= (int) $stats['properties'] ?></h3>

            <div class="stat-note">Your registered properties</div>

        </div>

        <div class="stat-card">

            <div class="stat-icon">▤</div>

            <small>Total Reservations</small>

            <h3><?= (int) $stats['reservations'] ?></h3>

            <div class="stat-note"><?= (int) $stats['pending_reservations'] ?> awaiting your decision</div>

        </div>

        <div class="stat-card">

            <div class="stat-icon">▦</div>

            <small>Available Rooms</small>

            <h3><?= (int) $stats['available_rooms'] ?></h3>

            <div class="stat-note">Across your properties</div>

        </div>

        <div class="stat-card">

            <div class="stat-icon">₱</div>

            <small>Current Booking Value</small>

            <h3>₱<?= number_format((float) $stats['booking_value'], 2) ?></h3>

            <div class="stat-note">Pending and active reservations</div>

        </div>

    </section>


    <!-- PROPERTIES -->

    <section class="section" id="properties">

        <div class="section-header">

            <div>

                <div class="section-label">
                    YOUR ACCOMMODATIONS
                </div>

                <h2>My Properties</h2>

            </div>

            <a href="#rooms" class="section-link">View your rooms ↓</a>

        </div>

        <?php if (count($properties) === 0): ?>
            <div class="placeholder"><p>You don't have any properties yet.</p></div>
        <?php else: ?>
        <div class="property-grid">

            <?php foreach ($properties as $property): ?>

                <article class="property-card">

                    <div class="property-image">

                        <?php if ($property['image'] !== ''): ?>
                            <img
                                src="../<?= e($property['image']) ?>"
                                alt="<?= e($property['name']) ?>"
                                loading="lazy"
                            >
                        <?php endif; ?>

                        <span class="status <?= strtolower($property['status']) ?>">
                            <?= e($property['status']) ?>
                        </span>

                    </div>

                    <div class="property-info">

                        <small>
                            <?= e($property['type']) ?> ·
                            <?= e($property['location']) ?>
                        </small>

                        <h3><?= e($property['name']) ?></h3>

                        <div class="property-price">

                            ₱<?= number_format($property['price']) ?>

                            <span>/ night</span>

                        </div>

                        <div class="property-meta">
                            <span><?= (int) $property['rooms'] ?> <?= (int) $property['rooms'] === 1 ? 'room' : 'rooms' ?></span>
                            <span><?= (int) $property['reservations'] ?> <?= (int) $property['reservations'] === 1 ? 'reservation' : 'reservations' ?></span>
                        </div>

                    </div>

                </article>

            <?php endforeach; ?>

        </div>
        <?php endif; ?>

    </section>


    <!-- RESERVATIONS -->

    <section class="section" id="reservations">

        <div class="section-header">

            <div>

                <div class="section-label">
                    GUEST RESERVATION ACTIVITY
                </div>

                <h2>Recent Reservations</h2>

            </div>

        </div>

        <?php if (count($reservations) === 0): ?>
            <div class="placeholder"><p>No reservations have been made for your properties yet.</p></div>
        <?php else: ?>
            <div class="booking-list">
                <?php foreach ($reservations as $reservation): ?>
                    <article class="booking-card">
                        <div class="booking-card-header">
                            <div>
                                <span class="booking-card-reference">Reservation <?= e($reservation['reference']) ?></span>
                                <div class="booking-card-heading">
                                    <div>
                                        <h3><?= e($reservation['guest']) ?></h3>
                                        <p class="booking-subtitle"><?= e($reservation['property']) ?> · <?= e($reservation['room']) ?></p>
                                    </div>
                                    <span class="owner-booking-status <?= e(strtolower($reservation['status'])) ?>"><?= e(str_replace('_', ' ', $reservation['status'])) ?></span>
                                </div>
                            </div>
                            <div class="booking-card-total">
                                <small>Booking total</small>
                                <strong>₱<?= number_format($reservation['amount'], 2) ?></strong>
                            </div>
                        </div>

                        <div class="booking-details">
                            <div class="booking-detail">
                                <span>Stay dates</span>
                                <strong><?= e($reservation['date']) ?></strong>
                                <small><?= (int) $reservation['nights'] ?> <?= (int) $reservation['nights'] === 1 ? 'night' : 'nights' ?></small>
                            </div>
                            <div class="booking-detail">
                                <span>Guests</span>
                                <strong><?= (int) $reservation['guests'] ?> <?= (int) $reservation['guests'] === 1 ? 'guest' : 'guests' ?></strong>
                            </div>
                            <div class="booking-detail">
                                <span>Payment</span>
                                <strong><?= e($reservation['payment_method']) ?></strong>
                                <small><?= e($reservation['payment_status']) ?></small>
                            </div>
                            <div class="booking-detail">
                                <span>Payment reference</span>
                                <strong><?= e($reservation['payment_reference'] === '—' ? 'Not provided' : $reservation['payment_reference']) ?></strong>
                            </div>
                        </div>

                        <div class="booking-request">
                            <span>Special requests / GAD accommodations</span>
                            <p><?= e($reservation['special_requests'] === '—' ? 'No special requests' : $reservation['special_requests']) ?></p>
                        </div>

                        <?php if (strtolower($reservation['status']) === 'pending'): ?>
                            <div class="booking-card-actions">
                                <button type="button" class="booking-action" data-id="<?= (int) $reservation['id'] ?>" data-action="rejected">Reject</button>
                                <button type="button" class="booking-action" data-id="<?= (int) $reservation['id'] ?>" data-action="confirmed">Approve reservation</button>
                            </div>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

    </section>


    <!-- ROOM MANAGEMENT -->

    <section class="section" id="rooms">

        <div class="section-header">

            <div>

                <div class="section-label">
                    ACCOMMODATION MANAGEMENT
                </div>

                <h2>Room Management</h2>

            </div>

        </div>

        <?php if (count($rooms) === 0): ?>
            <div class="placeholder"><p>No rooms have been added to your properties yet.</p></div>
        <?php else: ?>
            <div class="table-container">
                <table>
                    <thead>
                        <tr>
                            <th>ROOM</th>
                            <th>PROPERTY</th>
                            <th>LOCATION</th>
                            <th>CAPACITY</th>
                            <th>PRICE / NIGHT</th>
                            <th>AVAILABILITY</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rooms as $room): ?>
                            <tr>
                                <td><strong><?= e($room['name']) ?></strong></td>
                                <td><?= e($room['property']) ?></td>
                                <td><?= e($room['location']) ?></td>
                                <td><?= (int) $room['capacity'] ?> <?= (int) $room['capacity'] === 1 ? 'guest' : 'guests' ?></td>
                                <td>₱<?= number_format($room['price'], 2) ?></td>
                                <td><span class="room-status <?= e($room['status']) ?>"><?= e(str_replace('_', ' ', $room['status'])) ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>

    </section>


    <!-- AVAILABILITY -->

    <section class="section" id="availability">

        <div class="section-header">

            <div>

                <div class="section-label">
                    BOOKING SCHEDULE
                </div>

                <h2>Room Availability</h2>

            </div>

        </div>

        <h3 class="availability-section-title">Available to book on the guest dashboard</h3>
        <?php if (count($guestAvailableRooms) === 0): ?>
            <div class="placeholder"><p>No rooms from your approved properties are currently available to guests.</p></div>
        <?php else: ?>
            <div class="available-room-grid">
                <?php foreach ($guestAvailableRooms as $room): ?>
                    <article class="available-room-card">
                        <span class="room-status">Available</span>
                        <h3><?= e($room['name']) ?></h3>
                        <p><?= e($room['property']) ?> · <?= e($room['location']) ?></p>
                        <div class="available-room-meta">
                            <div>
                                <strong>₱<?= number_format($room['price'], 2) ?></strong>
                                <small>per night</small>
                            </div>
                            <div>
                                <strong><?= (int) $room['capacity'] ?></strong>
                                <small>guest capacity</small>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <h3 class="availability-section-title">Upcoming reservations blocking these dates</h3>
        <?php if (count($upcomingReservations) === 0): ?>
            <div class="placeholder"><p>No upcoming pending or confirmed reservations.</p></div>
        <?php else: ?>
            <div class="availability-list">
                <?php foreach ($upcomingReservations as $reservation): ?>
                    <div class="availability-row">
                        <div><strong><?= e($reservation['property']) ?></strong><small><?= e($reservation['room']) ?></small></div>
                        <div><strong><?= e($reservation['guest']) ?></strong><small><?= (int) $reservation['guests'] ?> <?= (int) $reservation['guests'] === 1 ? 'guest' : 'guests' ?></small></div>
                        <div><strong><?= e(date('M j, Y', strtotime($reservation['check_in']))) ?> – <?= e(date('M j, Y', strtotime($reservation['check_out']))) ?></strong><small><?= (int) $reservation['nights'] ?> <?= (int) $reservation['nights'] === 1 ? 'night' : 'nights' ?></small></div>
                        <span class="owner-booking-status <?= e(strtolower($reservation['status'])) ?>"><?= e(str_replace('_', ' ', $reservation['status'])) ?></span>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

    </section>


    <!-- EARNINGS -->

    <section class="section" id="earnings">

        <div class="section-header">

            <div>

                <div class="section-label">
                    FINANCIAL OVERVIEW
                </div>

                <h2>Earnings</h2>

            </div>

        </div>

        <div class="payment-summary">
            <div class="payment-summary-card">
                <span>Current booking value</span>
                <strong>₱<?= number_format((float) $stats['booking_value'], 2) ?></strong>
            </div>
            <div class="payment-summary-card">
                <span>Verified payments</span>
                <strong>₱<?= number_format($paymentSummary['verified'], 2) ?></strong>
            </div>
            <div class="payment-summary-card">
                <span>Pending payments</span>
                <strong>₱<?= number_format($paymentSummary['pending'], 2) ?></strong>
            </div>
            <div class="payment-summary-card">
                <span>Rejected payments</span>
                <strong>₱<?= number_format($paymentSummary['rejected'], 2) ?></strong>
            </div>
        </div>
        <p class="payment-summary-note">Booking value includes pending, confirmed, checked-in, and completed reservations. Pending payments are not counted as verified earnings.</p>

    </section>


    <!-- ACCOUNT -->

    <section class="section" id="account">

        <div class="section-header">

            <div>

                <div class="section-label">
                    ACCOUNT INFORMATION
                </div>

                <h2>Account Settings</h2>

            </div>

        </div>

        <div class="placeholder">

            <p>
                Owner Name: <?= e($user['full_name']) ?><br>
                Email Address: <?= e($user['email']) ?><br>
                Account Type: Property Owner
            </p>

            <br>

            <a href="../logout.php" style="color:#b69a69;font-size:12px;">
                Sign Out →
            </a>

        </div>

    </section>


    <footer>

        © <?= date('Y') ?> StayScape. All rights reserved.

    </footer>

</main>

<input type="hidden" id="ownerCsrf" value="<?= e($csrfToken) ?>">

<script>
document.querySelectorAll('.booking-action').forEach(function (button) {
    button.addEventListener('click', function () {
        if (!confirm('Update this reservation status?')) {
            return;
        }

        const formData = new FormData();
        formData.append('csrf_token', document.getElementById('ownerCsrf').value);
        formData.append('booking_id', button.dataset.id);
        formData.append('action', button.dataset.action);

        fetch('../ajax/update_booking.php', {
            method: 'POST',
            body: formData,
            headers: {'Accept': 'application/json'}
        })
        .then(function (response) { return response.json(); })
        .then(function (result) {
            alert(result.message);
            if (result.success) {
                window.location.reload();
            }
        })
        .catch(function () {
            alert('Unable to update reservation.');
        });
    });
});
</script>

</body>
</html>
=======

<?php

date_default_timezone_set('Asia/Manila');

require_once __DIR__ . '/../classes/Auth.php';
require_once __DIR__ . '/../config/Database.php';

$auth = new Auth();

// Protect owner dashboard
if (!$auth->isLoggedIn()) {
    header('Location: ../login.php');
    exit;
}

// Only property owners can access this page
if (!$auth->hasRole('owner')) {

    $user = $auth->getUser();

    if ($user['role'] === 'guest') {
        header('Location: ../guest/dashboard.php');
    } elseif ($user['role'] === 'admin') {
        header('Location: ../admin/dashboard.php');
    } else {
        header('Location: ../login.php');
    }

    exit;
}

$user = $auth->getUser();
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['csrf_token'];

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$properties = [];
$reservations = [];
$rooms = [];
$guestAvailableRooms = [];
$upcomingReservations = [];
$stats = [
    'properties' => 0,
    'reservations' => 0,
    'pending_reservations' => 0,
    'available_rooms' => 0,
    'booking_value' => 0.0,
    'verified_payments' => 0
];
$paymentSummary = [
    'pending' => 0.0,
    'verified' => 0.0,
    'rejected' => 0.0
];

try {
    $database = new Database();
    $connection = $database->connect();
    $ownerId = (int) $user['id'];

    $propertyStatement = $connection->prepare(
        "SELECT p.property_name, p.city, p.property_status, p.property_image,
                MIN(r.price_per_night) AS price,
                COUNT(DISTINCT r.room_id) AS room_count,
                COUNT(DISTINCT b.booking_id) AS reservation_count
         FROM properties p
         LEFT JOIN rooms r ON r.property_id = p.property_id
         LEFT JOIN bookings b ON b.room_id = r.room_id
         WHERE p.owner_id = ?
         GROUP BY p.property_id, p.property_name, p.city,
                  p.property_status, p.property_image
         ORDER BY p.created_at DESC"
    );
    $propertyStatement->bind_param('i', $ownerId);
    $propertyStatement->execute();
    $propertyResult = $propertyStatement->get_result();
    if ($propertyResult) {
        while ($row = $propertyResult->fetch_assoc()) {
            $properties[] = [
                'name' => $row['property_name'],
                'location' => $row['city'],
                'type' => 'Accommodation',
                'price' => (float) ($row['price'] ?: 0),
                'status' => ucfirst($row['property_status']),
                'image' => $row['property_image'] ?: 'https://images.unsplash.com/photo-1600607687939-ce8a6c25118c?w=900',
                'rooms' => (int) $row['room_count'],
                'reservations' => (int) $row['reservation_count']
            ];
        }
    }
    $propertyStatement->close();

    $roomStatement = $connection->prepare(
        "SELECT r.room_name, r.price_per_night, r.capacity, r.room_status,
                p.property_name, p.city
         FROM rooms r
         INNER JOIN properties p ON p.property_id = r.property_id
         WHERE p.owner_id = ?
         ORDER BY p.property_name, r.room_name"
    );
    $roomStatement->bind_param('i', $ownerId);
    $roomStatement->execute();
    $roomResult = $roomStatement->get_result();
    while ($row = $roomResult->fetch_assoc()) {
        $rooms[] = [
            'name' => $row['room_name'],
            'property' => $row['property_name'],
            'location' => $row['city'],
            'price' => (float) $row['price_per_night'],
            'capacity' => (int) $row['capacity'],
            'status' => $row['room_status']
        ];
    }
    $roomStatement->close();

    $availableRoomStatement = $connection->prepare(
        "SELECT r.room_name, r.price_per_night, r.capacity,
                p.property_name, p.city
         FROM rooms r
         INNER JOIN properties p ON p.property_id = r.property_id
         WHERE p.owner_id = ?
           AND p.property_status = 'approved'
           AND r.room_status = 'available'
         ORDER BY p.property_name, r.room_name"
    );
    $availableRoomStatement->bind_param('i', $ownerId);
    $availableRoomStatement->execute();
    $availableRoomResult = $availableRoomStatement->get_result();
    while ($row = $availableRoomResult->fetch_assoc()) {
        $guestAvailableRooms[] = [
            'name' => $row['room_name'],
            'property' => $row['property_name'],
            'location' => $row['city'],
            'price' => (float) $row['price_per_night'],
            'capacity' => (int) $row['capacity']
        ];
    }
    $availableRoomStatement->close();

    $reservationSql = "SELECT b.booking_id, b.booking_reference,
                              b.number_of_guests, b.special_requests,
                              g.full_name AS guest_name, p.property_name,
                              r.room_name, b.check_in, b.check_out,
                              DATEDIFF(b.check_out, b.check_in) AS nights,
                              b.total_price, b.booking_status,
                              pay.payment_method, pay.payment_reference,
                              pay.payment_status
                       FROM bookings b
                       INNER JOIN users g ON g.user_id = b.guest_id
                       INNER JOIN rooms r ON r.room_id = b.room_id
                       INNER JOIN properties p ON p.property_id = r.property_id
                       LEFT JOIN payments pay ON pay.booking_id = b.booking_id
                       WHERE p.owner_id = ?
                       ORDER BY b.created_at DESC";
    $statement = $connection->prepare($reservationSql);
    $statement->bind_param('i', $ownerId);
    $statement->execute();
    $reservationResult = $statement->get_result();
    while ($row = $reservationResult->fetch_assoc()) {
        $reservations[] = [
            'id' => (int) $row['booking_id'],
            'reference' => $row['booking_reference'],
            'guest' => $row['guest_name'],
            'property' => $row['property_name'],
            'room' => $row['room_name'],
            'date' => date('M j', strtotime($row['check_in'])) . '–' . date('M j, Y', strtotime($row['check_out'])),
            'check_in' => $row['check_in'],
            'check_out' => $row['check_out'],
            'nights' => (int) $row['nights'],
            'guests' => (int) $row['number_of_guests'],
            'amount' => (float) $row['total_price'],
            'status' => ucfirst($row['booking_status']),
            'payment_method' => $row['payment_method'] ? ucwords(str_replace('_', ' ', $row['payment_method'])) : 'Not recorded',
            'payment_reference' => $row['payment_reference'] ?: '—',
            'payment_status' => $row['payment_status'] ? ucfirst($row['payment_status']) : 'Not recorded',
            'special_requests' => $row['special_requests'] ?: '—'
        ];
    }
    $statement->close();

    foreach ($reservations as $reservation) {
        if ($reservation['check_out'] >= date('Y-m-d')
            && in_array(strtolower($reservation['status']), ['pending', 'confirmed'], true)) {
            $upcomingReservations[] = $reservation;
        }
    }

    $stats['properties'] = count($properties);
    $stats['reservations'] = count($reservations);
    $stats['pending_reservations'] = count(array_filter(
        $reservations,
        static function ($reservation) {
            return strtolower($reservation['status']) === 'pending';
        }
    ));
    $stats['available_rooms'] = count($guestAvailableRooms);
    $stats['booking_value'] = array_sum(array_map(
        static function ($reservation) {
            return in_array(strtolower($reservation['status']), ['pending', 'confirmed', 'checked_in', 'completed'], true)
                ? $reservation['amount']
                : 0;
        },
        $reservations
    ));

    $paymentStatement = $connection->prepare(
        "SELECT pay.payment_status, COALESCE(SUM(pay.amount), 0) AS total_amount
         FROM payments pay
         INNER JOIN bookings b ON b.booking_id = pay.booking_id
         INNER JOIN rooms r ON r.room_id = b.room_id
         INNER JOIN properties p ON p.property_id = r.property_id
         WHERE p.owner_id = ?
         GROUP BY pay.payment_status"
    );
    $paymentStatement->bind_param('i', $ownerId);
    $paymentStatement->execute();
    $paymentResult = $paymentStatement->get_result();
    while ($row = $paymentResult->fetch_assoc()) {
        if (array_key_exists($row['payment_status'], $paymentSummary)) {
            $paymentSummary[$row['payment_status']] = (float) $row['total_amount'];
        }
    }
    $paymentStatement->close();
    $stats['verified_payments'] = $paymentSummary['verified'];
} catch (Throwable $e) {
    error_log($e->getMessage());
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>StayScape | Owner Dashboard</title>

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Playfair+Display:wght@500;600;700&display=swap" rel="stylesheet">

<style>

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

:root {
    --background: #f8f7f3;
    --white: #ffffff;
    --dark: #252820;
    --muted: #85867e;
    --gold: #b69a69;
    --border: #eae8e1;
    --cream: #eeece4;
    --sidebar: #ffffff;
}

html {
    scroll-behavior: smooth;
}

body {
    font-family: 'DM Sans', sans-serif;
    background: var(--background);
    color: var(--dark);
}

a {
    text-decoration: none;
    color: inherit;
}

/* SIDEBAR */

.sidebar {
    width: 250px;
    height: 100vh;
    position: fixed;
    top: 0;
    left: 0;
    background: var(--sidebar);
    border-right: 1px solid var(--border);
    padding: 30px 20px;
    display: flex;
    flex-direction: column;
    z-index: 100;
}

.logo {
    font-family: 'Playfair Display', serif;
    font-size: 27px;
    font-weight: 700;
    margin: 0 10px 45px;
    letter-spacing: -1px;
}

.logo span {
    color: var(--gold);
}

.sidebar-label {
    font-size: 10px;
    color: var(--muted);
    letter-spacing: 2px;
    font-weight: 700;
    margin: 0 12px 15px;
}

.sidebar-nav {
    display: flex;
    flex-direction: column;
    gap: 7px;
}

.sidebar-nav a {
    padding: 13px 14px;
    border-radius: 7px;
    font-size: 13px;
    color: #73746d;
    transition: .2s;
}

.sidebar-nav a:hover,
.sidebar-nav a.active {
    background: var(--cream);
    color: var(--dark);
}

.sidebar-nav a.active {
    font-weight: 700;
    border-left: 3px solid var(--gold);
}

.sidebar-nav a span {
    margin-right: 12px;
}

.sidebar-bottom {
    margin-top: auto;
    border-top: 1px solid var(--border);
    padding-top: 20px;
}

.owner-profile {
    display: flex;
    align-items: center;
    gap: 11px;
    margin: 10px;
}

.avatar {
    width: 39px;
    height: 39px;
    background: var(--cream);
    color: #756548;
    border-radius: 50%;
    display: flex;
    justify-content: center;
    align-items: center;
    font-weight: 700;
}

.owner-profile strong {
    font-size: 12px;
    display: block;
}

.owner-profile small {
    color: var(--muted);
    font-size: 10px;
}

.logout {
    display: block;
    margin: 15px 10px 0;
    font-size: 12px;
    color: #9b6259;
}

/* MAIN */

.main {
    margin-left: 250px;
    padding: 35px 4%;
}

.topbar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 35px;
}

.topbar small {
    color: var(--muted);
    font-size: 11px;
}

.topbar h2 {
    font-family: 'Playfair Display', serif;
    font-size: 28px;
    font-weight: 500;
    margin-top: 5px;
}

.topbar-right {
    display: flex;
    align-items: center;
    gap: 18px;
}

.role-label {
    background: var(--cream);
    color: #786849;
    padding: 9px 13px;
    border-radius: 6px;
    font-size: 11px;
}

/* WELCOME */

.welcome {
    background:
        linear-gradient(90deg, rgba(30,32,27,.82), rgba(30,32,27,.35)),
        url('https://images.unsplash.com/photo-1600607687939-ce8a6c25118c?w=1600')
        center/cover;
    color: white;
    padding: 43px;
    border-radius: 12px;
    margin-bottom: 30px;
}

.welcome-label {
    color: #d8c5a0;
    font-size: 10px;
    letter-spacing: 2px;
    font-weight: 700;
    margin-bottom: 12px;
}

.welcome h1 {
    font-family: 'Playfair Display', serif;
    font-size: 34px;
    font-weight: 500;
    margin-bottom: 10px;
}

.welcome p {
    color: #e5e4df;
    font-size: 12px;
    line-height: 1.7;
}

/* STATISTICS */

.stats-grid {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 17px;
    margin-bottom: 45px;
}

.stat-card {
    background: white;
    padding: 23px;
    border: 1px solid var(--border);
    border-radius: 9px;
}

.stat-icon {
    font-size: 20px;
    margin-bottom: 15px;
}

.stat-card small {
    display: block;
    color: var(--muted);
    font-size: 11px;
    margin-bottom: 8px;
}

.stat-card h3 {
    font-size: 27px;
    font-weight: 600;
}

.stat-note {
    color: var(--gold);
    font-size: 10px;
    margin-top: 7px;
}

/* SECTION */

.section {
    margin-bottom: 48px;
    scroll-margin-top: 25px;
}

.section-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 22px;
}

.section-label {
    color: var(--gold);
    font-size: 10px;
    letter-spacing: 2px;
    font-weight: 700;
    margin-bottom: 8px;
}

.section-header h2 {
    font-family: 'Playfair Display', serif;
    font-size: 27px;
    font-weight: 500;
}

.section-link {
    color: var(--gold);
    font-size: 11px;
}

/* PROPERTIES */

.property-grid {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 20px;
}

.property-card {
    background: white;
    border: 1px solid var(--border);
    border-radius: 10px;
    overflow: hidden;
}

.property-image {
    height: 175px;
    position: relative;
}

.property-image img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.status {
    position: absolute;
    top: 13px;
    left: 13px;
    padding: 7px 11px;
    border-radius: 5px;
    font-size: 10px;
    font-weight: 600;
    background: white;
}

.status.active {
    color: #427b58;
}

.status.approved {
    color: #427b58;
}

.status.inactive,
.status.suspended {
    color: #9a4545;
}

.status.pending {
    color: #a47b36;
}

.property-info {
    padding: 17px;
}

.property-info small {
    color: var(--muted);
    font-size: 10px;
}

.property-info h3 {
    font-family: 'Playfair Display', serif;
    font-size: 18px;
    margin: 8px 0;
}

.property-price {
    border-top: 1px solid var(--border);
    padding-top: 13px;
    margin-top: 13px;
    font-size: 15px;
    font-weight: 700;
}

.property-price span {
    color: var(--muted);
    font-size: 10px;
    font-weight: 400;
}

.property-meta {
    display: flex;
    justify-content: space-between;
    gap: 12px;
    margin-top: 12px;
    padding-top: 12px;
    border-top: 1px solid var(--border);
    color: var(--muted);
    font-size: 11px;
}

/* TABLE */

.table-container {
    background: white;
    border: 1px solid var(--border);
    border-radius: 10px;
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
    min-width: 650px;
}

th {
    text-align: left;
    background: #f5f4ef;
    padding: 16px;
    color: var(--muted);
    font-size: 10px;
    letter-spacing: 1px;
    font-weight: 700;
}

td {
    padding: 17px 16px;
    border-top: 1px solid var(--border);
    font-size: 11px;
}

td strong {
    font-weight: 600;
}

.badge {
    display: inline-block;
    padding: 6px 10px;
    border-radius: 5px;
    font-size: 10px;
}

.badge.pending {
    background: #f8f0df;
    color: #98743b;
}

.badge.confirmed {
    background: #e8f3e9;
    color: #467c50;
}

.booking-action {
    border: 1px solid var(--border);
    background: white;
    border-radius: 5px;
    padding: 6px 8px;
    margin-left: 4px;
    cursor: pointer;
    font-size: 10px;
}

.booking-list {
    display: grid;
    gap: 16px;
}

.booking-card {
    overflow: hidden;
    background: var(--white);
    border: 1px solid var(--border);
    border-radius: 10px;
}

.booking-card-header {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 20px;
    padding: 20px 22px;
    border-bottom: 1px solid var(--border);
}

.booking-card-reference {
    display: block;
    margin-bottom: 7px;
    color: var(--muted);
    font-size: 10px;
    font-weight: 700;
    letter-spacing: .8px;
}

.booking-card-header h3 {
    margin-bottom: 5px;
    font-family: 'Playfair Display', serif;
    font-size: 19px;
}

.booking-subtitle {
    color: var(--muted);
    font-size: 12px;
}

.booking-card-heading {
    display: flex;
    align-items: center;
    gap: 10px;
}

.booking-card-total {
    text-align: right;
    white-space: nowrap;
}

.booking-card-total small {
    display: block;
    margin-bottom: 4px;
    color: var(--muted);
    font-size: 10px;
    text-transform: uppercase;
}

.booking-card-total strong {
    font-size: 17px;
}

.owner-booking-status {
    display: inline-block;
    padding: 6px 10px;
    border-radius: 20px;
    background: #f8f0df;
    color: #98743b;
    font-size: 10px;
    font-weight: 700;
    text-transform: capitalize;
}

.owner-booking-status.confirmed,
.owner-booking-status.completed,
.owner-booking-status.checked_in {
    background: #e8f3e9;
    color: #467c50;
}

.owner-booking-status.rejected,
.owner-booking-status.cancelled {
    background: #f8eaea;
    color: #9a4545;
}

.booking-details {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 10px;
    padding: 16px 22px;
}

.booking-detail {
    min-width: 0;
    padding: 12px;
    border-radius: 7px;
    background: #faf9f6;
}

.booking-detail span {
    display: block;
    margin-bottom: 6px;
    color: var(--muted);
    font-size: 9px;
    font-weight: 700;
    letter-spacing: .6px;
    text-transform: uppercase;
}

.booking-detail strong {
    display: block;
    overflow-wrap: anywhere;
    font-size: 11px;
    line-height: 1.5;
}

.booking-detail small {
    display: block;
    margin-top: 4px;
    color: var(--muted);
    font-size: 10px;
    line-height: 1.5;
}

.booking-request {
    margin: 0 22px 18px;
    padding: 12px 14px;
    border-left: 3px solid var(--gold);
    border-radius: 0 7px 7px 0;
    background: #faf9f6;
}

.booking-request span {
    display: block;
    margin-bottom: 5px;
    color: var(--muted);
    font-size: 9px;
    font-weight: 700;
    letter-spacing: .6px;
    text-transform: uppercase;
}

.booking-request p {
    font-size: 11px;
    line-height: 1.6;
    overflow-wrap: anywhere;
}

.booking-card-actions {
    display: flex;
    justify-content: flex-end;
    gap: 8px;
    padding: 0 22px 18px;
}

.booking-action {
    margin: 0;
    padding: 8px 12px;
    font-weight: 600;
}

.booking-action[data-action="confirmed"] {
    border-color: #467c50;
    background: #467c50;
    color: white;
}

.booking-action[data-action="rejected"] {
    color: #9a4545;
}

.room-status {
    display: inline-block;
    padding: 5px 8px;
    border-radius: 15px;
    background: #e8f3e9;
    color: #467c50;
    font-size: 10px;
    text-transform: capitalize;
}

.room-status.unavailable,
.room-status.maintenance {
    background: #f8eaea;
    color: #9a4545;
}

.availability-list {
    display: grid;
    gap: 10px;
}

.availability-section-title {
    margin: 20px 0 12px;
    color: var(--muted);
    font-size: 10px;
    font-weight: 700;
    letter-spacing: .8px;
    text-transform: uppercase;
}

.available-room-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 14px;
}

.available-room-card {
    padding: 17px;
    background: var(--white);
    border: 1px solid var(--border);
    border-radius: 9px;
}

.available-room-card h3 {
    margin: 9px 0 4px;
    font-family: 'Playfair Display', serif;
    font-size: 17px;
}

.available-room-card p {
    color: var(--muted);
    font-size: 11px;
}

.available-room-card .room-status {
    float: right;
}

.available-room-meta {
    display: flex;
    justify-content: space-between;
    gap: 10px;
    margin-top: 14px;
    padding-top: 12px;
    border-top: 1px solid var(--border);
    font-size: 11px;
}

.available-room-meta strong {
    font-size: 13px;
}

.available-room-meta small {
    display: block;
    margin-top: 3px;
    color: var(--muted);
    font-size: 10px;
}

.availability-row {
    display: grid;
    grid-template-columns: minmax(130px, 1.2fr) minmax(150px, 1.4fr) minmax(130px, 1fr) auto;
    align-items: center;
    gap: 16px;
    padding: 15px 18px;
    background: var(--white);
    border: 1px solid var(--border);
    border-radius: 8px;
    font-size: 12px;
}

.availability-row small {
    display: block;
    margin-top: 4px;
    color: var(--muted);
    font-size: 10px;
}

.payment-summary {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 16px;
}

.payment-summary-card {
    padding: 20px;
    background: var(--white);
    border: 1px solid var(--border);
    border-radius: 9px;
}

.payment-summary-card span {
    display: block;
    margin-bottom: 8px;
    color: var(--muted);
    font-size: 10px;
    font-weight: 700;
    letter-spacing: .6px;
    text-transform: uppercase;
}

.payment-summary-card strong {
    font-size: 20px;
}

.payment-summary-note {
    margin-top: 13px;
    color: var(--muted);
    font-size: 11px;
}

/* PLACEHOLDER */

.placeholder {
    background: white;
    border: 1px solid var(--border);
    padding: 35px;
    border-radius: 10px;
}

.placeholder p {
    color: var(--muted);
    font-size: 12px;
    line-height: 1.8;
}

/* FOOTER */

footer {
    border-top: 1px solid var(--border);
    padding: 22px 0;
    color: var(--muted);
    font-size: 10px;
}

/* RESPONSIVE */

@media(max-width: 1150px) {

    .stats-grid {
        grid-template-columns: repeat(2, 1fr);
    }

    .property-grid {
        grid-template-columns: repeat(2, 1fr);
    }

    .available-room-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

}

@media(max-width: 850px) {

    .sidebar {
        width: 190px;
    }

    .main {
        margin-left: 190px;
    }

    .property-grid {
        grid-template-columns: 1fr;
    }

    .booking-details {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

}

@media(max-width: 600px) {

    .sidebar {
        position: relative;
        width: 100%;
        height: auto;
        padding: 18px;
    }

    .logo {
        margin-bottom: 20px;
    }

    .sidebar-nav {
        display: grid;
        grid-template-columns: repeat(2, 1fr);
    }

    .sidebar-bottom {
        display: none;
    }

    .main {
        margin-left: 0;
        padding: 22px 5%;
    }

    .stats-grid {
        grid-template-columns: repeat(2, 1fr);
    }

    .welcome {
        padding: 28px 22px;
    }

    .welcome h1 {
        font-size: 27px;
    }

    .booking-card-header {
        flex-direction: column;
        padding: 17px;
    }

    .booking-card-heading {
        align-items: flex-start;
        flex-direction: column;
    }

    .booking-card-total {
        text-align: left;
    }

    .booking-details {
        grid-template-columns: 1fr;
        padding: 14px 17px;
    }

    .booking-request {
        margin: 0 17px 16px;
    }

    .booking-card-actions {
        padding: 0 17px 16px;
    }

    .availability-row {
        grid-template-columns: 1fr 1fr;
        gap: 10px;
    }

    .payment-summary {
        grid-template-columns: 1fr;
    }

    .available-room-grid {
        grid-template-columns: 1fr;
    }

    .topbar h2 {
        font-size: 23px;
    }

}

</style>

</head>

<body>

<!-- SIDEBAR -->

<aside class="sidebar">

    <a href="dashboard.php" class="logo">
        Stay<span>Scape.</span>
    </a>

    <div class="sidebar-label">OWNER WORKSPACE</div>

    <nav class="sidebar-nav">

        <a href="#overview" class="active">
            <span>⌂</span> Overview
        </a>

        <a href="#properties">
            <span>⌂</span> My Properties
        </a>

        <a href="#rooms">
            <span>▦</span> Room Management
        </a>

        <a href="#reservations">
            <span>▤</span> Reservations
        </a>

        <a href="#availability">
            <span>◷</span> Availability
        </a>

        <a href="#earnings">
            <span>₱</span> Earnings
        </a>

        <a href="#account">
            <span>○</span> Account Settings
        </a>

    </nav>

    <div class="sidebar-bottom">

        <div class="owner-profile">

            <div class="avatar">
                <?= strtoupper(substr($user['full_name'], 0, 1)) ?>
            </div>

            <div>
                <strong><?= e($user['full_name']) ?></strong>
                <small>Property Owner</small>
            </div>

        </div>

        <a href="../logout.php" class="logout">
            ↗ Sign Out
        </a>

    </div>

</aside>


<!-- MAIN CONTENT -->

<main class="main">

    <!-- TOPBAR -->

    <header class="topbar" id="overview">

        <div>

            <small>OWNER WORKSPACE / OVERVIEW</small>

            <h2>Dashboard Overview</h2>

        </div>

        <div class="topbar-right">

            <span class="role-label">PROPERTY OWNER</span>

        </div>

    </header>


    <!-- WELCOME -->

    <section class="welcome">

        <div class="welcome-label">
            YOUR PROPERTY MANAGEMENT SPACE
        </div>

        <h1>
            Welcome back,<br>
            <?= e($user['full_name']) ?>.
        </h1>

        <p>
            Manage your accommodations, monitor reservations,
            and keep your hospitality business organized.
        </p>

    </section>


    <!-- STATISTICS -->

    <section class="stats-grid">

        <div class="stat-card">

            <div class="stat-icon">⌂</div>

            <small>Total Properties</small>

            <h3><?= (int) $stats['properties'] ?></h3>

            <div class="stat-note">Your registered properties</div>

        </div>

        <div class="stat-card">

            <div class="stat-icon">▤</div>

            <small>Total Reservations</small>

            <h3><?= (int) $stats['reservations'] ?></h3>

            <div class="stat-note"><?= (int) $stats['pending_reservations'] ?> awaiting your decision</div>

        </div>

        <div class="stat-card">

            <div class="stat-icon">▦</div>

            <small>Available Rooms</small>

            <h3><?= (int) $stats['available_rooms'] ?></h3>

            <div class="stat-note">Across your properties</div>

        </div>

        <div class="stat-card">

            <div class="stat-icon">₱</div>

            <small>Current Booking Value</small>

            <h3>₱<?= number_format((float) $stats['booking_value'], 2) ?></h3>

            <div class="stat-note">Pending and active reservations</div>

        </div>

    </section>


    <!-- PROPERTIES -->

    <section class="section" id="properties">

        <div class="section-header">

            <div>

                <div class="section-label">
                    YOUR ACCOMMODATIONS
                </div>

                <h2>My Properties</h2>

            </div>

            <a href="#rooms" class="section-link">View your rooms ↓</a>

        </div>

        <?php if (count($properties) === 0): ?>
            <div class="placeholder"><p>You don't have any properties yet.</p></div>
        <?php else: ?>
        <div class="property-grid">

            <?php foreach ($properties as $property): ?>

                <article class="property-card">

                    <div class="property-image">

                        <img
                            src="<?= e($property['image']) ?>"
                            alt="<?= e($property['name']) ?>"
                            loading="lazy"
                        >

                        <span class="status <?= strtolower($property['status']) ?>">
                            <?= e($property['status']) ?>
                        </span>

                    </div>

                    <div class="property-info">

                        <small>
                            <?= e($property['type']) ?> ·
                            <?= e($property['location']) ?>
                        </small>

                        <h3><?= e($property['name']) ?></h3>

                        <div class="property-price">

                            ₱<?= number_format($property['price']) ?>

                            <span>/ night</span>

                        </div>

                        <div class="property-meta">
                            <span><?= (int) $property['rooms'] ?> <?= (int) $property['rooms'] === 1 ? 'room' : 'rooms' ?></span>
                            <span><?= (int) $property['reservations'] ?> <?= (int) $property['reservations'] === 1 ? 'reservation' : 'reservations' ?></span>
                        </div>

                    </div>

                </article>

            <?php endforeach; ?>

        </div>
        <?php endif; ?>

    </section>


    <!-- RESERVATIONS -->

    <section class="section" id="reservations">

        <div class="section-header">

            <div>

                <div class="section-label">
                    GUEST RESERVATION ACTIVITY
                </div>

                <h2>Recent Reservations</h2>

            </div>

        </div>

        <?php if (count($reservations) === 0): ?>
            <div class="placeholder"><p>No reservations have been made for your properties yet.</p></div>
        <?php else: ?>
            <div class="booking-list">
                <?php foreach ($reservations as $reservation): ?>
                    <article class="booking-card">
                        <div class="booking-card-header">
                            <div>
                                <span class="booking-card-reference">Reservation <?= e($reservation['reference']) ?></span>
                                <div class="booking-card-heading">
                                    <div>
                                        <h3><?= e($reservation['guest']) ?></h3>
                                        <p class="booking-subtitle"><?= e($reservation['property']) ?> · <?= e($reservation['room']) ?></p>
                                    </div>
                                    <span class="owner-booking-status <?= e(strtolower($reservation['status'])) ?>"><?= e(str_replace('_', ' ', $reservation['status'])) ?></span>
                                </div>
                            </div>
                            <div class="booking-card-total">
                                <small>Booking total</small>
                                <strong>₱<?= number_format($reservation['amount'], 2) ?></strong>
                            </div>
                        </div>

                        <div class="booking-details">
                            <div class="booking-detail">
                                <span>Stay dates</span>
                                <strong><?= e($reservation['date']) ?></strong>
                                <small><?= (int) $reservation['nights'] ?> <?= (int) $reservation['nights'] === 1 ? 'night' : 'nights' ?></small>
                            </div>
                            <div class="booking-detail">
                                <span>Guests</span>
                                <strong><?= (int) $reservation['guests'] ?> <?= (int) $reservation['guests'] === 1 ? 'guest' : 'guests' ?></strong>
                            </div>
                            <div class="booking-detail">
                                <span>Payment</span>
                                <strong><?= e($reservation['payment_method']) ?></strong>
                                <small><?= e($reservation['payment_status']) ?></small>
                            </div>
                            <div class="booking-detail">
                                <span>Payment reference</span>
                                <strong><?= e($reservation['payment_reference'] === '—' ? 'Not provided' : $reservation['payment_reference']) ?></strong>
                            </div>
                        </div>

                        <div class="booking-request">
                            <span>Special requests / GAD accommodations</span>
                            <p><?= e($reservation['special_requests'] === '—' ? 'No special requests' : $reservation['special_requests']) ?></p>
                        </div>

                        <?php if (strtolower($reservation['status']) === 'pending'): ?>
                            <div class="booking-card-actions">
                                <button type="button" class="booking-action" data-id="<?= (int) $reservation['id'] ?>" data-action="rejected">Reject</button>
                                <button type="button" class="booking-action" data-id="<?= (int) $reservation['id'] ?>" data-action="confirmed">Approve reservation</button>
                            </div>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

    </section>


    <!-- ROOM MANAGEMENT -->

    <section class="section" id="rooms">

        <div class="section-header">

            <div>

                <div class="section-label">
                    ACCOMMODATION MANAGEMENT
                </div>

                <h2>Room Management</h2>

            </div>

        </div>

        <?php if (count($rooms) === 0): ?>
            <div class="placeholder"><p>No rooms have been added to your properties yet.</p></div>
        <?php else: ?>
            <div class="table-container">
                <table>
                    <thead>
                        <tr>
                            <th>ROOM</th>
                            <th>PROPERTY</th>
                            <th>LOCATION</th>
                            <th>CAPACITY</th>
                            <th>PRICE / NIGHT</th>
                            <th>AVAILABILITY</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rooms as $room): ?>
                            <tr>
                                <td><strong><?= e($room['name']) ?></strong></td>
                                <td><?= e($room['property']) ?></td>
                                <td><?= e($room['location']) ?></td>
                                <td><?= (int) $room['capacity'] ?> <?= (int) $room['capacity'] === 1 ? 'guest' : 'guests' ?></td>
                                <td>₱<?= number_format($room['price'], 2) ?></td>
                                <td><span class="room-status <?= e($room['status']) ?>"><?= e(str_replace('_', ' ', $room['status'])) ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>

    </section>


    <!-- AVAILABILITY -->

    <section class="section" id="availability">

        <div class="section-header">

            <div>

                <div class="section-label">
                    BOOKING SCHEDULE
                </div>

                <h2>Room Availability</h2>

            </div>

        </div>

        <h3 class="availability-section-title">Available to book on the guest dashboard</h3>
        <?php if (count($guestAvailableRooms) === 0): ?>
            <div class="placeholder"><p>No rooms from your approved properties are currently available to guests.</p></div>
        <?php else: ?>
            <div class="available-room-grid">
                <?php foreach ($guestAvailableRooms as $room): ?>
                    <article class="available-room-card">
                        <span class="room-status">Available</span>
                        <h3><?= e($room['name']) ?></h3>
                        <p><?= e($room['property']) ?> · <?= e($room['location']) ?></p>
                        <div class="available-room-meta">
                            <div>
                                <strong>₱<?= number_format($room['price'], 2) ?></strong>
                                <small>per night</small>
                            </div>
                            <div>
                                <strong><?= (int) $room['capacity'] ?></strong>
                                <small>guest capacity</small>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <h3 class="availability-section-title">Upcoming reservations blocking these dates</h3>
        <?php if (count($upcomingReservations) === 0): ?>
            <div class="placeholder"><p>No upcoming pending or confirmed reservations.</p></div>
        <?php else: ?>
            <div class="availability-list">
                <?php foreach ($upcomingReservations as $reservation): ?>
                    <div class="availability-row">
                        <div><strong><?= e($reservation['property']) ?></strong><small><?= e($reservation['room']) ?></small></div>
                        <div><strong><?= e($reservation['guest']) ?></strong><small><?= (int) $reservation['guests'] ?> <?= (int) $reservation['guests'] === 1 ? 'guest' : 'guests' ?></small></div>
                        <div><strong><?= e(date('M j, Y', strtotime($reservation['check_in']))) ?> – <?= e(date('M j, Y', strtotime($reservation['check_out']))) ?></strong><small><?= (int) $reservation['nights'] ?> <?= (int) $reservation['nights'] === 1 ? 'night' : 'nights' ?></small></div>
                        <span class="owner-booking-status <?= e(strtolower($reservation['status'])) ?>"><?= e(str_replace('_', ' ', $reservation['status'])) ?></span>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

    </section>


    <!-- EARNINGS -->

    <section class="section" id="earnings">

        <div class="section-header">

            <div>

                <div class="section-label">
                    FINANCIAL OVERVIEW
                </div>

                <h2>Earnings</h2>

            </div>

        </div>

        <div class="payment-summary">
            <div class="payment-summary-card">
                <span>Current booking value</span>
                <strong>₱<?= number_format((float) $stats['booking_value'], 2) ?></strong>
            </div>
            <div class="payment-summary-card">
                <span>Verified payments</span>
                <strong>₱<?= number_format($paymentSummary['verified'], 2) ?></strong>
            </div>
            <div class="payment-summary-card">
                <span>Pending payments</span>
                <strong>₱<?= number_format($paymentSummary['pending'], 2) ?></strong>
            </div>
            <div class="payment-summary-card">
                <span>Rejected payments</span>
                <strong>₱<?= number_format($paymentSummary['rejected'], 2) ?></strong>
            </div>
        </div>
        <p class="payment-summary-note">Booking value includes pending, confirmed, checked-in, and completed reservations. Pending payments are not counted as verified earnings.</p>

    </section>


    <!-- ACCOUNT -->

    <section class="section" id="account">

        <div class="section-header">

            <div>

                <div class="section-label">
                    ACCOUNT INFORMATION
                </div>

                <h2>Account Settings</h2>

            </div>

        </div>

        <div class="placeholder">

            <p>
                Owner Name: <?= e($user['full_name']) ?><br>
                Email Address: <?= e($user['email']) ?><br>
                Account Type: Property Owner
            </p>

            <br>

            <a href="../logout.php" style="color:#b69a69;font-size:12px;">
                Sign Out →
            </a>

        </div>

    </section>


    <footer>

        © <?= date('Y') ?> StayScape. All rights reserved.

    </footer>

</main>

<input type="hidden" id="ownerCsrf" value="<?= e($csrfToken) ?>">

<script>
document.querySelectorAll('.booking-action').forEach(function (button) {
    button.addEventListener('click', function () {
        if (!confirm('Update this reservation status?')) {
            return;
        }

        const formData = new FormData();
        formData.append('csrf_token', document.getElementById('ownerCsrf').value);
        formData.append('booking_id', button.dataset.id);
        formData.append('action', button.dataset.action);

        fetch('../ajax/update_booking.php', {
            method: 'POST',
            body: formData,
            headers: {'Accept': 'application/json'}
        })
        .then(function (response) { return response.json(); })
        .then(function (result) {
            alert(result.message);
            if (result.success) {
                window.location.reload();
            }
        })
        .catch(function () {
            alert('Unable to update reservation.');
        });
    });
});
</script>

</body>
</html>
>>>>>>> ff4a8b4c497e59c6c5fac6925094ce196f914a17
