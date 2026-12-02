<?php
// Customer/customerorderhistory.php

// Start the session to access user ID and other session variables
session_start();

// Include database connection. Adjust path as necessary if db_connect.php is not in backend/
// This code assumes db_connect.php provides a MySQLi connection ($conn).
try {
    require_once '../../backend/db_connect.php'; 
    if (!isset($conn) || $conn->connect_error) {
        throw new Exception("Database connection failed during require_once: " . ($conn->connect_error ?? 'Unknown error'));
    }
} catch (Exception $e) {
    error_log("Critical DB Connection Error: " . $e->getMessage());
    echo "<div style='background-color:#f8d7da;color:#721c24;padding:15px;border-radius:5px;border:1px solid #f5c6cb;'>";
    echo "<strong>Critical Error:</strong> Could not connect to the database. Please check db_connect.php and database server status.";
    echo "<br>Details: " . htmlspecialchars($e->getMessage());
    echo "</div>";
    exit();
}

$orders = []; // Array to store fetched orders
$total_orders_count = 0;
$today_date = date('j/n/y'); // Format: Day/Month/Year (e.g., 23/6/25)
$message = ''; // To store success or error messages
$message_type = ''; // 'success' or 'error'

// IMPORTANT SECURITY CHECK: Verify if the user is logged in and is a customer
if (!isset($_SESSION['user_id']) || !isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'customer') {
    // If not logged in or not a customer, redirect to login page
    header('Location: ../login.html'); // Redirect to login page outside Customer folder
    exit();
}

$user_id = $_SESSION['user_id']; // Get user_id from session

