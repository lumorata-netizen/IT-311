<<<<<<< HEAD
<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../classes/Auth.php';
require_once __DIR__ . '/../classes/Booking.php';

header('Content-Type: application/json');

$auth = new Auth();
if (!$auth->isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Your login session has expired. Refresh the page and log in again.']);
    exit;
}

if (!$auth->hasRole('guest')) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Only guest accounts can submit bookings.']);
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

$booking = new Booking();
$paymentReference = trim($_POST['payment_reference'] ?? '');
$proofOfPayment = null;

if (isset($_FILES['proof_of_payment']) && $_FILES['proof_of_payment']['error'] === UPLOAD_ERR_OK) {
    $allowedTypes = ['image/jpeg', 'image/png', 'application/pdf'];
    $file = $_FILES['proof_of_payment'];
    if ($file['size'] <= 5 * 1024 * 1024 && in_array(mime_content_type($file['tmp_name']), $allowedTypes, true)) {
        $extension = pathinfo($file['name'], PATHINFO_EXTENSION);
        $safeName = 'payment_' . bin2hex(random_bytes(8)) . '.' . strtolower($extension);
        $uploadDirectory = __DIR__ . '/../assets/uploads/payments/';
        if (!is_dir($uploadDirectory)) {
            mkdir($uploadDirectory, 0755, true);
        }
        if (move_uploaded_file($file['tmp_name'], $uploadDirectory . $safeName)) {
            $proofOfPayment = 'assets/uploads/payments/' . $safeName;
        }
    }
}

$result = $booking->create(
    (int) $auth->getUser()['id'],
    (int) ($_POST['room_id'] ?? 0),
    trim($_POST['check_in'] ?? ''),
    trim($_POST['check_out'] ?? ''),
    (int) ($_POST['number_of_guests'] ?? 0),
    trim($_POST['payment_method'] ?? ''),
    trim($_POST['special_requests'] ?? ''),
    $paymentReference,
    $proofOfPayment
);

if ($result['success']) {
    $_SESSION['booking_success'] = $result['booking_reference'];
}

echo json_encode($result);
=======
<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../classes/Auth.php';
require_once __DIR__ . '/../classes/Booking.php';

header('Content-Type: application/json');

$auth = new Auth();
if (!$auth->isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Your login session has expired. Refresh the page and log in again.']);
    exit;
}

if (!$auth->hasRole('guest')) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Only guest accounts can submit bookings.']);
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

$booking = new Booking();
$paymentReference = trim($_POST['payment_reference'] ?? '');
$proofOfPayment = null;

if (isset($_FILES['proof_of_payment']) && $_FILES['proof_of_payment']['error'] === UPLOAD_ERR_OK) {
    $allowedTypes = ['image/jpeg', 'image/png', 'application/pdf'];
    $file = $_FILES['proof_of_payment'];
    if ($file['size'] <= 5 * 1024 * 1024 && in_array(mime_content_type($file['tmp_name']), $allowedTypes, true)) {
        $extension = pathinfo($file['name'], PATHINFO_EXTENSION);
        $safeName = 'payment_' . bin2hex(random_bytes(8)) . '.' . strtolower($extension);
        $uploadDirectory = __DIR__ . '/../assets/uploads/payments/';
        if (!is_dir($uploadDirectory)) {
            mkdir($uploadDirectory, 0755, true);
        }
        if (move_uploaded_file($file['tmp_name'], $uploadDirectory . $safeName)) {
            $proofOfPayment = 'assets/uploads/payments/' . $safeName;
        }
    }
}

$result = $booking->create(
    (int) $auth->getUser()['id'],
    (int) ($_POST['room_id'] ?? 0),
    trim($_POST['check_in'] ?? ''),
    trim($_POST['check_out'] ?? ''),
    (int) ($_POST['number_of_guests'] ?? 0),
    trim($_POST['payment_method'] ?? ''),
    trim($_POST['special_requests'] ?? ''),
    $paymentReference,
    $proofOfPayment
);

if ($result['success']) {
    $_SESSION['booking_success'] = $result['booking_reference'];
}

echo json_encode($result);
>>>>>>> ff4a8b4c497e59c6c5fac6925094ce196f914a17
