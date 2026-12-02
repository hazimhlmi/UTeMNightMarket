<!DOCTYPE html>
<html lang="en">
<head>
     <title>Admin Page</title>
    <link rel="stylesheet" href="style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/jquery.dataTables.min.css">
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
</head>

<body>
<?php
include 'SideBar.php'; 
include 'dbConnect.php'; 

$totalOrders = 0;
$statusCounts = [
    'pending' => 0,
    'preparing' => 0,
    'out_for_delivery' => 0,
    'delivered' => 0,
    'cancelled' => 0
];

$query = "SELECT LOWER(REPLACE(order_status, ' ', '_')) AS status_key, COUNT(*) AS count FROM Orders GROUP BY status_key";
$result = mysqli_query($conn, $query);

while ($row = mysqli_fetch_assoc($result)) {
    $status = $row['status_key'];
    $statusCounts[$status] = $row['count'];
    $totalOrders += $row['count'];
}

// Calculate percentages safely
function getPercentage($count, $total) {
    return $total > 0 ? round(($count / $total) * 100) : 0;
}

// Handle status update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['order_id'], $_POST['new_status'])) {
    $orderId = intval($_POST['order_id']);
    $newStatus = mysqli_real_escape_string($conn, $_POST['new_status']);
    $updateQuery = "UPDATE orders SET order_status = '$newStatus' WHERE order_id = $orderId";
    mysqli_query($conn, $updateQuery);
    echo "<script>window.location.reload();</script>";
}
?>


    <div class="content-wrapper">
    <div class="header-section">
        <h1>Order Overview</h1>
        <div class="sub-header">
            <p>UTeM Night Market</p>
        </div>

         <div class="container">
        <h2>Recent Orders</h2>

        

        <div class="order-container">
            <table id="orderTable">
                <thead>
                    <tr>
                        <th>Order ID</th>
                        <th>Customer</th>
                        <th>Vendor</th>
                        <th>Total(RM)</th>
                        <th>Date</th>
                        <th>Status</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    
                   <?php
                    $query = "SELECT 
                    o.order_id, 
                    o.order_date, 
                    o.total_price, 
                    o.order_status,
                    u.name AS customer_name, 
                    m.store_name AS merchant_name
                    FROM orders o
                    JOIN customer c ON o.customer_id = c.customer_id
                    JOIN user u ON c.user_id = u.user_id
                    JOIN merchants m ON o.merchant_id = m.merchant_id
                    ORDER BY o.order_date DESC";

                        $result = mysqli_query($conn, $query);

                        while ($row = mysqli_fetch_assoc($result)) {
                            echo "<tr>";
                            echo "<td>#" . $row['order_id'] . "</td>";
                            echo "<td>" . htmlspecialchars($row['customer_name']) . "</td>";
                            echo "<td>" . htmlspecialchars($row['merchant_name']) . "</td>";
                            echo "<td>" . number_format($row['total_price'], 2) . "</td>";
                            echo "<td>" . $row['order_date'] . "</td>";

                            // Status display
                            $statusClass = strtolower(str_replace(' ', '_', $row['order_status']));
$statusText = ucwords(str_replace('_', ' ', $row['order_status']));
echo "<td><span class='status {$statusClass}'>" . $statusText . "</span></td>";

                            // Action column: status change form
                            echo "<td>
    <form method='post' style='margin:0;'>
        <input type='hidden' name='order_id' value='" . $row['order_id'] . "'>
        <select name='new_status' class='action-dropdown' onchange='this.form.submit()'>
            <option value='Pending'". ($row['order_status'] == 'Pending' ? ' selected' : '') .">Pending</option>
            <option value='Preparing'". ($row['order_status'] == 'Preparing' ? ' selected' : '') .">Preparing</option>
            <option value='out_for_delivery'". ($row['order_status'] == 'out_for_delivery' ? ' selected' : '') .">Out For Delivery</option>
            <option value='Delivered'". ($row['order_status'] == 'Delivered' ? ' selected' : '') .">Delivered</option>
            <option value='Cancelled'". ($row['order_status'] == 'Cancelled' ? ' selected' : '') .">Cancelled</option>
            <option value='Processing'". ($row['order_status'] == 'Processing' ? ' selected' : '') .">Processing</option>
        </select>
    </form>
</td>";

                            echo "</tr>";
                        }
                        ?>
                </tbody>
            </table>
        </div>
    </div>


    <!-- Order Summary Section -->
    <div class="order-summary-container">
    <h2>Order Summary</h2>

    <!-- Pending Orders -->
    <div class="order-status-card pending">
        <p class="status-title">Pending Orders</p>
        <div class="progress-section">
            <span class="percentage"><?= getPercentage($statusCounts['pending'], $totalOrders) ?>%</span>
            <div class="progress-bar-container">
                <div class="progress-bar-fill blue" style="width: <?= getPercentage($statusCounts['pending'], $totalOrders) ?>%;"></div>
            </div>
            <span class="order-count"><?= $statusCounts['pending'] ?>/<?= $totalOrders ?> Orders</span>
        </div>
    </div>

    <!-- Preparing Orders -->
    <div class="order-status-card preparing">
        <p class="status-title">Preparing Orders</p>
        <div class="progress-section">
            <span class="percentage"><?= getPercentage($statusCounts['preparing'], $totalOrders) ?>%</span>
            <div class="progress-bar-container">
                <div class="progress-bar-fill yellow" style="width: <?= getPercentage($statusCounts['preparing'], $totalOrders) ?>%;"></div>
            </div>
            <span class="order-count"><?= $statusCounts['preparing'] ?>/<?= $totalOrders ?> Orders</span>
        </div>
    </div>

    <!-- Out For Delivery Orders -->
    <div class="order-status-card out-for-delivery">
        <p class="status-title">Out For Delivery Orders</p>
        <div class="progress-section">
            <span class="percentage"><?= getPercentage($statusCounts['out_for_delivery'], $totalOrders) ?>%</span>
            <div class="progress-bar-container">
                <div class="progress-bar-fill purple" style="width: <?= getPercentage($statusCounts['out_for_delivery'], $totalOrders) ?>%;"></div>
            </div>
            <span class="order-count"><?= $statusCounts['out_for_delivery'] ?>/<?= $totalOrders ?> Orders</span>
        </div>
    </div>

    <!-- Delivered Orders -->
    <div class="order-status-card delivered">
        <p class="status-title">Delivered Orders</p>
        <div class="progress-section">
            <span class="percentage"><?= getPercentage($statusCounts['delivered'], $totalOrders) ?>%</span>
            <div class="progress-bar-container">
                <div class="progress-bar-fill green" style="width: <?= getPercentage($statusCounts['delivered'], $totalOrders) ?>%;"></div>
            </div>
            <span class="order-count"><?= $statusCounts['delivered'] ?>/<?= $totalOrders ?> Orders</span>
        </div>
    </div>

    <!-- Cancelled Orders -->
    <div class="order-status-card cancelled">
        <p class="status-title">Cancelled Orders</p>
        <div class="progress-section">
            <span class="percentage"><?= getPercentage($statusCounts['cancelled'], $totalOrders) ?>%</span>
            <div class="progress-bar-container">
                <div class="progress-bar-fill red" style="width: <?= getPercentage($statusCounts['cancelled'], $totalOrders) ?>%;"></div>
            </div>
            <span class="order-count"><?= $statusCounts['cancelled'] ?>/<?= $totalOrders ?> Orders</span>
        </div>
    </div>
</div>
    </div>


    <!-- Java Script -->
            


<script>
    $(document).ready(function() {
        $('#orderTable').DataTable({
            "order": [[ 0, "desc" ]],
            "pageLength": 10,
            "lengthMenu": [10, 25, 50, 100]
        });
    });
    </script>


</body>
 </html>