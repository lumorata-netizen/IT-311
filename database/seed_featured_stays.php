<<<<<<< HEAD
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
    ['Serenity House', 2800, 'A standard homestay in a comfortable, refreshing atmosphere.', 'Standard Homestay', 'Cluster Deluxe Pool View', 4]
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

$additionalRooms = [
    ['Premier Garden Villa', 10000, 7],
    ['Premier Pool View', 9500, 7]
];
$azureStatement = $connection->prepare(
    "SELECT property_id FROM properties WHERE property_name = 'The Azure Residence' LIMIT 1"
);
$azureStatement->execute();
$azure = $azureStatement->get_result()->fetch_assoc();
$azureStatement->close();

if (!$azure) {
    fwrite(STDERR, "The Azure Residence property could not be found.\n");
    exit(1);
}
$azurePropertyId = (int) $azure['property_id'];

foreach ($additionalRooms as $room) {
    [$roomName, $price, $capacity] = $room;
    $roomStatement = $connection->prepare(
        "SELECT room_id FROM rooms WHERE property_id = ? AND room_name = ? LIMIT 1"
    );
    $roomStatement->bind_param('is', $azurePropertyId, $roomName);
    $roomStatement->execute();
    $existingRoom = $roomStatement->get_result()->fetch_assoc();
    $roomStatement->close();

    $description = 'Comfortable accommodation for your stay.';
    if ($existingRoom) {
        $roomId = (int) $existingRoom['room_id'];
        $updateRoom = $connection->prepare(
            "UPDATE rooms
             SET description = ?, price_per_night = ?, capacity = ?,
                 room_image = NULL, room_status = 'available'
             WHERE room_id = ?"
        );
        $updateRoom->bind_param('sdii', $description, $price, $capacity, $roomId);
        $updateRoom->execute();
        $updateRoom->close();
    } else {
        $insertRoom = $connection->prepare(
            "INSERT INTO rooms
             (property_id, room_name, description, price_per_night, capacity, room_image, room_status)
             VALUES (?, ?, ?, ?, ?, NULL, 'available')"
        );
        $insertRoom->bind_param('issdi', $azurePropertyId, $roomName, $description, $price, $capacity);
        $insertRoom->execute();
        $insertRoom->close();
    }
}

fwrite(STDOUT, "Featured stays are ready.\n");
=======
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
>>>>>>> ff4a8b4c497e59c6c5fac6925094ce196f914a17
