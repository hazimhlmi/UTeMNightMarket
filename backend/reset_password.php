<?php
// backend/reset_password.php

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

// Check if data is valid JSON and contains required fields
if (json_last_error() !== JSON_ERROR_NONE || !isset($data['token'], $data['newPassword'])) {
    echo json_encode(['success' => false, 'message' => 'Invalid input. Missing token or new password.']);
    http_response_code(400); // Bad Request
    exit();
}

$token = trim($data['token']);
$newPassword = $data['newPassword'];

// Server-side validation for new password
if (empty($newPassword) || strlen($newPassword) < 6) {
    echo json_encode(['success' => false, 'message' => 'New password must be at least 6 characters long.']);
    http_response_code(400);
    exit();
}

try {
    // 1. Verify the token in Password_Reset_Tokens table
    $stmt = $conn->prepare("SELECT user_id, expires_at FROM Password_Reset_Tokens WHERE token = ?");
    $stmt->bind_param("s", $token);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows === 0) {
        echo json_encode(['success' => false, 'message' => 'Invalid or expired password reset token.']);
        http_response_code(400);
        $stmt->close();
        exit();
    }

    $tokenData = $result->fetch_assoc();
    $userId = $tokenData['user_id'];
    $expiresAt = $tokenData['expires_at'];
    $stmt->close();

    // Check if the token has expired
    if (strtotime($expiresAt) < time()) {
        // Token expired, delete it from the database
        $stmt = $conn->prepare("DELETE FROM Password_Reset_Tokens WHERE token = ?");
        $stmt->bind_param("s", $token);
        $stmt->execute();
        $stmt->close();

        echo json_encode(['success' => false, 'message' => 'Password reset token has expired. Please request a new one.']);
        http_response_code(400);
        exit();
    }

    // Start transaction for atomicity
    $conn->begin_transaction();

    // 2. Hash the new password
    $hashedPassword = password_hash($newPassword, PASSWORD_DEFAULT);

    // 3. Update the user's password in the User table
    $stmt = $conn->prepare("UPDATE User SET password_hash = ? WHERE user_id = ?");
    $stmt->bind_param("si", $hashedPassword, $userId);
    if (!$stmt->execute()) {
        throw new Exception("Error updating password: " . $stmt->error);
    }
    $stmt->close();

    // 4. Invalidate (delete) the used token from the database
    $stmt = $conn->prepare("DELETE FROM Password_Reset_Tokens WHERE token = ?");
    $stmt->bind_param("s", $token);
    if (!$stmt->execute()) {
        throw new Exception("Error deleting used token: " . $stmt->error);
    }
    $stmt->close();

    // Commit transaction
    $conn->commit();

    echo json_encode(['success' => true, 'message' => 'Your password has been successfully reset. You can now log in.']);
    http_response_code(200); // OK

} catch (Exception $e) {
    // Rollback transaction on error
    $conn->rollback();
    error_log("Password Reset Error: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'An error occurred during password reset. Please try again.']);
    http_response_code(500); // Internal Server Error
} finally {
    // Close database connection
    $conn->close();
}
?>
