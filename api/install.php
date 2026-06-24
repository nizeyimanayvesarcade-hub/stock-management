<?php
require_once 'config.php';
$hash = password_hash('admin123', PASSWORD_DEFAULT);
$stmt = $pdo->prepare("INSERT IGNORE INTO users (username, password, role, full_name) VALUES (?, ?, 'admin', 'Administrator')");
$stmt->execute(['admin', $hash]);
echo "Admin created";