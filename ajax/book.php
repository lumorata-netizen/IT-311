<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../classes/Auth.php';
require_once __DIR__ . '/../classes/Booking.php';

function addBookingError(array &$errors, string $message): void
{
    if (!in_array($message, $errors, true)) {
        $errors[] = $message;
    }
}

function respondToBooking(array $result, bool $expectsJson, array $formValues, int $statusCode = 422): void
{
    if ($expectsJson) {
        http_response_code($result['success'] === true ? 200 : $statusCode);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }

    if ($result['success'] === true) {
        header('Location: ../guest/dashboard.php#bookings');
        exit;
    }

    $_SESSION['booking_form_values'] = $formValues;
    $_SESSION['booking_form_error'] = $result['message'];
    $roomId = filter_var(
        $formValues['room_id'] ?? '',
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]
    );
    $location = '../guest/dashboard.php';
    if ($roomId !== false) {
        $location .= '?book_room=' . $roomId;
    }
    header('Location: ' . $location . '#bookingModal');
    exit;
}

$expectsJson = strpos((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json') !== false;
$readPostString = static function (string $key): string {
    $value = $_POST[$key] ?? '';
    return is_string($value) ? trim($value) : '';
};

$formValues = [];
foreach (
    ['room_id', 'check_in', 'check_out', 'number_of_guests', 'payment_method', 'payment_reference', 'special_requests']
    as $field
) {
    $formValues[$field] = $readPostString($field);
}

$auth = new Auth();
if (!$auth->isLoggedIn()) {
    if (!$expectsJson) {
        header('Location: ../login.php');
        exit;
    }
    respondToBooking(
        ['success' => false, 'message' => 'Your login session has expired. Refresh the page and log in again.'],
        true,
        $formValues,
        401
    );
}

if (!$auth->hasRole('guest')) {
    respondToBooking(
        ['success' => false, 'message' => 'Only guest accounts can submit bookings.'],
        $expectsJson,
        $formValues,
        403
    );
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    if ($expectsJson) {
        respondToBooking(
            ['success' => false, 'message' => 'Invalid request method.'],
            true,
            $formValues,
            405
        );
    }
    http_response_code(405);
    exit('Invalid request method.');
}

$sessionToken = $_SESSION['csrf_token'] ?? '';
$submittedToken = $readPostString('csrf_token');
if (
    !is_string($sessionToken)
    || $sessionToken === ''
    || $submittedToken === ''
    || !hash_equals($sessionToken, $submittedToken)
) {
    respondToBooking(
        ['success' => false, 'message' => 'Invalid security token. Refresh the page and try again.'],
        $expectsJson,
        $formValues,
        403
    );
}

$errors = [];
$roomId = filter_var(
    $formValues['room_id'],
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]
);
$guestCount = filter_var(
    $formValues['number_of_guests'],
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]
);
$checkIn = $formValues['check_in'];
$checkOut = $formValues['check_out'];
$paymentMethod = $formValues['payment_method'];

if (empty($formValues['room_id']) || $roomId === false) {
    addBookingError($errors, 'Select a valid accommodation.');
}
if (empty($checkIn) || empty($checkOut)) {
    addBookingError($errors, 'Enter both check-in and check-out dates.');
} elseif (Booking::calculateNights($checkIn, $checkOut) === null) {
    addBookingError($errors, 'Check-in must be today or later, and check-out must be after check-in.');
}
if (empty($formValues['number_of_guests']) || $guestCount === false) {
    addBookingError($errors, 'Enter a valid number of guests.');
}
if (empty($paymentMethod) || !in_array($paymentMethod, ['cash', 'bank_transfer', 'other'], true)) {
    addBookingError($errors, 'Select a valid payment method.');
}
if (strlen($formValues['payment_reference']) > 100 || strlen($formValues['special_requests']) > 2000) {
    addBookingError($errors, 'Payment reference or special request is too long.');
}

if (count($errors) > 0) {
    respondToBooking(
        ['success' => false, 'message' => implode(' ', $errors)],
        $expectsJson,
        $formValues
    );
}

$booking = new Booking();
$room = $booking->getRoomByListing($roomId);
if (!$room) {
    respondToBooking(
        ['success' => false, 'message' => 'The selected accommodation is unavailable.'],
        $expectsJson,
        $formValues
    );
}
if ($guestCount > (int) $room['capacity']) {
    respondToBooking(
        ['success' => false, 'message' => 'Number of guests exceeds room capacity.'],
        $expectsJson,
        $formValues
    );
}

