<?php
// backend/get_stall_data.php

// Set headers for JSON response and allow cross-origin requests
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *'); // Adjust for production: specify your frontend domain
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

// Handle OPTIONS preflight request (for CORS)
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

// Include database connection
require_once 'db_connect.php';
require_once __DIR__ . '/stall_image.php';

// Get merchant_id from GET request
$merchant_id = isset($_GET['stallId']) ? (int)$_GET['stallId'] : 0;

if ($merchant_id === 0) {
    echo json_encode(['success' => false, 'message' => 'Invalid or missing stallId.']);
    http_response_code(400); // Bad Request
    exit();
}

$stallData = [];
$menuItems = [];

try {
    // Fetch Stall/Merchant details from the 'Merchants' table
    $stmt = $conn->prepare("
        SELECT
            m.merchant_id,
            m.store_name,
            m.description,
            m.opening_time,
            m.closing_time,
            m.day_of_week,
            m.image_url,
            u.profile_picture_url, -- Add this line
            a.address_line,
            a.city,
            a.state,
            a.postal_code
        FROM Merchants m
        LEFT JOIN User u ON m.user_id = u.user_id
        LEFT JOIN Address a ON m.address_id = a.address_id
        LEFT JOIN Location l ON a.location_id = l.location_id
        WHERE m.merchant_id = ?
    ");
    $stmt->bind_param("i", $merchant_id);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows > 0) {
        $stallData = $result->fetch_assoc();
        $stallData['image_url'] = resolveStallImage($stallData['profile_picture_url'], $stallData['image_url']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Stall not found.']);
        http_response_code(404); // Not Found
        $stmt->close();
        exit();
    }
    $stmt->close();

    // Fetch Menu Items from the 'Food_Items' table for the Stall
    $stmt = $conn->prepare("
        SELECT
            food_id AS id,         -- Map to 'id' for frontend consistency
            food_name AS name,     -- Map to 'name' for frontend consistency
            description,
            price,
            image_url              -- Keep as image_url, frontend will adjust path
        FROM Food_Items
        WHERE merchant_id = ?
    ");
    $stmt->bind_param("i", $merchant_id);
    $stmt->execute();
    $menuResult = $stmt->get_result();

    while ($row = $menuResult->fetch_assoc()) {
        $menuItems[] = $row;
    }
    $stmt->close();

    // Combine stall data and menu items into a single response
    echo json_encode([
        'success' => true,
        'stall_info' => $stallData,
        'menu_items' => $menuItems
    ]);
    http_response_code(200); // OK

} catch (Exception $e) {
    error_log("Error fetching stall data: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'An error occurred while fetching stall data.']);
    http_response_code(500); // Internal Server Error
} finally {
    // Close database connection
    $conn->close();
}
?>
