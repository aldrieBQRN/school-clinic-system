<?php

/**
 * Database Connection Configuration
 * Establishes the shared PDO connection.
 */

// Keep PHP dates and times aligned with the database's local time.
date_default_timezone_set('Asia/Manila');

$host = 'localhost';
$dbname = 'kccf_clinic_db';
$username = 'root';
$password = '';

try {
    $conn = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4", $username, $password);
    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $conn->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    die("Database Connection Failed: " . $e->getMessage());
}
