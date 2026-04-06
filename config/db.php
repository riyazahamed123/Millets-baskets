<?php
session_start();

$host = 'localhost';
$dbname = 'corajseo_hellothozhi';
$username = 'corajseo_hello'; // Update with your DB username (e.g., 'rajse_dbuser')
$password = 'Hello@12345';     // Update with your DB password (e.g., 'your_secure_password')

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    die("Database connection failed. Please check your credentials in config/db.php.");
}

// Multi-language System Logic
if (isset($_GET['lang']) && in_array($_GET['lang'], ['en', 'ta'])) {
    $_SESSION['lang'] = $_GET['lang'];
}
$lang = $_SESSION['lang'] ?? 'en';
$translations = require __DIR__ . "/../lang/{$lang}.php";

function t($key) {
    global $translations;
    return $translations[$key] ?? $key;
}
?>