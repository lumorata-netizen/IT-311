<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../config/Database.php';

$database = new Database();
$connection = $database->connect();
$columnResult = $connection->query("SHOW COLUMNS FROM properties LIKE 'property_type'");
$hasPropertyType = $columnResult && $columnResult->num_rows > 0;

if (!$hasPropertyType) {
    $connection->query(
        "ALTER TABLE properties
         ADD COLUMN property_type ENUM('Standard Homestay', 'Beach/Pool Resort', 'Luxury Hotel')
         NOT NULL DEFAULT 'Standard Homestay' AFTER description"
    );
    $connection->query(
        "UPDATE properties
         SET property_type = CASE
             WHEN LOWER(description) LIKE '%luxury%' THEN 'Luxury Hotel'
             WHEN LOWER(description) LIKE '%coast%'
               OR LOWER(description) LIKE '%beach%'
               OR LOWER(description) LIKE '%pool%' THEN 'Beach/Pool Resort'
             ELSE 'Standard Homestay'
         END"
    );
}

$updateLocation = $connection->prepare(
    "UPDATE properties
     SET address = ?, city = 'Bacacay', province = 'Albay'
     WHERE address IN (?, ?, ?, ?)"
);
$location = 'Misibis Bay Resort, Cagraray Island, Sitio Mosboron, Misibis, Bacacay, 4509 Albay';
$legacyAddress1 = 'Manila, Philippines';
$legacyAddress2 = 'Tagaytay, Philippines';
$legacyAddress3 = 'Sorsogon, Philippines';
$legacyAddress4 = 'Baguio, Philippines';
$updateLocation->bind_param(
    'sssss',
    $location,
    $legacyAddress1,
    $legacyAddress2,
    $legacyAddress3,
    $legacyAddress4
);
$updateLocation->execute();
$updatedLocations = $updateLocation->affected_rows;
$updateLocation->close();

$descriptionUpdate = $connection->query(
    "UPDATE properties
     SET description = CASE property_name
         WHEN 'The Azure Residence' THEN 'A luxury hotel stay with welcoming resort amenities.'
         WHEN 'Casa Amara' THEN 'A standard homestay with comfortable, relaxing spaces.'
         WHEN 'The Coastal Haven' THEN 'A beach and pool resort designed for a relaxing getaway.'
         WHEN 'Serenity House' THEN 'A standard homestay in a comfortable, refreshing atmosphere.'
     END
     WHERE property_name IN (
         'The Azure Residence',
         'Casa Amara',
         'The Coastal Haven',
         'Serenity House'
     )
       AND description IN (
         'Luxury hotel in the heart of Manila.',
         'A cozy retreat with relaxing spaces.',
         'A relaxing getaway near the coast.',
         'A comfortable home in a refreshing atmosphere.'
     )"
);
$updatedDescriptions = $descriptionUpdate ? $connection->affected_rows : 0;

fwrite(
    STDOUT,
    'Property metadata is ready. Updated ' . $updatedLocations . ' legacy location(s) and '
    . $updatedDescriptions . " legacy description(s).\n"
);
