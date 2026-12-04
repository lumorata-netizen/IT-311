<?php

require_once __DIR__ . '/../classes/Auth.php';
require_once __DIR__ . '/../config/Database.php';

header('Content-Type: application/json');

$auth = new Auth();
$isOwner = $auth->isLoggedIn() && $auth->hasRole('owner');
$isAdmin = $auth->isLoggedIn() && $auth->hasRole('admin');
if (!$isOwner && !$isAdmin) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Administrator or property-owner access required.']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Invalid request method.']);
    exit;
}

$sessionToken = $_SESSION['csrf_token'] ?? null;
$submittedToken = $_POST['csrf_token'] ?? null;
if (
    !is_string($sessionToken)
    || !is_string($submittedToken)
    || $sessionToken === ''
    || $submittedToken === ''
    || !hash_equals($sessionToken, $submittedToken)
) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Invalid security token.']);
    exit;
}

$bookingId = filter_var(
    $_POST['booking_id'] ?? null,
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]
);
$action = $_POST['action'] ?? null;
$allowedActions = $isAdmin
    ? ['confirmed', 'rejected', 'cancelled']
    : ['confirmed', 'rejected'];
if ($bookingId === false || !is_string($action) || !in_array($action, $allowedActions, true)) {
    http_response_code(422);
    echo json_encode(['success' => false, 'message' => 'Invalid booking action.']);
    exit;
}

$database = new Database();
$connection = $database->connect();
$ownerId = (int) $auth->getUser()['id'];

if ($isOwner) {
    $sql = "UPDATE bookings b
            INNER JOIN rooms r ON r.room_id = b.room_id
            INNER JOIN properties p ON p.property_id = r.property_id
            SET b.booking_status = ?
            WHERE b.booking_id = ? AND p.owner_id = ?
              AND b.booking_status = 'pending'";
    $statement = $connection->prepare($sql);
    $statement->bind_param('sii', $action, $bookingId, $ownerId);
} elseif ($action === 'cancelled') {
    $sql = "UPDATE bookings
            SET booking_status = ?
            WHERE booking_id = ?
              AND (
                  booking_status = 'pending'
                  OR (booking_status = 'confirmed' AND check_in > CURDATE())
              )";
    $statement = $connection->prepare($sql);
    $statement->bind_param('si', $action, $bookingId);
} else {
    $sql = "UPDATE bookings
            SET booking_status = ?
            WHERE booking_id = ? AND booking_status = 'pending'
              AND check_out > CURDATE()";
    $statement = $connection->prepare($sql);
    $statement->bind_param('si', $action, $bookingId);
}

$success = $statement->execute();
$affectedRows = $statement->affected_rows;
$statement->close();

if ($success && $affectedRows > 0) {
    $messages = [
        'confirmed' => 'Reservation approved.',
        'rejected' => 'Reservation declined.',
        'cancelled' => 'Reservation cancelled.'
    ];
    echo json_encode(['success' => true, 'message' => $messages[$action]]);
} else {
    http_response_code(409);
    echo json_encode([
        'success' => false,
        'message' => 'Reservation was not found or its status no longer allows this action.'
    ]);
}