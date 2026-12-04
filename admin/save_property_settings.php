<?php

require_once __DIR__ . '/../classes/Auth.php';
require_once __DIR__ . '/../config/Database.php';

$auth = new Auth();
if (!$auth->isLoggedIn() || !$auth->hasRole('admin')) {
    http_response_code(403);
    exit('Administrator access required.');
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('Method not allowed.');
}

$redirect = 'Location: dashboard.php#property-settings';
$setNotice = static function ($type, $message) {
    $_SESSION['admin_property_settings_notice'] = [
        'type' => $type,
        'message' => $message
    ];
};

$submittedToken = $_POST['csrf_token'] ?? '';
if (!is_string($submittedToken)
    || !hash_equals($_SESSION['csrf_token'] ?? '', $submittedToken)) {
    $setNotice('error', 'Your form expired. Refresh the dashboard and try again.');
    header($redirect);
    exit;
}

$propertyId = filter_var($_POST['property_id'] ?? null, FILTER_VALIDATE_INT);
$address = $_POST['address'] ?? null;
$city = $_POST['city'] ?? null;
$province = $_POST['province'] ?? null;
$propertyType = $_POST['property_type'] ?? null;
$allowedTypes = ['Standard Homestay', 'Beach/Pool Resort', 'Luxury Hotel'];

if (!$propertyId || !is_string($address) || !is_string($city)
    || !is_string($province) || !is_string($propertyType)) {
    $setNotice('error', 'Enter valid property location and category details.');
    header($redirect);
    exit;
}

$address = trim($address);
$city = trim($city);
$province = trim($province);
$propertyType = trim($propertyType);

if ($address === '' || strlen($address) > 255 || $city === '' || strlen($city) > 100
    || strlen($province) > 100 || !in_array($propertyType, $allowedTypes, true)) {
    $setNotice('error', 'Address, city, province, or accommodation category is invalid.');
    header($redirect);
    exit;
}

try {
    $connection = (new Database())->connect();
    $exists = $connection->prepare(
        'SELECT property_id FROM properties WHERE property_id = ? LIMIT 1'
    );
    $exists->bind_param('i', $propertyId);
    $exists->execute();
    $propertyExists = $exists->get_result()->fetch_assoc();
    $exists->close();

    if (!$propertyExists) {
        $setNotice('error', 'That property could not be found.');
    } else {
        $update = $connection->prepare(
            'UPDATE properties
             SET address = ?, city = ?, province = ?, property_type = ?
             WHERE property_id = ?'
        );
        $update->bind_param('ssssi', $address, $city, $province, $propertyType, $propertyId);
        $update->execute();
        $update->close();
        $setNotice('success', 'Property location and category saved.');
    }
} catch (Throwable $e) {
    error_log('Unable to save property settings: ' . $e->getMessage());
    $setNotice('error', 'Unable to save these property settings. Please try again.');
}

header($redirect);
exit;
