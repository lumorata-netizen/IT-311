<<<<<<< HEAD
<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../config/Database.php';

$email = trim((string) getenv('HOTEL_MANAGER_ADMIN_EMAIL'));
$password = getenv('HOTEL_MANAGER_ADMIN_PASSWORD');

if (
    !filter_var($email, FILTER_VALIDATE_EMAIL) ||
    $password === false ||
    strlen($password) < 12
) {
    fwrite(STDERR, "Enter a valid email and password of at least 12 characters.\n");
    exit(1);
}

$connection = (new Database())->connect();
$statement = $connection->prepare(
    "UPDATE users
     SET password = ?
     WHERE email = ? AND role = 'admin' AND account_status = 'active'"
);
$hashedPassword = password_hash($password, PASSWORD_DEFAULT);
$statement->bind_param('ss', $hashedPassword, $email);
$statement->execute();

if ($statement->affected_rows !== 1) {
    fwrite(STDERR, "No active admin account was updated. Check the email and account status.\n");
    $statement->close();
    $connection->close();
    exit(1);
}

$statement->close();
$connection->close();

fwrite(STDOUT, "Admin password updated for {$email}.\n");
=======
<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../config/Database.php';

$email = trim((string) getenv('HOTEL_MANAGER_ADMIN_EMAIL'));
$password = getenv('HOTEL_MANAGER_ADMIN_PASSWORD');

if (
    !filter_var($email, FILTER_VALIDATE_EMAIL) ||
    $password === false ||
    strlen($password) < 12
) {
    fwrite(STDERR, "Enter a valid email and password of at least 12 characters.\n");
    exit(1);
}

$connection = (new Database())->connect();
$statement = $connection->prepare(
    "UPDATE users
     SET password = ?
     WHERE email = ? AND role = 'admin' AND account_status = 'active'"
);
$hashedPassword = password_hash($password, PASSWORD_DEFAULT);
$statement->bind_param('ss', $hashedPassword, $email);
$statement->execute();

if ($statement->affected_rows !== 1) {
    fwrite(STDERR, "No active admin account was updated. Check the email and account status.\n");
    $statement->close();
    $connection->close();
    exit(1);
}

$statement->close();
$connection->close();

fwrite(STDOUT, "Admin password updated for {$email}.\n");
>>>>>>> ff4a8b4c497e59c6c5fac6925094ce196f914a17
