<?php
require_once '../../backend/db_connect.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $order_id = $_POST['order_id'] ?? null;
    $new_status = $_POST['new_status'] ?? null;

    if ($order_id && $new_status) {
        // Only allow valid statuses
        $allowed_statuses = ['pending', 'preparing', 'ready', 'delivered', 'cancelled', 'out_for_delivery'];
        if (!in_array($new_status, $allowed_statuses)) {
            echo json_encode(['success' => false, 'error' => 'Invalid status']);
            exit;
        }

        $stmt = $conn->prepare("UPDATE orders SET order_status = ? WHERE order_id = ?");
        $stmt->bind_param("si", $new_status, $order_id);
        $success = $stmt->execute();
        $stmt->close();

        if ($new_status === 'delivered') {
            // 1. Get order info
            $stmt = $conn->prepare("SELECT merchant_id, total_price FROM Orders WHERE order_id = ?");
            $stmt->bind_param("i", $order_id);
            $stmt->execute();
            $stmt->bind_result($merchant_id, $total_price);
            $stmt->fetch();
            $stmt->close();

            // 2. Calculate fee (e.g., 10%)
            $platform_fee = round($total_price * 0.10, 2);
            $net_amount = $total_price - $platform_fee;
            $month = date('Y-m-01'); // First day of current month

            // 3. Check if settlement row exists
            $stmt = $conn->prepare("SELECT settlement_id FROM settlements WHERE merchant_id = ? AND monthly_settlement = ?");
            $stmt->bind_param("is", $merchant_id, $month);
            $stmt->execute();
            $stmt->bind_result($settlement_id);
            $exists = $stmt->fetch();
            $stmt->close();

            if ($exists) {
                // 4a. Update existing settlement
                $stmt = $conn->prepare("UPDATE settlements SET gross_amount = gross_amount + ?, platform_fee = platform_fee + ?, net_amount = net_amount + ? WHERE settlement_id = ?");
                $stmt->bind_param("dddi", $total_price, $platform_fee, $net_amount, $settlement_id);
                $stmt->execute();
                $stmt->close();
            } else {
                // 4b. Insert new settlement
                $stmt = $conn->prepare("INSERT INTO settlements (merchant_id, gross_amount, platform_fee, net_amount, monthly_settlement) VALUES (?, ?, ?, ?, ?)");
                $stmt->bind_param("iddds", $merchant_id, $total_price, $platform_fee, $net_amount, $month);
                $stmt->execute();
                $stmt->close();
            }
        }

        echo json_encode(['success' => $success]);
        exit;
    }
}
echo json_encode(['success' => false, 'error' => 'Invalid request']);