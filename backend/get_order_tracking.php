<?php
header('Content-Type: application/json');
include 'db_connect.php'; // Make sure you connect to your database

$order_id = $_GET['order_id'] ?? '';

if (!$order_id) {
    echo json_encode(['success' => false, 'message' => 'Order ID required']);
    exit;
}

// Get order info
$sql = "SELECT * FROM orders WHERE order_id = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $order_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows == 0) {
    echo json_encode(['success' => false, 'message' => 'Order not found']);
    exit;
}

$order = $result->fetch_assoc();

// Get item info (joining with food_items to get names and images)
$sqlItems = "SELECT oi.*, f.food_name, f.image_url 
             FROM order_items oi 
             JOIN food_items f ON oi.food_id = f.food_id 
             WHERE oi.order_id = ?";
$stmt = $conn->prepare($sqlItems);
$stmt->bind_param("i", $order_id);
$stmt->execute();
$items_result = $stmt->get_result();

$items = [];
while ($row = $items_result->fetch_assoc()) {
    if (!empty($row['image_url']) && strpos($row['image_url'], 'http') !== 0) {
        $row['image_url'] = '/' . ltrim($row['image_url'], '/');
    }
    $items[] = $row;
}

echo json_encode([
    'success' => true,
    'order' => $order,
    'items' => $items
]);
