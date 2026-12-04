<<<<<<< HEAD
<?php

require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../classes/StayImage.php';

header('Content-Type: application/json');

$destination = trim($_GET['destination'] ?? '');

try {
    $database = new Database();
    $connection = $database->connect();

    $sql = "SELECT r.room_id, r.room_name, r.price_per_night, r.capacity,
                   r.room_image, p.property_name, p.address, p.city, p.description,
                   (SELECT COUNT(*) FROM rooms available_room
                    WHERE available_room.property_id = p.property_id
                      AND available_room.room_name = r.room_name
                      AND available_room.room_status = 'available') AS available_rooms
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

    $sql .= " ORDER BY CASE r.room_name
                  WHEN 'Standard Garden View' THEN 1
                  WHEN 'Cluster Standard Pool View' THEN 2
                  WHEN 'Deluxe Garden View' THEN 3
                  WHEN 'Cluster Deluxe Pool View' THEN 4
                  WHEN 'Premier Garden Villa' THEN 5
                  WHEN 'Premier Pool View' THEN 6
                  ELSE 7
              END, r.created_at DESC";
    $statement = $connection->prepare($sql);
    if ($params) {
        $statement->bind_param($types, ...$params);
    }
    $statement->execute();
    $rows = $statement->get_result()->fetch_all(MYSQLI_ASSOC);
    $statement->close();

    foreach ($rows as &$row) {
        $row['room_image'] = StayImage::forRoom($row['room_name'], $row['room_image']);
        $row['room_label'] = StayImage::label($row['room_image']);
    }
    unset($row);

    echo json_encode(['success' => true, 'stays' => $rows]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Unable to search accommodations.']);
}
=======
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
>>>>>>> ff4a8b4c497e59c6c5fac6925094ce196f914a17
