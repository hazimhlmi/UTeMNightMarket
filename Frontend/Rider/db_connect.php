<?php
require_once __DIR__ . '/../../backend/db_config.php';

$dsn = 'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4';
$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,     
    PDO::ATTR_EMULATE_PREPARES   => false,                 
];

try {
    $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
   
} catch (\PDOException $e) {
    error_log("Database connection error: " . $e->getMessage());
    http_response_code(503);
    die("Could not connect to the database. Please check your connection settings and try again later.");
}
?>
