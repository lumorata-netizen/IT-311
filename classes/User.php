
<?php

require_once __DIR__ . '/../config/Database.php';

class User
{
    private $connection;

    public function __construct()
    {
        $database = new Database();
        $this->connection = $database->connect();
    }

    // Find a user using their email address
    public function findByEmail($email)
    {
        $sql = "SELECT * FROM users WHERE email = ? LIMIT 1";

        $statement = $this->connection->prepare($sql);
        $statement->bind_param("s", $email);
        $statement->execute();

        $result = $statement->get_result();
        $user = $result->fetch_assoc();

        $statement->close();

        return $user;
    }

    // Register a new guest or owner account
    public function register($fullName, $email, $password, $phone, $role)
    {
        // Public registration only allows guest and owner roles
        if (!in_array($role, ['guest', 'owner'], true)) {
            return false;
        }

        // Check if the email is already registered
        if ($this->findByEmail($email)) {
            return false;
        }

        // Hash the password before saving it
        $hashedPassword = password_hash($password, PASSWORD_DEFAULT);

        $sql = "INSERT INTO users
                (full_name, email, password, phone, role)
                VALUES (?, ?, ?, ?, ?)";

        $statement = $this->connection->prepare($sql);

        $statement->bind_param(
            "sssss",
            $fullName,
            $email,
            $hashedPassword,
            $phone,
            $role
        );

        $success = $statement->execute();

        $statement->close();

        return $success;
    }
}
