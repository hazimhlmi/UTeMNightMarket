<?php
// backend/forgot_password.php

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
if (json_last_error() !== JSON_ERROR_NONE || !isset($data['email'])) {
    echo json_encode(['success' => false, 'message' => 'Invalid input. Please provide an email.']);
    http_response_code(400); // Bad Request
    exit();
}

$email = trim($data['email']);

// Server-side validation
if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    echo json_encode(['success' => false, 'message' => 'Please enter a valid email address.']);
    http_response_code(400);
    exit();
}

try {
    // Find user by email
    $stmt = $conn->prepare("SELECT user_id, name FROM User WHERE email = ?");
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows === 1) {
        $user = $result->fetch_assoc();
        $userId = $user['user_id'];
        $userName = $user['name'];

        // Generate a unique, secure token
        // Use random_bytes for cryptographically secure random string
        $token = bin2hex(random_bytes(32)); // 64 character hex string

        // Set token expiration time (e.g., 1 hour from now)
        $expiresAt = date('Y-m-d H:i:s', strtotime('+1 hour'));

        // Delete any existing tokens for this user to ensure only one active token
        $stmt = $conn->prepare("DELETE FROM Password_Reset_Tokens WHERE user_id = ?");
        $stmt->bind_param("i", $userId);
        $stmt->execute();
        $stmt->close();

        // Store the new token in the database
        $stmt = $conn->prepare("INSERT INTO Password_Reset_Tokens (user_id, token, expires_at) VALUES (?, ?, ?)");
        $stmt->bind_param("iss", $userId, $token, $expiresAt);
        if (!$stmt->execute()) {
            throw new Exception("Error storing reset token: " . $stmt->error);
        }
        $stmt->close();

        // --- Simulate Sending Email ---
        // In a real application, you would send an actual email here.
        // For demonstration, we'll just log the reset link.
        $appUrl = getenv('UTEM_NIGHT_MARKET_URL') ?: 'http://127.0.0.1:8766';
        $resetLink = rtrim($appUrl, '/') . '/Frontend/reset-password.html?token=' . $token;
        error_log("Password reset link for " . $email . ": " . $resetLink);
        // You would typically use a mail library (e.g., PHPMailer) or a service API here.
        // mail($email, "Password Reset Request", "Click this link to reset your password: " . $resetLink);

        echo json_encode(['success' => true, 'message' => 'If your email address is found in our system, a password reset link has been sent to your email.']);
        http_response_code(200); // OK

    } else {
        // For security, always return a generic success message even if email not found
        // This prevents attackers from enumerating valid email addresses.
        echo json_encode(['success' => true, 'message' => 'If your email address is found in our system, a password reset link has been sent to your email.']);
        http_response_code(200); // OK
    }

} catch (Exception $e) {
    error_log("Forgot Password Error: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'An error occurred. Please try again later.']);
    http_response_code(500); // Internal Server Error
} finally {
    // Close database connection
    $conn->close();
}
?>
