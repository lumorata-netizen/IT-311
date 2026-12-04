<?php

require_once __DIR__ . '/../classes/Auth.php';
require_once __DIR__ . '/../classes/SafetyReport.php';

$auth = new Auth();
if (!$auth->isLoggedIn() || !$auth->hasRole('admin')) {
    http_response_code(403);
    exit('Administrator access required.');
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
    $_SESSION['admin_report_message'] = 'Your form expired. Please refresh and try again.';
    header('Location: safety_reports.php');
    exit;
}

$reportId = filter_var(
    $_POST['report_id'] ?? null,
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]
);
$targetRoomId = filter_var(
    $_POST['target_room_id'] ?? '0',
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 0]]
);
$statusValue = $_POST['status'] ?? '';
$responseValue = $_POST['admin_response'] ?? '';
$status = is_string($statusValue) ? trim($statusValue) : '';
$response = is_string($responseValue) ? trim($responseValue) : '';

if ($reportId === false || $targetRoomId === false
    || !in_array($status, ['pending', 'reviewed', 'resolved'], true)
    || strlen($response) < 3 || strlen($response) > 2000) {
    $_SESSION['admin_report_message'] = 'Choose a valid status and provide a response of 3–2000 characters.';
    header('Location: safety_reports.php');
    exit;
}

try {
    $result = (new SafetyReport())->handle(
        (int) $reportId,
        (int) $auth->getUser()['id'],
        $status,
        $response,
        (int) $targetRoomId
    );
    $_SESSION['admin_report_message'] = $result['message'];
} catch (Throwable $e) {
    error_log('Administrator safety report action failed: ' . $e->getMessage());
    $_SESSION['admin_report_message'] = 'Unable to update this report. Please try again.';
}

header('Location: safety_reports.php');
exit;
