<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../config/Database.php';

$database = new Database();
$connection = $database->connect();
$sourceName = 'The Azure Residence';
$sourceStatement = $connection->prepare(
    'SELECT property_id, owner_id, property_type, address, city, province
     FROM properties
     WHERE property_name = ?
     LIMIT 1'
);
$sourceStatement->bind_param('s', $sourceName);
$sourceStatement->execute();
$sourceProperty = $sourceStatement->get_result()->fetch_assoc();
$sourceStatement->close();

if (!$sourceProperty) {
    fwrite(STDERR, "The Azure Residence property must exist before this migration can run.\n");
    $connection->close();
    exit(1);
}

$sourcePropertyId = (int) $sourceProperty['property_id'];
$stays = [
    [
        'name' => 'Premier Garden Villa',
        'property_description' => 'A private garden villa stay with premium resort amenities.',
        'room_description' => 'A private garden villa with premium resort amenities.',
        'price' => 10000,
        'capacity' => 7
    ],
    [
        'name' => 'Premier Pool View',
        'property_description' => 'A premier pool-view stay with resort amenities.',
        'room_description' => 'A premium stay overlooking the resort pool.',
        'price' => 9500,
        'capacity' => 7
    ]
];

$connection->begin_transaction();

try {
    foreach ($stays as $stay) {
        $propertyName = $stay['name'];
        $propertyLookup = $connection->prepare(
            'SELECT property_id FROM properties WHERE property_name = ? ORDER BY property_id LIMIT 2'
        );
        $propertyLookup->bind_param('s', $propertyName);
        $propertyLookup->execute();
        $propertyResults = $propertyLookup->get_result();

        if ($propertyResults->num_rows > 1) {
            throw new RuntimeException('Duplicate property names found for ' . $propertyName . '.');
        }

        $property = $propertyResults->fetch_assoc();
        $propertyLookup->close();

        if ($property) {
            $propertyId = (int) $property['property_id'];
        } else {
            $ownerId = (int) $sourceProperty['owner_id'];
            $propertyDescription = $stay['property_description'];
            $propertyType = $sourceProperty['property_type'];
            $address = $sourceProperty['address'];
            $city = $sourceProperty['city'];
            $province = $sourceProperty['province'];
            $propertyInsert = $connection->prepare(
                "INSERT INTO properties
                 (owner_id, property_name, description, property_type, address, city, province,
                  property_image, property_status)
                 VALUES (?, ?, ?, ?, ?, ?, ?, NULL, 'approved')"
            );
            $propertyInsert->bind_param(
                'issssss',
                $ownerId,
                $propertyName,
                $propertyDescription,
                $propertyType,
                $address,
                $city,
                $province
            );
            $propertyInsert->execute();
            $propertyId = $propertyInsert->insert_id;
            $propertyInsert->close();
        }

        $roomLookup = $connection->prepare(
            'SELECT room_id, property_id
             FROM rooms
             WHERE room_name = ?
             ORDER BY room_id
             LIMIT 2'
        );
        $roomLookup->bind_param('s', $propertyName);
        $roomLookup->execute();
        $roomResults = $roomLookup->get_result();

        if ($roomResults->num_rows > 1) {
            throw new RuntimeException('Duplicate room names found for ' . $propertyName . '.');
        }

        $room = $roomResults->fetch_assoc();
        $roomLookup->close();

        if ($room) {
            $roomId = (int) $room['room_id'];
            $roomPropertyId = (int) $room['property_id'];

            if ($roomPropertyId === $sourcePropertyId) {
                $bookingLookup = $connection->prepare(
                    'SELECT COUNT(*) AS booking_count FROM bookings WHERE room_id = ?'
                );
                $bookingLookup->bind_param('i', $roomId);
                $bookingLookup->execute();
                $bookingCount = (int) $bookingLookup->get_result()->fetch_assoc()['booking_count'];
                $bookingLookup->close();

                if ($bookingCount > 0) {
                    throw new RuntimeException(
                        'Cannot move ' . $propertyName . ' because it has existing bookings.'
                    );
                }

                $roomMove = $connection->prepare(
                    'UPDATE rooms SET property_id = ? WHERE room_id = ? AND property_id = ?'
                );
                $roomMove->bind_param('iii', $propertyId, $roomId, $sourcePropertyId);
                $roomMove->execute();
                $roomMove->close();
            } elseif ($roomPropertyId !== $propertyId) {
                throw new RuntimeException(
                    $propertyName . ' is already assigned to a different property.'
                );
            }
        } else {
            $roomDescription = $stay['room_description'];
            $price = $stay['price'];
            $capacity = $stay['capacity'];
            $roomInsert = $connection->prepare(
                "INSERT INTO rooms
                 (property_id, room_name, description, price_per_night, capacity, room_image, room_status)
                 VALUES (?, ?, ?, ?, ?, NULL, 'available')"
            );
            $roomInsert->bind_param(
                'issdi',
                $propertyId,
                $propertyName,
                $roomDescription,
                $price,
                $capacity
            );
            $roomInsert->execute();
            $roomInsert->close();
        }
    }

    $connection->commit();
} catch (Throwable $exception) {
    $connection->rollback();
    $connection->close();
    throw $exception;
}

$connection->close();
fwrite(STDOUT, "Premier Garden Villa and Premier Pool View are now separate properties.\n");
