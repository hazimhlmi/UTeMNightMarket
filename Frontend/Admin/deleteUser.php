<?php
include 'dbConnect.php';

$type = $_GET['type'];
$id = $_GET['id'];

switch ($type) {
    case 'vendor':
        $table = "Merchants";
        $idField = "merchant_id";
        break;
    case 'rider':
        $table = "Riders";
        $idField = "rider_id";
        break;
    case 'customer':
        $table = "Customer";
        $idField = "customer_id";
        break;
    default:
        die("Invalid type.");
}

// Get user_id
$stmt = $conn->prepare("SELECT user_id FROM $table WHERE $idField = ?");
$stmt->bind_param("i", $id);
$stmt->execute();
$res = $stmt->get_result();
$row = $res->fetch_assoc();

$user_id = $row['user_id'] ?? null;
if (!$user_id) {
    die("User not found.");
}

// Delete from specific role table and User
$conn->query("DELETE FROM $table WHERE $idField = $id");
$conn->query("DELETE FROM User WHERE user_id = $user_id");

header("Location: userManagement.php");
