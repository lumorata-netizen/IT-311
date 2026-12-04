<<<<<<< HEAD
<?php

require_once __DIR__ . '/../classes/Auth.php';
require_once __DIR__ . '/../config/Database.php';

header('Content-Type: application/json');

$auth = new Auth();
if (!$auth->isLoggedIn() || !$auth->hasRole('owner')) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Owner access required.']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Invalid request method.']);
    exit;
}

if (!hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'] ?? '')) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Invalid security token.']);
    exit;
}

$bookingId = (int) ($_POST['booking_id'] ?? 0);
$action = $_POST['action'] ?? '';
if (!in_array($action, ['confirmed', 'rejected'], true) || $bookingId < 1) {
    http_response_code(422);
    echo json_encode(['success' => false, 'message' => 'Invalid booking action.']);
    exit;
}

$ownerId = (int) $auth->getUser()['id'];
$database = new Database();
$connection = $database->connect();
$sql = "UPDATE bookings b
        INNER JOIN rooms r ON r.room_id = b.room_id
        INNER JOIN properties p ON p.property_id = r.property_id
        SET b.booking_status = ?
        WHERE b.booking_id = ? AND p.owner_id = ?";
$statement = $connection->prepare($sql);
$statement->bind_param('sii', $action, $bookingId, $ownerId);
$success = $statement->execute();
$statement->close();

if ($success && $connection->affected_rows > 0) {
    echo json_encode(['success' => true, 'message' => 'Reservation status updated.']);
} else {
    http_response_code(404);
    echo json_encode(['success' => false, 'message' => 'Reservation was not found.']);
}
=======
<?php

require_once __DIR__ . '/../classes/Auth.php';
require_once __DIR__ . '/../config/Database.php';

header('Content-Type: application/json');

$auth = new Auth();
if (!$auth->isLoggedIn() || !$auth->hasRole('owner')) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Owner access required.']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Invalid request method.']);
    exit;
}

if (!hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'] ?? '')) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Invalid security token.']);
    exit;
}

$bookingId = (int) ($_POST['booking_id'] ?? 0);
$action = $_POST['action'] ?? '';
if (!in_array($action, ['confirmed', 'rejected'], true) || $bookingId < 1) {
    http_response_code(422);
    echo json_encode(['success' => false, 'message' => 'Invalid booking action.']);
    exit;
}

$ownerId = (int) $auth->getUser()['id'];
$database = new Database();
$connection = $database->connect();
$sql = "UPDATE bookings b
        INNER JOIN rooms r ON r.room_id = b.room_id
        INNER JOIN properties p ON p.property_id = r.property_id
        SET b.booking_status = ?
        WHERE b.booking_id = ? AND p.owner_id = ?";
$statement = $connection->prepare($sql);
$statement->bind_param('sii', $action, $bookingId, $ownerId);
$success = $statement->execute();
$statement->close();

if ($success && $connection->affected_rows > 0) {
    echo json_encode(['success' => true, 'message' => 'Reservation status updated.']);
} else {
    http_response_code(404);
    echo json_encode(['success' => false, 'message' => 'Reservation was not found.']);
}
>>>>>>> ff4a8b4c497e59c6c5fac6925094ce196f914a17
