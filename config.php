<?php
session_start();

// Local XAMPP MySQL
$host = '127.0.0.1';
$username = 'root';
$password = '';
$dbname = 'intern_management';

$conn = new mysqli($host, $username, $password, $dbname);
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}
$conn->set_charset('utf8mb4');

require_once __DIR__ . '/includes/schema.php';
schema_ensure($conn);
?>