try {
    // --- Fetch Total Orders Count for the current user ---
    // Joined to Customer table to filter by user_id
    $stmt_count = $conn->prepare("SELECT COUNT(o.order_id) AS total_count 
                                  FROM Orders o
                                  JOIN Customer c ON o.customer_id = c.customer_id
                                  WHERE c.user_id = ?");
    if ($stmt_count === false) {
        throw new Exception("Prepare statement for order count failed: " . $conn->error);
    }
    $stmt_count->bind_param("i", $user_id);
    $stmt_count->execute();
    $result_count = $stmt_count->get_result();
    if ($result_count->num_rows > 0) {
        $row_count = $result_count->fetch_assoc();
        $total_orders_count = $row_count['total_count'];
    }
    $stmt_count->close();

    // --- Fetch Order History for the current user ---
    $fetch_orders_sql = "
        SELECT
            o.order_id,
            o.order_date,
            DATE_FORMAT(o.order_date, '%H:%i %p') AS order_time_formatted,
            DATE_FORMAT(o.order_date, '%e/%c/%y') AS order_date_formatted,
            o.total_price,
            o.delivery_charge,
            o.payment_method, -- Use payment_method from Orders table
            o.order_status,
            ru.name AS rider_name,
            addr_cust.address_line,
            addr_cust.city,
            addr_cust.state,
            addr_cust.postal_code,
            GROUP_CONCAT(CONCAT(oi.quantity, 'x ', fi.food_name, ' (RM', FORMAT(fi.price, 2), ')') SEPARATOR '; ') AS order_items_summary
        FROM
            Orders o
        JOIN
            Customer cust ON o.customer_id = cust.customer_id
        LEFT JOIN
            Address addr_cust ON cust.address_id = addr_cust.address_id
        LEFT JOIN
            Riders r ON o.rider_id = r.rider_id
        LEFT JOIN
            User ru ON r.user_id = ru.user_id
        LEFT JOIN
            Order_Items oi ON o.order_id = oi.order_id
        LEFT JOIN
            Food_Items fi ON oi.food_id = fi.food_id
        WHERE
            cust.user_id = ?
        GROUP BY
            o.order_id, o.order_date, o.total_price, o.delivery_charge, o.payment_method, o.order_status, rider_name, addr_cust.address_line, addr_cust.city, addr_cust.state, addr_cust.postal_code
        ORDER BY
            o.order_date DESC;
    ";

    $stmt_orders = $conn->prepare($fetch_orders_sql);
    if ($stmt_orders === false) {
        error_log("Prepare statement for fetching orders failed: " . $conn->error);
        throw new Exception("Failed to prepare fetch statement for orders: " . $conn->error);
    }
    $stmt_orders->bind_param("i", $user_id);
    $stmt_orders->execute();
    $result_orders = $stmt_orders->get_result();

    while ($row = $result_orders->fetch_assoc()) {
        $orders[] = $row;
    }
    $stmt_orders->close();

} catch (Exception $e) {
    error_log("Error in customerorderhistory.php: " . $e->getMessage());
    $message = "An error occurred while loading your order history: " . htmlspecialchars($e->getMessage()) . ". Please try again.";
    $message_type = 'error';
} finally {
    if (isset($conn) && $conn) {
        $conn->close();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Customer Order History</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        /* Global box-sizing and font-family for consistent layout */
        html {
            box-sizing: border-box;
        }
        *, *::before, *::after {
            box-sizing: inherit;
        }
        body {
            font-family: 'Inter', sans-serif;
            margin: 0;
            background-color: #f0f2f5;
            display: flex; /* Enables flexbox for the body to arrange sidebar and main content */
            min-height: 100vh;
            width: 100%;
            overflow-x: hidden;
        }

        /* --- Main Content Area (Common to pages using this navigation) --- */
        .main-content {
            flex-grow: 1;
            padding: 20px;
            box-sizing: border-box;
            overflow-y: auto;
            display: flex;
            justify-content: center;
            align-items: flex-start; /* Align content to the top */
        }

        /* Container for page specific content to keep it centered and clean */
        .container {
            width: 100%;
            max-width: 900px; /* Limit width for readability */
            margin: 0; /* Auto margins to center the block if it doesn't take full width */
            padding: 20px;
            background-color: #ffffff;
            border-radius: 8px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.05);
            box-sizing: border-box;
        }

        /* --- Customer Order History Page Specific Styles --- */
        .page-title {
            font-size: 2em;
            color: #333;
            margin-bottom: 25px;
            font-weight: bold;
        }

        /* Message Box Styles for success/error messages */
        .message-box {
            padding: 10px 15px;
            margin-bottom: 15px;
            border-radius: 4px;
            font-size: 0.95em;
            border: 1px solid transparent;
            width: 100%;
            box-sizing: border-box;
        }
        .message-box.success {
            background-color: #d4edda;
            color: #155724;
            border-color: #c3e6cb;
        }
        .message-box.error {
            background-color: #f8d7da;
            color: #721c24;
            border-color: #f5c6fb;
        }

        /* Summary Cards at the top */
        .summary-cards {
            display: flex;
            gap: 20px;
            margin-bottom: 25px;
            flex-wrap: wrap;
        }

        .summary-card {
            flex: 1;
            min-width: 250px;
            background-color: #3f51b5; /* Dark blue for Total Order */
            color: #fff;
            padding: 25px 20px;
            border-radius: 8px;
            text-align: center;
            box-shadow: 0 4px 8px rgba(0, 0, 0, 0.1);
        }

        .summary-card.today-date {
            background-color: #f44336; /* Red for Today's Date */
        }

        .summary-card h2 {
            margin: 0 0 10px 0;
            font-size: 1em;
            font-weight: normal;
            opacity: 0.8;
        }

        .summary-card .value {
            font-size: 2.5em;
            font-weight: bold;
        }

        /* Order History Button (repurposed as a section title/divider) */
        .order-history-section-title { /* Renamed for clarity */
            background-color: #f44336; /* Red background */
            color: #fff;
            padding: 15px 25px;
            border: none;
            border-radius: 8px;
            font-size: 1.1em;
            width: 100%; /* Make it span full width */
            margin-bottom: 25px;
            display: block;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
            text-align: center; /* Center text */
        }


        /* Common card styling for individual orders */
        .order-item-card {
            background-color: #fff;
            border-radius: 8px;
            box-shadow: 0 2px 5px rgba(0, 0, 0, 0.1);
            margin-bottom: 15px;
            overflow: hidden;
            border: 1px solid #ddd;
        }

        .order-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 15px 20px;
            background-color: #fff;
            cursor: pointer;
            border-bottom: 1px solid #f0f0f0;
        }

        .order-header-left {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .order-id {
            font-weight: bold;
            color: #333;
            font-size: 1.1em;
        }

        .order-status {
            background-color: #e8f5e9; /* Light green for complete */
            color: #4caf50; /* Green text */
            padding: 5px 10px;
            border-radius: 4px;
            font-size: 0.85em;
            font-weight: 600;
        }
        /* Additional status styles */
        .order-status.pending {
            background-color: #fff3e0; /* Light orange */
            color: #ff9800; /* Orange text */
        }
        .order-status.cancelled {
            background-color: #ffebee; /* Light red */
            color: #f44336; /* Red text */
        }
        .order-status.delivering {
            background-color: #e3f2fd; /* Light blue */
            color: #2196f3; /* Blue text */
        }
        /* Add other statuses if needed, e.g., 'accepted', 'assigned', 'picked_up' */
        .order-status.accepted, .order-status.assigned, .order-status.picked {
            background-color: #e0f2f7; /* Light cyan */
            color: #00bcd4; /* Cyan text */
        }
        .order-status.delivered { /* Renaming 'complete' to 'delivered' for consistency with schema */
            background-color: #e8f5e9;
            color: #4caf50;
        }


        .order-header-right {
            display: flex;
            align-items: center;
            gap: 15px;
            color: #666;
            font-size: 0.9em;
        }

        .order-time, .order-date {
            white-space: nowrap;
        }

        .expand-icon {
            font-size: 1.2em;
            color: #999;
            transition: transform 0.3s ease;
        }

        .order-details {
            padding: 0 20px;
            max-height: 0;
            overflow: hidden;
            transition: max-height 0.3s ease-out, padding 0.3s ease-out;
            background-color: #f9f9f9;
            border-top: 1px solid #eee;
        }

        .order-item-card.expanded .order-details {
            max-height: 500px; /* Adjust this value if your content is taller */
            padding: 15px 20px;
        }

        .order-item-card.expanded .expand-icon {
            transform: rotate(180deg);
        }

        .detail-row {
            display: flex;
            margin-bottom: 8px;
            font-size: 0.9em;
        }

        .detail-label {
            width: 120px;
            font-weight: bold;
            color: #555;
            flex-shrink: 0;
        }

        .detail-value {
            color: #333;
            flex-grow: 1;
        }

        .order-items-list {
            list-style: none;
            padding: 0;
            margin: 0;
            border-top: 1px dashed #ddd;
            padding-top: 10px;
            margin-top: 10px;
        }

        .order-items-list li {
            display: flex;
            justify-content: space-between;
            margin-bottom: 5px;
            color: #333;
            font-size: 0.9em;
        }

        .order-item-qty-name {
            flex-grow: 1;
        }
        .order-item-price {
            font-weight: bold;
            margin-left: 10px;
            white-space: nowrap;
        }

        .total-row {
            font-weight: bold;
            border-top: 1px solid #ddd;
            padding-top: 10px;
            margin-top: 10px;
        }

        /* No orders message */
        .no-orders-message {
            text-align: center;
            color: #666;
            padding: 30px;
            background-color: #fdfdfd;
            border-radius: 8px;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.05);
        }

        /* Responsive adjustments for order history page elements */
        @media (max-width: 768px) {
            .summary-cards {
                flex-direction: column;
            }

            .summary-card {
                min-width: unset;
            }

            .main-content {
                padding: 15px;
            }
            .container {
                padding: 15px;
            }
        }

        @media (max-width: 480px) {
            .page-title {
                font-size: 1.5em;
            }

            .summary-card .value {
                font-size: 2em;
            }

            .order-header {
                flex-direction: column;
                align-items: flex-start;
                gap: 8px;
            }

            .order-header-right {
                flex-direction: column;
                align-items: flex-start;
                gap: 5px;
            }

            .detail-label {
                width: 100px;
            }
        }
    </style>
</head>
<body>
    <?php
    // Include the shared customer navigation bar
    // This will provide the sidebar and general body/html styles
    include 'customernavbar.php';
    ?>

    <div class="main-content">
        <div class="container">
            <div class="page-title">Order History</div>

            <?php if ($message): ?>
                <div class="message-box <?php echo $message_type; ?>">
                    <?php echo htmlspecialchars($message); ?>
                </div>
            <?php endif; ?>

            <div class="summary-cards">
                <div class="summary-card">
                    <h2>Total Order :</h2>
                    <div class="value"><?php echo htmlspecialchars($total_orders_count); ?></div>
                </div>
                <div class="summary-card today-date">
                    <h2>Today's Date :</h2>
                    <div class="value"><?php echo htmlspecialchars($today_date); ?></div>
                </div>
            </div>

            <div class="order-history-section-title">Order History :</div>

            <?php if (empty($orders)): ?>
                <div class="no-orders-message">
                    <p>No orders found in your history.</p>
                </div>
            <?php else: ?>
                <?php foreach ($orders as $order): ?>
                    <div class="order-item-card" id="order-<?php echo htmlspecialchars($order['order_id']); ?>">
                        <div class="order-header" onclick="toggleDetails('order-<?php echo htmlspecialchars($order['order_id']); ?>')">
                            <div class="order-header-left">
                                <span class="order-id">#<?php echo htmlspecialchars($order['order_id']); ?></span>
                                <span class="order-status <?php echo strtolower(htmlspecialchars($order['order_status'])); ?>">
                                    <?php echo htmlspecialchars($order['order_status']); ?>
                                </span>
                            </div>
                            <div class="order-header-right">
                                <span class="order-time"><?php echo htmlspecialchars($order['order_time_formatted']); ?></span>
                                <span class="order-date"><?php echo htmlspecialchars($order['order_date_formatted']); ?></span>
                                <i class="fas fa-chevron-down expand-icon"></i>
                            </div>
                        </div>
                        <div class="order-details">
                            <div class="detail-row">
                                <span class="detail-label">Rider :</span>
                                <span class="detail-value"><?php echo htmlspecialchars($order['rider_name'] ?? 'N/A'); ?></span>
                            </div>
                            <div class="detail-row">
                                <span class="detail-label">Address :</span>
                                <span class="detail-value">
                                    <?php echo htmlspecialchars(implode(', ', array_filter([
                                        $order['address_line'],
                                        $order['city'],
                                        $order['state'],
                                        $order['postal_code']
                                    ]))); ?>
                                </span>
                            </div>
                            <div class="detail-row">
                                <span class="detail-label">Order Item :</span>
                                <ul class="order-items-list">
                                    <?php
                                    // Split the order_items_summary into individual items
                                    $items = explode('; ', $order['order_items_summary']);
                                    foreach ($items as $item) {
                                        echo '<li><span class="order-item-qty-name">' . htmlspecialchars($item) . '</span></li>';
                                    }
                                    ?>
                                </ul>
                            </div>
                            <div class="detail-row">
                                <span class="detail-label">Delivery Charge</span>
                                <span class="detail-value">
                                    <?php
                                    if (isset($order['delivery_charge']) && is_numeric($order['delivery_charge'])) {
                                        if ($order['delivery_charge'] == 0) {
                                            echo 'Free';
                                        } else {
                                            echo 'RM' . htmlspecialchars(number_format($order['delivery_charge'], 2));
                                        }
                                    } else {
                                        echo 'N/A';
                                    }
                                    ?>
                                </span>
                            </div>
                            <div class="detail-row total-row">
                                <span class="detail-label">Total :</span>
                                <span class="detail-value">RM<?php echo htmlspecialchars(number_format($order['total_price'], 2)); ?></span>
                            </div>
                            <div class="detail-row">
                                <span class="detail-label">Pay Method :</span>
                                <span class="detail-value"><?php echo htmlspecialchars($order['payment_method'] ?? 'N/A'); ?></span>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>

        </div>
    </div>

    <script>
        // Simple JavaScript for expand/collapse functionality for order details cards
        function toggleDetails(cardId) {
            const card = document.getElementById(cardId);
            if (card) {
                card.classList.toggle('expanded');
            }
        }

        // Make sure the first card is expanded on load, matching the screenshot
        document.addEventListener('DOMContentLoaded', (event) => {
            const firstCard = document.querySelector('.order-item-card');
            if (firstCard && !firstCard.classList.contains('expanded')) {
                firstCard.classList.add('expanded');
            }
        });
    </script>
</body>
</html>
