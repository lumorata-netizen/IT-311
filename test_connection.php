
<?php

require_once __DIR__ . '/config/Database.php';

$database = new Database();

try {

    $connection = $database->connect();

    echo "Database connection successful!";

    $connection->close();

} catch (RuntimeException $e) {

    echo $e->getMessage();

}
