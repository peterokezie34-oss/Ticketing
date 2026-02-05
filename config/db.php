<?php
// PDO connection for buk_shuttle (used by all pages)
$host = 'localhost';
$dbname = 'buk_shuttle';
$username = 'root';
$password = '';

$dsn = "mysql:host=$host;dbname=$dbname;charset=utf8mb4";

try {
    $pdo = new PDO($dsn, $username, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
} catch (PDOException $e) {
    //  Displays error details
    die("DB Connection failed: " . $e->getMessage());
}
?>