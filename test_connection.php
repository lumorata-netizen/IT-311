<<<<<<< HEAD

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
=======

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
>>>>>>> ff4a8b4c497e59c6c5fac6925094ce196f914a17
