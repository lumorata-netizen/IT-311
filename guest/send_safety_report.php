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

if (!hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'] ?? '')) {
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
$bookingId = filter_var($_POST['booking_id'] ?? null, FILTER_VALIDATE_INT);
$category = trim($_POST['category'] ?? '');
$description = trim($_POST['description'] ?? '');

if (!$bookingId || !in_array($category, $categories, true)
    || strlen($description) < 10 || strlen($description) > 5000) {
    $_SESSION['safety_report_message'] = 'Please select your active stay and a category, and provide 10–5000 characters about the concern.';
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
    $_SESSION['safety_report_message'] = $created
        ? 'Your report was sent privately to the administration team.'
        : 'Reports can only be sent for your active confirmed stay.';
} catch (Throwable $e) {
    error_log('Guest safety report submission failed: ' . $e->getMessage());
    $_SESSION['safety_report_message'] = 'We could not send your report right now. Please try again.';
}

header('Location: dashboard.php#safety');
exit;
