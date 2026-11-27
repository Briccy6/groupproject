<?php
if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/functions.php';

if (empty($_SESSION['user_id'])) {
    header('Location: ' . url('auth/login.php'));
    exit;
}
$user = current_user();
if (!$user || empty($user['is_active'])) {
    $_SESSION = [];
    session_destroy();
    header('Location: ' . url('auth/login.php?inactive=1'));
    exit;
}
$_SESSION['user_name'] = $user['name'];
$_SESSION['user_role'] = $user['role'];
$_SESSION['employee_id'] = $user['employee_id'];
