<<<<<<< HEAD
<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/database/create_admin.php';
=======

<?php

require_once __DIR__ . '/config/Database.php';

$database = new Database();
$connection = $database->connect();

$fullName = "System Administrator";
$email = "admin@gmail.com";
$password = "admin1234";
$phone = "";

$hashedPassword = password_hash($password, PASSWORD_DEFAULT);

$check = $connection->prepare(
    "SELECT user_id FROM users WHERE email = ? LIMIT 1"
);

$check->bind_param("s", $email);
$check->execute();

$result = $check->get_result();

if ($result->num_rows > 0) {
    exit("An account with this email already exists.");
}

$check->close();

$sql = "INSERT INTO users
        (full_name, email, password, phone, role, account_status)
        VALUES (?, ?, ?, ?, 'admin', 'active')";

$statement = $connection->prepare($sql);

$statement->bind_param(
    "ssss",
    $fullName,
    $email,
    $hashedPassword,
    $phone
);

if ($statement->execute()) {
    echo "Administrator account created successfully!";
} else {
    echo "Error: " . $statement->error;
}

$statement->close();
$connection->close();

?>
>>>>>>> ff4a8b4c497e59c6c5fac6925094ce196f914a17
