<?php
header('Content-Type: application/json');
require_once 'db_connect.php';

$userId = $_GET['user_id'] ?? null;

if (!$userId) {
    echo json_encode(["success" => false, "error" => "User ID not provided."]);
    exit();
}

$profile = [];

// Fetch user details
$stmt = $conn->prepare("SELECT user_id, name, email, role FROM user WHERE user_id = ?");
$stmt->bind_param("i", $userId);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows > 0) {
    $user = $result->fetch_assoc();
    $profile = [
        "user_id" => $user['user_id'],
        "name" => $user['name'],
        "email" => $user['email'],
        "role" => $user['role']
    ];

    // Optionally fetch more details based on role, e.g., customer_id for customers
    if ($user['role'] === 'customer') {
        $stmt_cust = $conn->prepare("SELECT customer_id FROM customer WHERE user_id = ?");
        $stmt_cust->bind_param("i", $userId);
        $stmt_cust->execute();
        $result_cust = $stmt_cust->get_result();
        if ($result_cust->num_rows > 0) {
            $customer_data = $result_cust->fetch_assoc();
            $profile['customer_id'] = $customer_data['customer_id'];
        }
        $stmt_cust->close();
    }
    // Add similar logic for 'merchant' and 'rider' roles if you need their specific IDs

    echo json_encode(["success" => true, "profile" => $profile]);
} else {
    echo json_encode(["success" => false, "error" => "User not found."]);
}

$stmt->close();
$conn->close();
?>
