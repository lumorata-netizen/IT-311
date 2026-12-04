<<<<<<< HEAD
<?php

require_once __DIR__ . '/classes/Auth.php';

// Initialize authentication
$auth = new Auth();

// Destroy the current user session
$auth->logout();

// Redirect to login page
header('Location: login.php');
exit;

=======
<?php

require_once __DIR__ . '/classes/Auth.php';

// Initialize authentication
$auth = new Auth();

// Destroy the current user session
$auth->logout();

// Redirect to login page
header('Location: login.php');
exit;

>>>>>>> ff4a8b4c497e59c6c5fac6925094ce196f914a17
?>