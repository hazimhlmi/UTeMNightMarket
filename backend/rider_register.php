<?php
// backend/rider_register.php

// Ensure no output buffering issues by starting clean if possible
// ob_clean(); // This might be too aggressive depending on server setup, usually not needed if files are clean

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
require_once 'db_connect.php'; // Ensure this file has no output (e.g., spaces, newlines) outside  tags

// Check if $conn (from db_connect.php) is successfully established
if (!isset($conn) || $conn->connect_error) {
    error_log("Database connection failed in rider_register.php: " . ($conn->connect_error ?? 'Unknown error'));
    echo json_encode(['success' => false, 'message' => 'Database connection failed. Please try again later.']);
    http_response_code(500);
    exit();
}


// Get raw POST data from the request body
$input = file_get_contents('php://input');
$data = json_decode($input, true); // Decode JSON string into an associative array

// Check if JSON decoding was successful and required fields are present
if (json_last_error() !== JSON_ERROR_NONE || !isset($data['email'], $data['password'])) {
    error_log("Invalid JSON input for rider registration: " . $input);
    echo json_encode(['success' => false, 'message' => 'Invalid input. Please provide email and password.']);
    http_response_code(400); // Bad Request
    exit();
}

$email = trim($data['email']);
$password = $data['password'];
$role = 'rider'; // Explicitly set role for new rider registrations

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
    // Start a database transaction for atomicity (ensures both User and Riders inserts succeed or fail together)
    $conn->begin_transaction();

    // 1. Check if email already exists in the User table
    $stmt = $conn->prepare("SELECT user_id FROM User WHERE email = ?");
    if ($stmt === false) {
        throw new Exception("Prepare statement failed: " . $conn->error);
    }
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
    if ($stmt === false) {
        throw new Exception("Prepare statement failed: " . $conn->error);
    }
    // Using email as placeholder name. You might want to ask for name in the form later.
    $temp_name = $email; // Use email as initial name
    $stmt->bind_param("ssss", $temp_name, $email, $password_hash, $role);
    
    if (!$stmt->execute()) {
        throw new Exception("Error inserting user into User table: " . $stmt->error);
    }
    $user_id = $stmt->insert_id; // Get the auto-generated user_id
    $stmt->close();

    // 4. Insert the new rider into the 'Riders' table, linking it to the new user_id
    // Crucially, at this stage, we DO NOT insert driving_license or vehicle_number_plate.
    // These fields are collected and updated in rider-info.html and rider_info.php.
    $stmt = $conn->prepare("INSERT INTO Riders (user_id, availability_status) VALUES (?, ?)");
    if ($stmt === false) {
        throw new Exception("Prepare statement failed: " . $conn->error);
    }
    // Set a default availability status. User will update it later.
    $default_availability = 'Offline'; // e.g., 'Offline', 'Available'
    $stmt->bind_param("is", $user_id, $default_availability);

    if (!$stmt->execute()) {
        throw new Exception("Error inserting rider into Riders table: " . $stmt->error);
    }
    $stmt->close();

    // If both inserts are successful, commit the transaction
    $conn->commit();

    // Send success response with the new user_id
    echo json_encode([
        'success' => true,
        'message' => 'Rider account registered successfully! Please proceed to fill in your delivery details.',
        'user_id' => $user_id // Frontend needs this to proceed to rider-info page
    ]);
    http_response_code(201); // 201 Created status code

} catch (Exception $e) {
    // If any error occurred, rollback the transaction
    $conn->rollback();
    error_log("Rider Registration Error: " . $e->getMessage()); // Log error for debugging
    echo json_encode(['success' => false, 'message' => 'An error occurred during registration: ' . $e->getMessage()]);
    http_response_code(500); // Internal Server Error
} finally {
    // Close the database connection
    if (isset($conn) && $conn instanceof mysqli) { // Ensure $conn is set and is a mysqli object
        $conn->close();
    }
    // ob_end_flush(); // Flush the output buffer if ob_start() was used
}
?>
