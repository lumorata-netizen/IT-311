<<<<<<< HEAD

<?php

class Database {

    private $host = "localhost";
    private $port = 3307;
    private $database = "hotel_manager_db";
    private $username = "root";
    private $password = "";

    public $connection;

    public function connect() {

        $this->connection = null;

        if (!extension_loaded("mysqli")) {
            throw new RuntimeException(
                "The mysqli PHP extension is not enabled."
            );
        }

        try {

            $this->connection = new mysqli(
                $this->host,
                $this->username,
                $this->password,
                $this->database,
                $this->port
            );

            if ($this->connection->connect_error) {
                throw new Exception(
                    $this->connection->connect_error
                );
            }

            $this->connection->set_charset("utf8mb4");

            return $this->connection;

        } catch (Exception $e) {

            error_log("Database connection error: " . $e->getMessage());

            throw new RuntimeException(
                "Unable to connect to the database."
            );
        }
    }
}
=======

<?php

class Database {

    private $host = "localhost";
    private $port = 3307;
    private $database = "hotel_manager_db";
    private $username = "root";
    private $password = "";

    public $connection;

    public function connect() {

        $this->connection = null;

        if (!extension_loaded("mysqli")) {
            throw new RuntimeException(
                "The mysqli PHP extension is not enabled."
            );
        }

        try {

            $this->connection = new mysqli(
                $this->host,
                $this->username,
                $this->password,
                $this->database,
                $this->port
            );

            if ($this->connection->connect_error) {
                throw new Exception(
                    $this->connection->connect_error
                );
            }

            $this->connection->set_charset("utf8mb4");

            return $this->connection;

        } catch (Exception $e) {

            error_log("Database connection error: " . $e->getMessage());

            throw new RuntimeException(
                "Unable to connect to the database."
            );
        }
    }
}
>>>>>>> ff4a8b4c497e59c6c5fac6925094ce196f914a17
