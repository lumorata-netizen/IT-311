<?php

require_once __DIR__ . '/classes/Auth.php';

// Initialize authentication
$auth = new Auth();

// Destroy the current user session
$auth->logout();

// Redirect to login page
header('Location: login.php');
exit;

?>