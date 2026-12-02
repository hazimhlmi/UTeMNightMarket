<?php
// backend/db_connect.php

require_once __DIR__ . '/db_config.php';

try {
    $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);
    $conn->set_charset('utf8mb4');
} catch (mysqli_sql_exception $exception) {
    error_log('Database connection failed: ' . $exception->getMessage());
    http_response_code(503);
    header('Content-Type: application/json');
    exit(json_encode(['error' => 'Database connection failed.']));
}
