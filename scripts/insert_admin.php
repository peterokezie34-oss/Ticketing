<?php
// scripts/insert_admin.php
// Usage: php scripts/insert_admin.php
// Make sure config/db.php is accessible from script folder (adjust path if needed)

require_once __DIR__ . '/../config/db.php';

// change these if you want different details
$email = 'BSBETS2@admin.com';
$password = 'Bsbets2025';
$name = 'BUK Admin';

try {
    // check exists
    $stmt = $pdo->prepare("SELECT id FROM passengers WHERE email = ?");
    $stmt->execute([$email]);
    if ($stmt->fetch()) {
        echo "Admin with email {$email} already exists.\n";
        exit;
    }

    $hash = password_hash($password, PASSWORD_BCRYPT);
    $stmt = $pdo->prepare("INSERT INTO admins (name,email,password) VALUES (?,?,?)");
    $stmt->execute([$name, $email, $hash]);

    echo "Admin inserted: {$email}\n";
    echo "Password: {$password}\n";
    echo "Please remove this script after use for security.\n";
} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
}