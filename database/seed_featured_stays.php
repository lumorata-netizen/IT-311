<?php

require_once __DIR__ . '/../config/Database.php';

header('Content-Type: text/plain');

$database = new Database();
$connection = $database->connect();

$owner = $connection->query(
    "SELECT user_id FROM users WHERE role = 'owner' AND account_status = 'active' ORDER BY user_id ASC LIMIT 1"
)->fetch_assoc();

if (!$owner) {
    echo "No active owner account exists. Register an owner first.\n";
    exit;
}

$ownerId = (int) $owner['user_id'];
$stays = [
    ['The Azure Residence', 'Manila, Philippines', 'Luxury Hotel', 4500, 'Luxury hotel in the heart of Manila.', 'https://images.unsplash.com/photo-1611892440504-42a792e24d32?w=900'],
    ['Casa Amara', 'Tagaytay, Philippines', 'Private Homestay', 3200, 'A cozy retreat with relaxing spaces.', 'https://images.unsplash.com/photo-1600210492486-724fe5c67fb0?w=900'],
    ['The Coastal Haven', 'Sorsogon, Philippines', 'Beach Resort', 3800, 'A relaxing getaway near the coast.', 'https://images.unsplash.com/photo-1571896349842-33c89424de2d?w=900'],
    ['Serenity House', 'Baguio, Philippines', 'Mountain Homestay', 2800, 'A comfortable home in a refreshing atmosphere.', 'https://images.unsplash.com/photo-1449158743715-0a90ebb6d2d8?w=900']
];

foreach ($stays as $stay) {
    [$name, $location, $type, $price, $description, $image] = $stay;
    [$city] = explode(',', $location);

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
        $address = $city . ', Philippines';
        $insertProperty = $connection->prepare(
            "INSERT INTO properties
             (owner_id, property_name, description, address, city, province, property_image, property_status)
             VALUES (?, ?, ?, ?, ?, 'Philippines', ?, 'approved')"
        );
        $insertProperty->bind_param(
            'isssss',
            $ownerId,
            $name,
            $description,
            $address,
            $city,
            $image
        );
        $insertProperty->execute();
        $propertyId = $insertProperty->insert_id;
        $insertProperty->close();
    }

    $roomStatement = $connection->prepare(
        "SELECT room_id FROM rooms WHERE property_id = ? LIMIT 1"
    );
    $roomStatement->bind_param('i', $propertyId);
    $roomStatement->execute();
    $room = $roomStatement->get_result()->fetch_assoc();
    $roomStatement->close();

    if (!$room) {
        $capacity = 4;
        $insertRoom = $connection->prepare(
            "INSERT INTO rooms
             (property_id, room_name, description, price_per_night, capacity, room_image, room_status)
             VALUES (?, 'Standard Room', ?, ?, ?, ?, 'available')"
        );
        $insertRoom->bind_param(
            'isdis',
            $propertyId,
            $description,
            $price,
            $capacity,
            $image
        );
        $insertRoom->execute();
        $insertRoom->close();
    }
}

echo "Featured stays are ready.\n";
