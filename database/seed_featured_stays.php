<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../config/Database.php';

$database = new Database();
$connection = $database->connect();

$owner = $connection->query(
    "SELECT user_id FROM users
     WHERE role IN ('owner', 'admin') AND account_status = 'active'
     ORDER BY (role = 'owner') DESC, user_id ASC LIMIT 1"
)->fetch_assoc();

if (!$owner) {
    fwrite(STDERR, "No active administrator or owner account exists.\n");
    exit(1);
}

$ownerId = (int) $owner['user_id'];
$stays = [
    ['The Azure Residence', 4500, 'A luxury hotel stay with welcoming resort amenities.', 'Luxury Hotel', 'Standard Garden View', 4],
    ['Casa Amara', 3200, 'A standard homestay with comfortable, relaxing spaces.', 'Standard Homestay', 'Cluster Standard Pool View', 4],
    ['The Coastal Haven', 3800, 'A beach and pool resort designed for a relaxing getaway.', 'Beach/Pool Resort', 'Deluxe Garden View', 4],
    ['Serenity House', 2800, 'A standard homestay in a comfortable, refreshing atmosphere.', 'Standard Homestay', 'Cluster Deluxe Pool View', 4],
    ['Premier Garden Villa', 10000, 'A private garden villa stay with premium resort amenities.', 'Luxury Hotel', 'Premier Garden Villa', 7],
    ['Premier Pool View', 9500, 'A premier pool-view stay with resort amenities.', 'Luxury Hotel', 'Premier Pool View', 7]
];
$resortAddress = 'Misibis Bay Resort, Cagraray Island, Sitio Mosboron, Misibis, Bacacay, 4509 Albay';

foreach ($stays as $stay) {
    [$name, $price, $description, $propertyType, $roomName, $capacity] = $stay;

    $propertyStatement = $connection->prepare(
        "SELECT property_id FROM properties WHERE property_name = ? LIMIT 1"
    );
    $propertyStatement->bind_param('s', $name);
    $propertyStatement->execute();
    $property = $propertyStatement->get_result()->fetch_assoc();
    $propertyStatement->close();

    if ($property) {
        $propertyId = (int) $property['property_id'];
    } else {
        $insertProperty = $connection->prepare(
            "INSERT INTO properties
             (owner_id, property_name, description, property_type, address, city, province, property_image, property_status)
             VALUES (?, ?, ?, ?, ?, 'Bacacay', 'Albay', NULL, 'approved')"
        );
        $insertProperty->bind_param(
            'issss',
            $ownerId,
            $name,
            $description,
            $propertyType,
            $resortAddress
        );
        $insertProperty->execute();
        $propertyId = $insertProperty->insert_id;
        $insertProperty->close();
    }

    $roomStatement = $connection->prepare(
        "SELECT room_id FROM rooms WHERE property_id = ? ORDER BY room_id LIMIT 1"
    );
    $roomStatement->bind_param('i', $propertyId);
    $roomStatement->execute();
    $room = $roomStatement->get_result()->fetch_assoc();
    $roomStatement->close();

    if ($room) {
        $roomId = (int) $room['room_id'];
        $updateRoom = $connection->prepare(
            "UPDATE rooms
             SET room_name = ?, description = ?, price_per_night = ?, capacity = ?,
                 room_image = NULL, room_status = 'available'
             WHERE room_id = ?"
        );
        $updateRoom->bind_param('ssdii', $roomName, $description, $price, $capacity, $roomId);
        $updateRoom->execute();
        $updateRoom->close();
    } else {
        $insertRoom = $connection->prepare(
            "INSERT INTO rooms
             (property_id, room_name, description, price_per_night, capacity, room_image, room_status)
             VALUES (?, ?, ?, ?, ?, NULL, 'available')"
        );
        $insertRoom->bind_param(
            'issdi',
            $propertyId,
            $roomName,
            $description,
            $price,
            $capacity
        );
        $insertRoom->execute();
        $insertRoom->close();
    }
}

fwrite(STDOUT, "Featured stays are ready.\n");