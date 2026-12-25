<?php
// db.php - shared by EVERY page in REVVY
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$conn = new mysqli("localhost", "root", "", "revvy");

if ($conn->connect_error) {
    die("Database connection failed: " . $conn->connect_error);
}

$conn->set_charset("utf8mb4");
require_once __DIR__ . '/schema_guard.php';
?>
