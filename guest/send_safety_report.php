<?php

require_once __DIR__ . '/../classes/Auth.php';
require_once __DIR__ . '/../classes/SafetyReport.php';

$auth = new Auth();
if (!$auth->isLoggedIn() || !$auth->hasRole('guest')) {
    header('Location: ../login.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Method not allowed.');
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
    $_SESSION['safety_report_message'] = 'Your form expired. Please try again.';
    header('Location: dashboard.php#safety');
    exit;
}

$categories = [
    'unwanted_behavior',
    'unsafe_situation',
    'discrimination',
    'accommodation',
    'other'
];
$bookingId = filter_var(
    $_POST['booking_id'] ?? null,
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]
);
$categoryValue = $_POST['category'] ?? '';
$descriptionValue = $_POST['description'] ?? '';
$category = is_string($categoryValue) ? trim($categoryValue) : '';
$description = is_string($descriptionValue) ? trim($descriptionValue) : '';
$formValues = [
    'booking_id' => is_string($_POST['booking_id'] ?? null) ? trim($_POST['booking_id']) : '',
    'category' => $category,
    'description' => $description,
    'wants_room_change' => isset($_POST['wants_room_change']) ? '1' : '0'
];

if ($bookingId === false || !in_array($category, $categories, true)
    || strlen($description) < 10 || strlen($description) > 5000) {
    $_SESSION['safety_report_form_values'] = $formValues;
    $_SESSION['safety_report_message'] = 'Please select a confirmed stay and a category, and provide 10–5000 characters about the concern.';
    header('Location: dashboard.php#safety');
    exit;
}

try {
    $created = (new SafetyReport())->create(
        (int) $auth->getUser()['id'],
        (int) $bookingId,
        $category,
        $description,
        isset($_POST['wants_room_change']) ? 1 : 0
    );
    if ($created) {
        unset($_SESSION['safety_report_form_values']);
        $_SESSION['safety_report_message'] = 'Your report was sent privately to the administration team.';
    } else {
        $_SESSION['safety_report_form_values'] = $formValues;
        $_SESSION['safety_report_message'] = 'Reports can only be sent for a confirmed upcoming or current stay.';
    }
} catch (Throwable $e) {
    error_log('Guest safety report submission failed: ' . $e->getMessage());
    $_SESSION['safety_report_form_values'] = $formValues;
    $_SESSION['safety_report_message'] = 'We could not send your report right now. Please try again.';
}

header('Location: dashboard.php#safety');
exit;
