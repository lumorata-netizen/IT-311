<<<<<<< HEAD

<?php

require_once __DIR__ . '/User.php';

class Auth
{
    private $user;

    public function __construct()
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        $this->user = new User();
    }

    // Register a new account
    public function register($fullName, $email, $password, $phone)
    {
        return $this->user->register(
            $fullName,
            $email,
            $password,
            $phone
        );
    }

    // Log in an existing user
    public function login($email, $password)
    {
        $account = $this->user->findByEmail($email);

        if (!$account) {
            return false;
        }

        if (!password_verify($password, $account['password'])) {
            return false;
        }

        // ADDED: Check whether the account is active
        if (($account['account_status'] ?? '') !== 'active') {
            return false;
        }

        // Prevent session fixation
        session_regenerate_id(true);

        // Store authenticated user information
        $_SESSION['user_id'] = $account['user_id'];
        $_SESSION['full_name'] = $account['full_name'];
        $_SESSION['email'] = $account['email'];
        $_SESSION['role'] = $account['role'];

        return true;
    }

    // Check whether a user is logged in
    public function isLoggedIn()
    {
        return isset($_SESSION['user_id']);
    }

    // Get the currently logged-in user
    public function getUser()
    {
        if (!$this->isLoggedIn()) {
            return null;
        }

        return [
            'id' => $_SESSION['user_id'],
            'full_name' => $_SESSION['full_name'],
            'email' => $_SESSION['email'],
            'role' => $_SESSION['role']
        ];
    }

    // Check the user's role
    public function hasRole($role)
    {
        return $this->isLoggedIn()
            && $_SESSION['role'] === $role;
    }

    // Log out the current user
    public function logout()
    {
        $_SESSION = [];

        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();

            setcookie(
                session_name(),
                '',
                time() - 42000,
                $params['path'],
                $params['domain'],
                $params['secure'],
                $params['httponly']
            );
        }

        session_destroy();
    }
}
=======

<?php

require_once __DIR__ . '/User.php';

class Auth
{
    private $user;

    public function __construct()
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        $this->user = new User();
    }

    // Register a new account
    public function register($fullName, $email, $password, $phone, $role)
    {
        return $this->user->register(
            $fullName,
            $email,
            $password,
            $phone,
            $role
        );
    }

    // Log in an existing user
    public function login($email, $password)
    {
        $account = $this->user->findByEmail($email);

        if (!$account) {
            return false;
        }

        if (!password_verify($password, $account['password'])) {
            return false;
        }

        // ADDED: Check whether the account is active
        if (($account['account_status'] ?? '') !== 'active') {
            return false;
        }

        // Prevent session fixation
        session_regenerate_id(true);

        // Store authenticated user information
        $_SESSION['user_id'] = $account['user_id'];
        $_SESSION['full_name'] = $account['full_name'];
        $_SESSION['email'] = $account['email'];
        $_SESSION['role'] = $account['role'];

        return true;
    }

    // Check whether a user is logged in
    public function isLoggedIn()
    {
        return isset($_SESSION['user_id']);
    }

    // Get the currently logged-in user
    public function getUser()
    {
        if (!$this->isLoggedIn()) {
            return null;
        }

        return [
            'id' => $_SESSION['user_id'],
            'full_name' => $_SESSION['full_name'],
            'email' => $_SESSION['email'],
            'role' => $_SESSION['role']
        ];
    }

    // Check the user's role
    public function hasRole($role)
    {
        return $this->isLoggedIn()
            && $_SESSION['role'] === $role;
    }

    // Log out the current user
    public function logout()
    {
        $_SESSION = [];

        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();

            setcookie(
                session_name(),
                '',
                time() - 42000,
                $params['path'],
                $params['domain'],
                $params['secure'],
                $params['httponly']
            );
        }

        session_destroy();
    }
}
>>>>>>> ff4a8b4c497e59c6c5fac6925094ce196f914a17
