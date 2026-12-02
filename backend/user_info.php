<?php
// backend/user_info.php

// Set headers for JSON response and allow cross-origin requests
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *'); // Adjust for production
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

// Handle OPTIONS preflight request (for CORS)
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

// Include database connection
require_once 'db_connect.php';

// Get raw POST data
$input = file_get_contents('php://input');
$data = json_decode($input, true);

// Validate input
if (json_last_error() !== JSON_ERROR_NONE || !isset($data['userId'], $data['phoneNumber'], $data['streetAddress'], $data['city'], $data['state'], $data['postalCode'])) {
    echo json_encode(['success' => false, 'message' => 'Invalid input. Missing required fields.']);
    http_response_code(400); // Bad Request
    exit();
}

$userId = (int)$data['userId'];
$phoneNumber = trim($data['phoneNumber']);
$streetAddress = trim($data['streetAddress']);
$city = trim($data['city']);
$state = trim($data['state']);
$postalCode = trim($data['postalCode']);

// Server-side validation
if (empty($userId) || empty($phoneNumber) || empty($streetAddress) || empty($city) || empty($state) || empty($postalCode)) {
    echo json_encode(['success' => false, 'message' => 'All fields are required.']);
    http_response_code(400);
    exit();
}

// Basic phone number format validation (can be more robust)
if (!preg_match('/^[0-9]{10,11}$/', $phoneNumber)){
    echo json_encode(['success' => false, 'message' => 'Invalid phone number format.']);
    http_response_code(400);
    exit();
}

// Basic postal code format validation
if (!preg_match('/^[0-9]{5}$/', $postalCode)) {
    echo json_encode(['success' => false, 'message' => 'Invalid postal code format.']);
    http_response_code(400);
    exit();
}

try {
    // Start transaction for atomicity
    $conn->begin_transaction();

    // 1. Update phone_number in User table
    // Check if phone number is already taken by another user
    $stmt = $conn->prepare("SELECT user_id FROM User WHERE phone_number = ? AND user_id != ?");
    $stmt->bind_param("si", $phoneNumber, $userId);
    $stmt->execute();
    $stmt->store_result();
    if ($stmt->num_rows > 0) {
        $stmt->close();
        throw new Exception("Phone number already taken by another user.");
    }
    $stmt->close();

    $stmt = $conn->prepare("UPDATE User SET phone_number = ? WHERE user_id = ?");
    $stmt->bind_param("si", $phoneNumber, $userId);
    if (!$stmt->execute()) {
        throw new Exception("Error updating user phone number: " . $stmt->error);
    }
    $stmt->close();

    // 2. Insert into Location table (using dummy lat/long for now)
    // In a real application, you'd use a geocoding API here.
    // Example coordinates for UTeM, Durian Tunggal, Malacca (approximate)
    $latitude = 2.3040;
    $longitude = 102.3275;

    $stmt = $conn->prepare("INSERT INTO Location (current_latitude, current_longitude) VALUES (?, ?)");
    $stmt->bind_param("dd", $latitude, $longitude);
    if (!$stmt->execute()) {
        throw new Exception("Error inserting location: " . $stmt->error);
    }
    $locationId = $conn->insert_id;
    $stmt->close();

    // 3. Insert into Address table
    $stmt = $conn->prepare("INSERT INTO Address (address_line, city, state, postal_code, location_id) VALUES (?, ?, ?, ?, ?)");
    $stmt->bind_param("ssssi", $streetAddress, $city, $state, $postalCode, $locationId);
    if (!$stmt->execute()) {
        throw new Exception("Error inserting address: " . $stmt->error);
    }
    $addressId = $conn->insert_id;
    $stmt->close();

    // 4. Update Customer table with the new address_id
    $stmt = $conn->prepare("UPDATE Customer SET address_id = ? WHERE user_id = ?");
    $stmt->bind_param("ii", $addressId, $userId);
    if (!$stmt->execute()) {
        throw new Exception("Error updating customer address: " . $stmt->error);
    }
    $stmt->close();

    // Commit transaction
    $conn->commit();

    echo json_encode(['success' => true, 'message' => 'Profile information saved successfully!']);
    http_response_code(200); // OK

} catch (Exception $e) {
    // Rollback transaction on error
    $conn->rollback();
    error_log("User Info Save Error: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'An error occurred while saving your information: ' . $e->getMessage()]);
    http_response_code(500); // Internal Server Error
} finally {
    // Close database connection
    $conn->close();
}
?>
