<<<<<<< HEAD
<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../config/Database.php';

$fullName = trim((string) getenv('HOTEL_MANAGER_ADMIN_NAME'));
$email = trim((string) getenv('HOTEL_MANAGER_ADMIN_EMAIL'));
$password = getenv('HOTEL_MANAGER_ADMIN_PASSWORD');

if (
    $fullName === '' ||
    !filter_var($email, FILTER_VALIDATE_EMAIL) ||
    $password === false ||
    strlen($password) < 12
) {
    fwrite(STDERR, "Enter a name, valid email, and password of at least 12 characters.\n");
    exit(1);
}

$connection = (new Database())->connect();
$check = $connection->prepare('SELECT user_id FROM users WHERE email = ? LIMIT 1');
$check->bind_param('s', $email);
$check->execute();
$existingAccount = $check->get_result()->fetch_assoc();
$check->close();

if ($existingAccount) {
    fwrite(STDERR, "That email is already registered. No account or role was changed.\n");
    $connection->close();
    exit(1);
}

$hashedPassword = password_hash($password, PASSWORD_DEFAULT);
$insert = $connection->prepare(
    "INSERT INTO users (full_name, email, password, role) VALUES (?, ?, ?, 'admin')"
);
$insert->bind_param('sss', $fullName, $email, $hashedPassword);
$insert->execute();
$insert->close();
$connection->close();

fwrite(STDOUT, "Administrator account created for {$email}.\n");
=======
<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../config/Database.php';

$fullName = trim((string) getenv('HOTEL_MANAGER_ADMIN_NAME'));
$email = trim((string) getenv('HOTEL_MANAGER_ADMIN_EMAIL'));
$password = getenv('HOTEL_MANAGER_ADMIN_PASSWORD');

if (
    $fullName === '' ||
    !filter_var($email, FILTER_VALIDATE_EMAIL) ||
    $password === false ||
    strlen($password) < 12
) {
    fwrite(STDERR, "Enter a name, valid email, and password of at least 12 characters.\n");
    exit(1);
}

$connection = (new Database())->connect();
$check = $connection->prepare('SELECT user_id FROM users WHERE email = ? LIMIT 1');
$check->bind_param('s', $email);
$check->execute();
$existingAccount = $check->get_result()->fetch_assoc();
$check->close();

if ($existingAccount) {
    fwrite(STDERR, "That email is already registered. No account or role was changed.\n");
    $connection->close();
    exit(1);
}

$hashedPassword = password_hash($password, PASSWORD_DEFAULT);
$insert = $connection->prepare(
    "INSERT INTO users (full_name, email, password, role) VALUES (?, ?, ?, 'admin')"
);
$insert->bind_param('sss', $fullName, $email, $hashedPassword);
$insert->execute();
$insert->close();
$connection->close();

fwrite(STDOUT, "Administrator account created for {$email}.\n");
>>>>>>> ff4a8b4c497e59c6c5fac6925094ce196f914a17
