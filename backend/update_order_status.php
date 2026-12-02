<?php
header('Content-Type: application/json');
include 'db_connect.php';

$data = json_decode(file_get_contents("php://input"), true);
$order_id = $data['order_id'] ?? null;

if (!$order_id) {
    echo json_encode(['success' => false, 'message' => 'Order ID missing']);
    exit;
}

$sql = "UPDATE orders SET order_status = 'Delivered' WHERE order_id = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $order_id);

if ($stmt->execute()) {
    echo json_encode(['success' => true, 'message' => 'Order status updated to Delivered']);
} else {
    echo json_encode([
        'success' => false,
        'message' => 'Failed to update status',
        'error' => $stmt->error
    ]);
}

$stmt->close();
$conn->close();
?>
