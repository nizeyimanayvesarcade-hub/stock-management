<?php
session_start();
error_reporting(0);   // No raw errors shown to users
ini_set('display_errors', 0);

$host = 'localhost';
$db   = 'stock_management';
$user = 'root';
$pass = '';
$charset = 'utf8mb4';

$dsn = "mysql:host=$host;dbname=$db;charset=$charset";
$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
];

try {
    $pdo = new PDO($dsn, $user, $pass, $options);
} catch (PDOException $e) {
    die("Database connection failed. Please try again later.");
}

define('BASE_URL', 'http://localhost/stock');   // <-- change to your domain

// ---- Helper functions ----
function isLoggedIn() {
    return isset($_SESSION['user_id']);
}
function isAdmin() {
    return isset($_SESSION['role']) && $_SESSION['role'] === 'admin';
}
function redirect($url) {
    header("Location: $url");
    exit;
}

// ---- CSRF Protection ----
function generateCsrfToken() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}
function verifyCsrfToken($token) {
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

// ---- Login attempt limiter ----
function recordLoginAttempt($username) {
    global $pdo;
    $ip = $_SERVER['REMOTE_ADDR'];
    $stmt = $pdo->prepare("INSERT INTO login_attempts (ip_address, username) VALUES (?,?)");
    $stmt->execute([$ip, $username]);
}
function tooManyAttempts($username) {
    global $pdo;
    $ip = $_SERVER['REMOTE_ADDR'];
    $cutoff = date('Y-m-d H:i:s', strtotime('-15 minutes'));
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM login_attempts WHERE (ip_address=? OR username=?) AND attempted_at > ?");
    $stmt->execute([$ip, $username, $cutoff]);
    return $stmt->fetchColumn() >= 5;
}

// ---- Input validation helpers ----
function validateDate($date) {
    return (bool)strtotime($date);
}
function validateNumber($num, $min = 0) {
    return is_numeric($num) && $num >= $min;
}
function validateEmail($email) {
    return filter_var($email, FILTER_VALIDATE_EMAIL);
}

// ---- Notification (flash message) ----
function setFlash($type, $message) {
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}
function getFlash() {
    if (isset($_SESSION['flash'])) {
        $flash = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $flash;
    }
    return null;
}

// ---- Activity log ----
function logActivity($action, $table = null, $recordId = null, $details = null) {
    global $pdo;
    $stmt = $pdo->prepare("INSERT INTO activity_log (user_id, action, table_name, record_id, details) VALUES (?,?,?,?,?)");
    $stmt->execute([$_SESSION['user_id'] ?? 0, $action, $table, $recordId, $details]);
}

// ---- Email function (for password reset) ----
function sendResetEmail($email, $subject, $message) {
    $headers = "From: noreply@stockmanagement.com\r\n";
    $headers .= "Content-Type: text/plain; charset=UTF-8\r\n";
    return mail($email, $subject, $message, $headers);
}
?>