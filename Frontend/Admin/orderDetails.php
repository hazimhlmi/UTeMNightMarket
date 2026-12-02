
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Order Details</title>
    <link rel="stylesheet" href="style.css">
    
</head>
<body>

<?php
include 'dbConnect.php';
include 'SideBar.php';

if (!isset($_GET['order_id'])) {
    die("Order ID not provided.");
}

$order_id = intval($_GET['order_id']);

// 1. Get full order info
$query = "
SELECT 
    o.order_id, o.order_date, o.total_price, o.order_status, o.estimated_arrival_time, o.delivery_note,
    c.customer_id, u_c.name AS customer_name, u_c.email AS customer_email, u_c.phone_number AS customer_phone,
    a.address_line, a.city, a.state, a.postal_code,
    m.store_name, u_m.name AS vendor_name, u_m.email AS vendor_email, u_m.phone_number AS vendor_phone,
    r.rider_id, u_r.name AS rider_name, u_r.phone_number AS rider_phone, r.vehicle_type,
    t.payment_method, t.status AS payment_status, t.amount, t.transaction_id
FROM Orders o
JOIN Customer c ON o.customer_id = c.customer_id
JOIN User u_c ON c.user_id = u_c.user_id
LEFT JOIN Address a ON c.address_id = a.address_id
JOIN Merchants m ON m.merchant_id = (
    SELECT fi.merchant_id
    FROM Order_Items oi
    JOIN Food_Items fi ON fi.food_id = oi.food_id
    WHERE oi.order_id = o.order_id LIMIT 1
)
JOIN User u_m ON m.user_id = u_m.user_id
LEFT JOIN Riders r ON o.rider_id = r.rider_id
LEFT JOIN User u_r ON r.user_id = u_r.user_id
LEFT JOIN Transactions t ON o.transaction_id = t.transaction_id
WHERE o.order_id = ?
";

$stmt = $conn->prepare($query);
$stmt->bind_param("i", $order_id);
$stmt->execute();
$result = $stmt->get_result();
$order = $result->fetch_assoc();

if (!$order) {
    die("Order not found.");
}
?>

<div class="content-wrapper">
    <h1>Order Details: OD<?= $order['order_id'] ?></h1>
    <div class="order-details">

        

        <!-- Order Summary -->
        <div class="section">
            <h2>Order Summary</h2>
            <table>
                <tr><th>Order Date</th><td><?= $order['order_date'] ?></td></tr>
                <tr><th>Status</th><td><?= $order['order_status'] ?></td></tr>
                <tr><th>Estimated Arrival</th><td><?= $order['estimated_arrival_time'] ?></td></tr>
                <tr><th>Note</th><td><?= $order['delivery_note'] ?: '-' ?></td></tr>
                <tr><th>Total Price</th><td>RM <?= number_format($order['total_price'], 2) ?></td></tr>
            </table>
        </div>

        <!-- Customer Info -->
    
        <div class="section">
            <h2>Customer Info</h2>
            <table>
                <tr><th>Name</th><td><?= $order['customer_name'] ?></td></tr>
                <tr><th>Email</th><td><?= $order['customer_email'] ?></td></tr>
                <tr><th>Phone</th><td><?= $order['customer_phone'] ?></td></tr>
                <tr><th>Address</th>
                    <td><?= $order['address_line'] ?>, <?= $order['city'] ?>, <?= $order['state'] ?> <?= $order['postal_code'] ?></td>
                </tr>
            </table>
        </div>

        <!-- Vendor Info -->
        <div class="section">
            <h2>Vendor Info</h2>
            <table>
                <tr><th>Stall Name</th><td><?= $order['store_name'] ?></td></tr>
                <tr><th>Vendor Name</th><td><?= $order['vendor_name'] ?></td></tr>
                <tr><th>Email</th><td><?= $order['vendor_email'] ?></td></tr>
                <tr><th>Phone</th><td><?= $order['vendor_phone'] ?></td></tr>
            </table>
        </div>

        <!-- Items Ordered -->
        <div class="section">
            <h2>Items Ordered</h2>
            <table>
                <tr><th>Food Item</th><th>Quantity</th><th>Unit Price (RM)</th><th>Total (RM)</th></tr>
                <?php
                $itemsQuery = "
                SELECT fi.food_name, fi.price, oi.quantity
                FROM Order_Items oi
                JOIN Food_Items fi ON oi.food_id = fi.food_id
                WHERE oi.order_id = ?";
                $stmt = $conn->prepare($itemsQuery);
                $stmt->bind_param("i", $order_id);
                $stmt->execute();
                $itemsResult = $stmt->get_result();
                $total = 0;
                while ($item = $itemsResult->fetch_assoc()) {
                    $subtotal = $item['price'] * $item['quantity'];
                    echo "<tr>
                            <td>{$item['food_name']}</td>
                            <td>{$item['quantity']}</td>
                            <td>" . number_format($item['price'], 2) . "</td>
                            <td>" . number_format($subtotal, 2) . "</td>
                          </tr>";
                    $total += $subtotal;
                }
                ?>
                <tr>
                    <th colspan="3">Total</th>
                    <th>RM <?= number_format($total, 2) ?></th>
                </tr>
            </table>
        </div>

        <!-- Rider Info -->
        <?php if ($order['rider_id']) { ?>
        <div class="section">
            <h2>Rider Info</h2>
            <table>
                <tr><th>Name</th><td><?= $order['rider_name'] ?></td></tr>
                <tr><th>Phone</th><td><?= $order['rider_phone'] ?></td></tr>
                <tr><th>Vehicle</th><td><?= $order['vehicle_type'] ?></td></tr>
            </table>
        </div>
        <?php } ?>

        <!-- Payment Info -->
        <div class="section">
            <h2>Payment Info</h2>
            <table>
                <tr><th>Transaction ID</th><td><?= $order['transaction_id'] ?: '-' ?></td></tr>
                <tr><th>Method</th><td><?= $order['payment_method'] ?: '-' ?></td></tr>
                <tr><th>Status</th><td><?= $order['payment_status'] ?: '-' ?></td></tr>
                <tr><th>Amount Paid</th><td>RM <?= number_format($order['amount'], 2) ?></td></tr>
            </table>
        </div>

    </div>
</div>
            </div>
        </div>

</body>


<style>

section {
    margin-bottom: 20px;
}
.order-details {
    max-width: 1200px;
    margin: auto;
    padding: 20px;
    background-color:rgb(255, 206, 206);
    border-radius: 8px;
}
.order-details h1 {
    text-align: center;
    color: #333;
}
.order-details table {
    width: 100%;
    border-collapse: collapse;
    margin-bottom: 20px;
}
.order-details th, .order-details td {
    padding: 10px;
    border: 1px solid #ddd;
    text-align: left;
}
.order-details th {
    background-color: #f2f2f2;
}
.order-details td {
    background-color: #fff;
}



</style>
</html>
