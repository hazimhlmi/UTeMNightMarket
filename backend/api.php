<?php
// backend/api.php

// Set headers for JSON response and allow cross-origin requests (for development)
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *'); // Allow requests from any origin (adjust for production)
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

// Include database connection
require_once 'db_connect.php';
require_once __DIR__ . '/stall_image.php';

// Get pagination parameters from GET request
$offset = isset($_GET['offset']) ? (int)$_GET['offset'] : 0;
$limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 9; // Default limit of 9 stalls

// Sanitize and get search term
$searchTerm = isset($_GET['search']) ? $conn->real_escape_string($_GET['search']) : '';

// Ensure limit is not excessively large
if ($limit <= 0 || $limit > 50) { // Max 50 items per request
    $limit = 9;
}
if ($offset < 0) {
    $offset = 0;
}

$merchants = []; // Initialize an empty array for merchants

try {
    // Build the SQL query
    // Join Merchants with Address to get address details
   $sql = "SELECT 
            m.merchant_id, 
            m.store_name, 
            m.description, 
            m.opening_time, 
            m.closing_time, 
            m.day_of_week, 
            m.image_url,
            a.address_line,
            a.city,
            a.state,
            a.postal_code,
            u.profile_picture_url
        FROM 
            Merchants m
        LEFT JOIN 
            Address a ON m.address_id = a.address_id
        LEFT JOIN
            user u ON m.user_id = u.user_id";
    // Add search condition if a search term is provided
    if (!empty($searchTerm)) {
        $sql .= " WHERE 
                    m.store_name LIKE '%$searchTerm%' 
                    OR m.description LIKE '%$searchTerm%'
                    OR a.address_line LIKE '%$searchTerm%'
                    OR a.city LIKE '%$searchTerm%'";
    }

    // Add pagination
    $sql .= " ORDER BY m.merchant_id ASC LIMIT ? OFFSET ?";

    // Prepare statement
    $stmt = $conn->prepare($sql);

    if ($stmt === false) {
        throw new Exception("Prepare failed: " . $conn->error);
    }

    // Bind parameters
    $stmt->bind_param("ii", $limit, $offset);

    // Execute query
    $stmt->execute();

    // Get results
    $result = $stmt->get_result();

    while ($row = $result->fetch_assoc()) {
        $row['image_url'] = resolveStallImage($row['profile_picture_url'], $row['image_url']);
        unset($row['profile_picture_url']);
        $merchants[] = $row;
    }

    // Close statement
    $stmt->close();

    // Return merchants as JSON
    echo json_encode($merchants);

} catch (Exception $e) {
    // Log and return error
    error_log("Error in api.php: " . $e->getMessage());
    echo json_encode(["error" => "An error occurred while fetching merchant data.", "details" => $e->getMessage()]);
} finally {
    // Close database connection
    $conn->close();
}
?>
