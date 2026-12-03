<?php

require_once __DIR__ . '/../config/Database.php';

header('Content-Type: application/json');

$destination = trim($_GET['destination'] ?? '');

try {
    $database = new Database();
    $connection = $database->connect();

    $sql = "SELECT r.room_id, r.room_name, r.price_per_night, r.capacity,
                   r.room_image, p.property_name, p.address, p.city, p.description
            FROM rooms r
            INNER JOIN properties p ON p.property_id = r.property_id
            WHERE p.property_status = 'approved'
              AND r.room_status = 'available'";
    $params = [];
    $types = '';

    if ($destination !== '') {
        $sql .= " AND (p.property_name LIKE ? OR p.city LIKE ? OR p.address LIKE ?
                       OR r.room_name LIKE ? OR p.description LIKE ?)";
        $term = '%' . $destination . '%';
        $params = [$term, $term, $term, $term, $term];
        $types = 'sssss';
    }

    $sql .= " ORDER BY r.created_at DESC";
    $statement = $connection->prepare($sql);
    if ($params) {
        $statement->bind_param($types, ...$params);
    }
    $statement->execute();
    $rows = $statement->get_result()->fetch_all(MYSQLI_ASSOC);
    $statement->close();

    echo json_encode(['success' => true, 'stays' => $rows]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Unable to search accommodations.']);
}
