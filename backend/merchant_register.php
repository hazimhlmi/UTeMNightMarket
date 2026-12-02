<?php
// backend/merchant_register.php

// Set headers for JSON response and allow cross-origin requests
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *'); // Adjust for production: specify your frontend domain (e.g., 'http://your-frontend-domain.com')
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

// Handle OPTIONS preflight request (for CORS)
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

// Include database connection file
require_once 'db_connect.php';

// Get raw POST data from the request body
$input = file_get_contents('php://input');
$data = json_decode($input, true); // Decode JSON string into an associative array

// Check if JSON decoding was successful and required fields are present
if (json_last_error() !== JSON_ERROR_NONE || !isset($data['email'], $data['password'])) {
    echo json_encode(['success' => false, 'message' => 'Invalid input. Please provide email and password.']);
    http_response_code(400); // Bad Request
    exit();
}

$email = trim($data['email']);
$password = $data['password'];
$role = 'merchant'; // Explicitly set role for new merchant registrations

// --- Server-side Validation ---
if (empty($email) || empty($password)) {
    echo json_encode(['success' => false, 'message' => 'Email and password are required.']);
    http_response_code(400);
    exit();
}

// Validate email format
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    echo json_encode(['success' => false, 'message' => 'Invalid email format.']);
    http_response_code(400);
    exit();
}

// Validate password length
if (strlen($password) < 6) {
    echo json_encode(['success' => false, 'message' => 'Password must be at least 6 characters long.']);
    http_response_code(400);
    exit();
}

try {
    // Start a database transaction for atomicity (ensures both User and Merchants inserts succeed or fail together)
    $conn->begin_transaction();

    // 1. Check if email already exists in the User table
    $stmt = $conn->prepare("SELECT user_id FROM User WHERE email = ?");
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $stmt->store_result(); // Store result to check number of rows
    
    if ($stmt->num_rows > 0) {
        // Email already exists, send conflict response
        $stmt->close();
        echo json_encode(['success' => false, 'message' => 'Email already registered. Please try logging in or use a different email.']);
        http_response_code(409); // Conflict status code
        exit();
    }
    $stmt->close(); // Close the statement before preparing a new one

    // 2. Hash the password before storing it
    $password_hash = password_hash($password, PASSWORD_DEFAULT);

    // 3. Insert the new user into the 'User' table
    // Note: 'name' and 'phone_number' are NOT required for initial registration
    // They can be set to a default (like email) or left NULL if the schema allows.
    // For this example, we'll use the email as the name for initial registration, and phone_number as NULL.
    $stmt = $conn->prepare("INSERT INTO User (name, email, password_hash, role, phone_number, profile_picture_url) VALUES (?, ?, ?, ?, NULL, NULL)");
    // Using email as placeholder name. You might want to ask for name in the form later.
    $temp_name = $email; // Use email as initial name
    $stmt->bind_param("ssss", $temp_name, $email, $password_hash, $role);
    
    if (!$stmt->execute()) {
        throw new Exception("Error inserting user into User table: " . $stmt->error);
    }
    $user_id = $stmt->insert_id; // Get the auto-generated user_id
    $stmt->close();

    // 4. Insert the new merchant into the 'Merchants' table, linking it to the new user_id
    // Other merchant details (store_name, address_id, etc.) will be updated in merchant-info.html
    $stmt = $conn->prepare("INSERT INTO Merchants (user_id, store_name) VALUES (?, ?)");
    // Use a placeholder store_name initially. User will update it later.
    $default_store_name = 'New Merchant Stall (ID: ' . $user_id . ')';
    $stmt->bind_param("is", $user_id, $default_store_name);

    if (!$stmt->execute()) {
        throw new Exception("Error inserting merchant into Merchants table: " . $stmt->error);
    }
    $merchant_id = $user_id; // In this design, merchant_id is the same as user_id

    // If both inserts are successful, commit the transaction
    $conn->commit();

    // Send success response with the new user_id (which is also the merchant_id)
    echo json_encode([
        'success' => true,
        'message' => 'Merchant account registered successfully! Please proceed to fill in your stall details.',
        'user_id' => $user_id // Frontend needs this to proceed to merchant-info page
    ]);
    http_response_code(201); // 201 Created status code

} catch (Exception $e) {
    // If any error occurred, rollback the transaction
    $conn->rollback();
    error_log("Merchant Registration Error: " . $e->getMessage()); // Log error for debugging
    echo json_encode(['success' => false, 'message' => 'An error occurred during registration: ' . $e->getMessage()]);
    http_response_code(500); // Internal Server Error
} finally {
    // Close the database connection
    $conn->close();
}
?>
