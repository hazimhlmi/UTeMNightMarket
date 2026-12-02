

<?php
// backend/register.php

// Set headers for JSON response and allow cross-origin requests
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *'); // Adjust for production: specify your frontend domain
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

// Check if data is valid JSON and contains required fields
if (json_last_error() !== JSON_ERROR_NONE || !isset($data['name'], $data['email'], $data['password'])) {
    echo json_encode(['success' => false, 'message' => 'Invalid input. Please provide name, email, and password.']);
    http_response_code(400); // Bad Request
    exit();
}

$name = trim($data['name']);
$email = trim($data['email']);
$password = $data['password'];
$role = 'customer'; // Default role for registration

// Server-side validation
if (empty($name) || empty($email) || empty($password)) {
    echo json_encode(['success' => false, 'message' => 'All fields are required.']);
    http_response_code(400);
    exit();
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    echo json_encode(['success' => false, 'message' => 'Invalid email format.']);
    http_response_code(400);
    exit();
}

if (strlen($password) < 6) {
    echo json_encode(['success' => false, 'message' => 'Password must be at least 6 characters long.']);
    http_response_code(400);
    exit();
}

try {
    // Check if email already exists
    $stmt = $conn->prepare("SELECT user_id FROM User WHERE email = ?");
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $stmt->store_result();
    if ($stmt->num_rows > 0) {
        echo json_encode(['success' => false, 'message' => 'Email already registered. Please try logging in or use a different email.']);
        http_response_code(409); // Conflict
        $stmt->close();
        exit();
    }
    $stmt->close();

    // Hash the password
    $password_hash = password_hash($password, PASSWORD_DEFAULT);

    // Start transaction for atomicity
    $conn->begin_transaction();

    // Insert into User table
    // phone_number and profile_picture_url are nullable
    $stmt = $conn->prepare("INSERT INTO User (name, email, password_hash, role) VALUES (?, ?, ?, ?)");
    $stmt->bind_param("ssss", $name, $email, $password_hash, $role);
    if (!$stmt->execute()) {
        throw new Exception("Error inserting user: " . $stmt->error);
    }
    $user_id = $stmt->insert_id; // Get the ID of the newly inserted user
    $stmt->close();

    // Insert into Customer table
    // address_id is nullable, will be updated in user-info step
    $stmt = $conn->prepare("INSERT INTO Customer (user_id) VALUES (?)");
    $stmt->bind_param("i", $user_id);
    if (!$stmt->execute()) {
        throw new Exception("Error inserting customer: " . $stmt->error);
    }
    $stmt->close();

    // Commit transaction
    $conn->commit();

    echo json_encode(['success' => true, 'message' => 'Registration successful! Please complete your profile.', 'user_id' => $user_id]);
    http_response_code(201); // Created

} catch (Exception $e) {
    // Rollback transaction on error
    $conn->rollback();
    error_log("Registration Error: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'An error occurred during registration. Please try again.']);
    http_response_code(500); // Internal Server Error
} finally {
    // Close database connection (from db_connect.php)
    $conn->close();
}
?>
