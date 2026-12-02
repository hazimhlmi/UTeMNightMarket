<?php
// backend/get-order-details.php

// Set headers for JSON response and allow cross-origin requests
header('Content-Type: application/json');
// IMPORTANT: In production, replace '*' with your specific frontend domain(s)
// For example: header('Access-Control-Allow-Origin: https://yourfrontend.com');
header('Access-Control-Allow-Origin: *'); // REMEMBER TO CHANGE FOR PRODUCTION!
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

// Handle OPTIONS preflight request (for CORS)
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

// Include database connection
// Ensure db_connect.php correctly establishes a $conn object and handles connection errors
require_once 'db_connect.php';

// Get order_id from GET request (e.g., ?order_id=123)
$orderId = $_GET['order_id'] ?? null;

// Validate that order_id is provided and is a positive integer
if (!$orderId || !filter_var($orderId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])) {
    echo json_encode(["success" => false, "error" => "Invalid or missing Order ID."]);
    http_response_code(400); // Bad Request
    exit();
}

$order = []; // To store the main order details

try {
    // Prepare SQL query to get ONLY the details directly from the 'orders' table
    // as required by the simplified frontend: order_id, total_price, and order_status.
    $sql = "
        SELECT
            order_id,
            total_price,
            order_status
        FROM
            orders
        WHERE
            order_id = ?;
    ";

    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        throw new Exception("SQL prepare failed: " . $conn->error);
    }

    $stmt->bind_param("i", $orderId);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows > 0) {
        $row = $result->fetch_assoc(); // Only one row expected for a single order_id

        // Populate main order details with only the required fields
        $order = [
            "order_id" => (int)$row['order_id'],
            "total_price" => (float)$row['total_price'],
            "order_status" => $row['order_status']
        ];

        echo json_encode(["success" => true, "order" => $order]);
    } else {
        // No order found for the given ID
        echo json_encode(["success" => false, "error" => "Order not found."]);
        http_response_code(404); // Not Found
    }

} catch (Exception $e) {
    // Log any errors that occur during the process
    error_log("Error fetching order details: " . $e->getMessage());
    echo json_encode(["success" => false, "error" => "An error occurred while fetching order details."]);
    http_response_code(500); // Internal Server Error
} finally {
    // Close the statement and connection
    if ($stmt) {
        $stmt->close();
    }
    if ($conn) {
        $conn->close();
    }
}
?>


