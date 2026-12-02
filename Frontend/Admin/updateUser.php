<?php
include 'dbConnect.php';

$type = $_POST['type'];
$id = $_POST['id'];
$name = $_POST['name'];
$email = $_POST['email'];
$phone = $_POST['phone'];

// Fetch user_id from specific table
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

$stmt = $conn->prepare("SELECT user_id FROM $table WHERE $idField = ?");
$stmt->bind_param("i", $id);
$stmt->execute();
$res = $stmt->get_result();
$row = $res->fetch_assoc();

$user_id = $row['user_id'] ?? null;
if (!$user_id) {
    die("User not found.");
}

$stmt = $conn->prepare("UPDATE User SET name=?, email=?, phone_number=? WHERE user_id=?");
$stmt->bind_param("sssi", $name, $email, $phone, $user_id);
$stmt->execute();

header("Location: userManagement.php");
