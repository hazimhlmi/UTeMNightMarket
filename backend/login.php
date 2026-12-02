<?php
// Start session (must be first)
session_start();

// Debugging mode (disable this on production)
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// Set headers for CORS and JSON
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

// Handle CORS preflight
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

// Include database connection
require_once 'db_connect.php';

// Get JSON input
$input = file_get_contents('php://input');
$data = json_decode($input, true);

// Validate input
if (json_last_error() !== JSON_ERROR_NONE || !isset($data['email'], $data['password'])) {
    echo json_encode(['success' => false, 'message' => 'Invalid input.']);
    http_response_code(400);
    exit();
}

$email = trim($data['email']);
$password = $data['password'];

// Server-side validation
if (empty($email) || empty($password)) {
    echo json_encode(['success' => false, 'message' => 'Email and password are required.']);
    http_response_code(400);
    exit();
}

try {
    // Prepare query
    $stmt = $conn->prepare("SELECT user_id, name, email, password_hash, role FROM User WHERE email = ?");
    if (!$stmt) {
        throw new Exception("Prepare failed: " . $conn->error);
    }

    $stmt->bind_param("s", $email);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows === 1) {
        $user = $result->fetch_assoc();

        if (password_verify($password, $user['password_hash'])) {
            // Login success, store common user session data
            $_SESSION['user_id'] = $user['user_id'];
            $_SESSION['user_name'] = $user['name'];
            $_SESSION['user_email'] = $user['email'];
            $_SESSION['user_role'] = $user['role'];

            $responseData = [
                'success' => true,
                'message' => 'Login successful!',
                'user_id' => $user['user_id'],
                'name' => $user['name'],
                'email' => $user['email'],
                'role' => $user['role']
            ];

            // If customer, fetch customer_id AND STORE IT IN SESSION
            if ($user['role'] === 'customer') {
                $customer_stmt = $conn->prepare("SELECT customer_id FROM customer WHERE user_id = ?");
                if ($customer_stmt) {
                    $customer_stmt->bind_param("i", $user['user_id']);
                    $customer_stmt->execute();
                    $customer_result = $customer_stmt->get_result();

                    if ($customer_result->num_rows === 1) {
                        $customer_data = $customer_result->fetch_assoc();
                        $responseData['customer_id'] = $customer_data['customer_id'];
                        // <--- THE CRUCIAL LINE TO ADD --->
                        $_SESSION['customer_id'] = $customer_data['customer_id']; // Store customer_id in session
                        // <-------------------------------->

                    } else {
                        error_log("Customer ID not found for user_id " . $user['user_id']);
                        // You might want to unset customer_id from response if it wasn't found
                        // unset($responseData['customer_id']);
                    }
                    $customer_stmt->close();
                } else {
                    error_log("Customer query prepare failed: " . $conn->error);
                }
            }

            echo json_encode($responseData);
            http_response_code(200);
        } else {
            echo json_encode(['success' => false, 'message' => 'Incorrect email or password.']);
            http_response_code(401);
        }
    } else {
        echo json_encode(['success' => false, 'message' => 'Incorrect email or password.']);
        http_response_code(401);
    }

    $stmt->close();
} catch (Exception $e) {
    error_log("Login Error: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'An error occurred during login.']);
    http_response_code(500);
} finally {
    if (isset($conn) && $conn) {
        $conn->close();
    }
}
?>