$proofOfPayment = null;
$uploadedFilePath = null;
$upload = $_FILES['proof_of_payment'] ?? null;
if ($upload !== null) {
    if (!is_array($upload)) {
        respondToBooking(
            ['success' => false, 'message' => 'The payment receipt upload is invalid.'],
            $expectsJson,
            $formValues
        );
    }

    $uploadError = filter_var($upload['error'] ?? null, FILTER_VALIDATE_INT);
    if ($uploadError !== UPLOAD_ERR_NO_FILE) {
        $uploadErrors = [
            UPLOAD_ERR_INI_SIZE => 'The payment receipt exceeds the server upload limit.',
            UPLOAD_ERR_FORM_SIZE => 'The payment receipt exceeds the allowed size.',
            UPLOAD_ERR_PARTIAL => 'The payment receipt upload was incomplete.',
            UPLOAD_ERR_NO_TMP_DIR => 'The server could not prepare the payment receipt upload.',
            UPLOAD_ERR_CANT_WRITE => 'The server could not save the payment receipt.',
            UPLOAD_ERR_EXTENSION => 'The payment receipt upload was blocked by the server.'
        ];
        if ($uploadError !== UPLOAD_ERR_OK) {
            $message = $uploadErrors[$uploadError] ?? 'The payment receipt upload failed.';
            respondToBooking(
                ['success' => false, 'message' => $message],
                $expectsJson,
                $formValues
            );
        }

        $fileSize = filter_var($upload['size'] ?? null, FILTER_VALIDATE_INT);
        $temporaryPath = $upload['tmp_name'] ?? '';
        if (
            $fileSize === false
            || $fileSize < 1
            || $fileSize > 5 * 1024 * 1024
            || !is_string($temporaryPath)
            || !is_uploaded_file($temporaryPath)
        ) {
            respondToBooking(
                ['success' => false, 'message' => 'Choose a valid payment receipt no larger than 5 MB.'],
                $expectsJson,
                $formValues
            );
        }

        $fileInfo = new finfo(FILEINFO_MIME_TYPE);
        $mimeType = $fileInfo->file($temporaryPath);
        $allowedTypes = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'application/pdf' => 'pdf'
        ];
        if (!is_string($mimeType) || !isset($allowedTypes[$mimeType])) {
            respondToBooking(
                ['success' => false, 'message' => 'Payment receipt must be a JPG, PNG, or PDF file.'],
                $expectsJson,
                $formValues
            );
        }

        $uploadDirectory = __DIR__ . '/../assets/uploads/payments/';
        if (!is_dir($uploadDirectory) && !mkdir($uploadDirectory, 0755, true) && !is_dir($uploadDirectory)) {
            respondToBooking(
                ['success' => false, 'message' => 'The server could not prepare receipt storage.'],
                $expectsJson,
                $formValues,
                500
            );
        }

        $safeName = 'payment_' . bin2hex(random_bytes(8)) . '.' . $allowedTypes[$mimeType];
        $uploadedFilePath = $uploadDirectory . $safeName;
        if (!move_uploaded_file($temporaryPath, $uploadedFilePath)) {
            $uploadedFilePath = null;
            respondToBooking(
                ['success' => false, 'message' => 'The server could not save the payment receipt.'],
                $expectsJson,
                $formValues,
                500
            );
        }
        $proofOfPayment = 'assets/uploads/payments/' . $safeName;
    }
}

$result = $booking->create(
    (int) $auth->getUser()['id'],
    $roomId,
    $checkIn,
    $checkOut,
    $guestCount,
    $paymentMethod,
    $formValues['special_requests'],
    $formValues['payment_reference'],
    $proofOfPayment
);

if ($result['success'] === true) {
    $notice = $result['message'];
    $notice .= ' Booking reference: ' . $result['booking_reference'] . '.';
    $_SESSION['booking_notice'] = $notice;
    $_SESSION['booking_notice_type'] = 'success';
    $_SESSION['booking_success'] = $result['booking_reference'];
    unset($_SESSION['booking_form_values'], $_SESSION['booking_form_error']);
} elseif ($uploadedFilePath !== null && is_file($uploadedFilePath) && !unlink($uploadedFilePath)) {
    error_log('Unable to remove an unused payment receipt upload: ' . $uploadedFilePath);
}

respondToBooking($result, $expectsJson, $formValues);