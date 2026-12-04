<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../config/Database.php';

$database = new Database();
$connection = $database->connect();
$columns = [
    'discount_percentage' => "ALTER TABLE bookings
        ADD COLUMN discount_percentage DECIMAL(5,2) NOT NULL DEFAULT 0.00 AFTER total_price",
    'discount_amount' => "ALTER TABLE bookings
        ADD COLUMN discount_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER discount_percentage"
];
$addedColumns = [];

foreach ($columns as $columnName => $alterSql) {
    $columnResult = $connection->query(
        "SHOW COLUMNS FROM bookings LIKE '" . $connection->real_escape_string($columnName) . "'"
    );

    if ($columnResult === false) {
        throw new RuntimeException('Unable to inspect booking pricing columns.');
    }

    if ($columnResult->num_rows === 0) {
        if ($connection->query($alterSql) === false) {
            throw new RuntimeException('Unable to add booking column ' . $columnName . '.');
        }
        $addedColumns[] = $columnName;
    }
}

$connection->close();
fwrite(
    STDOUT,
    $addedColumns
        ? 'Added booking pricing columns: ' . implode(', ', $addedColumns) . ".\n"
        : "Booking pricing columns are already present.\n"
);
