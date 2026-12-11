<?php
declare(strict_types=1);
// This is username and password for the app's default admin login (set in database.sql): admin / admin123
// Change it from the Profile page after your first login.
$host = '127.0.0.1';
$dbname = 'fixtrack';
$dbuser = 'root';
$dbpass = ''; // Change if your MySQL has a password.
try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4", $dbuser, $dbpass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
} catch (PDOException $e) {
    http_response_code(500);
    exit('Database connection failed. Start MySQL and import database.sql first.');
}
