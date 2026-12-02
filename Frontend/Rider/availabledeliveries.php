<?php
session_start();
include 'db_connect.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Assigned Deliveries</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600&display=swap" rel="stylesheet">
    <style>
        body {
            font-family: 'Inter', sans-serif;
            background: linear-gradient(120deg, #f9fafb 60%, #e0e7ff 100%);
            margin: 0;
            padding: 0;
        }
        .main-content {
            max-width: 900px;
            margin: 40px auto;
            padding: 0 20px;
        }
        .header-title {
            font-size: 2.2rem;
            font-weight: 700;
            margin-bottom: 28px;
            color: #312e81;
            letter-spacing: 1px;
            text-align: center;
        }
        .order-list {
            display: flex;
            flex-wrap: wrap;
            gap: 24px;
            justify-content: center;
        }
        .order-card {
            background: #fff;
            border-radius: 16px;
            box-shadow: 0 4px 16px rgba(49,46,129,0.07);
            padding: 28px 32px;
            min-width: 320px;
            max-width: 400px;
            flex: 1 1 320px;
            display: flex;
            flex-direction: column;
            transition: box-shadow 0.2s;
        }
        .order-card:hover {
            box-shadow: 0 8px 24px rgba(79,70,229,0.13);
        }
        .order-id {
            font-size: 1.1rem;
            font-weight: 600;
            color: #6366f1;
            margin-bottom: 8px;
        }
        .order-detail-row {
            margin-bottom: 8px;
            font-size: 1rem;
            color: #374151;
        }
        .order-label {
            font-weight: 600;
            color: #4f46e5;
            margin-right: 4px;
        }
        .order-status {
            display: inline-block;
            padding: 3px 14px;
            border-radius: 12px;
            font-size: 0.95em;
            font-weight: 600;
            background: #fef3c7;
            color: #b45309;
            margin-bottom: 10px;
            letter-spacing: 0.5px;
        }
        .no-orders-message {
            text-align: center;
            padding: 40px 0;
            font-size: 1.2rem;
            background: #fef2f2;
            border: 1px solid #fecaca;
            border-radius: 14px;
            margin-top: 40px;
            color: #b91c1c;
            font-weight: 600;
        }
        .delivery-history-section {
            margin: 20px;
        }
        .delivery-history-list {
            display: flex;
            flex-direction: column;
            gap: 24px;
            margin: 10px;
        }
        .delivery-history-item-link {
            text-decoration: none;
            transition: box-shadow 0.2s, transform 0.15s;
            border-radius: 16px;
            display: block;
        }
        .delivery-history-item-link:hover .delivery-history-item {
            box-shadow: 0 8px 32px rgba(79,70,229,0.13), 0 2px 8px rgba(49,46,129,0.10);
            transform: translateY(-2px) scale(1.015);
            background: linear-gradient(90deg, #f3f4f6 60%, #e0e7ff 100%);
        }
        .delivery-history-item {
            background: #fff;
            border-radius: 16px;
            box-shadow: 0 2px 12px rgba(49,46,129,0.07);
            padding: 24px 28px;
            display: flex;
            flex-direction: column;
            gap: 10px;
            transition: box-shadow 0.2s, background 0.2s, transform 0.15s;
            border-left: 6px solid #6366f1;
            position: relative;
        }
        .delivery-history-id {
            font-size: 1.15rem;
            font-weight: 700;
            color: #6366f1;
            margin-bottom: 4px;
            letter-spacing: 1px;
        }
        .delivery-history-details {
            font-size: 1rem;
            color: #374151;
            margin-bottom: 6px;
            line-height: 1.6;
        }
        .delivery-history-status {
            display: inline-block;
            padding: 6px 18px;
            border-radius: 14px;
            font-size: 1em;
            font-weight: 700;
            background: #fef3c7;
            color: #b45309;
            letter-spacing: 0.5px;
            margin-top: 6px;
            box-shadow: 0 1px 4px rgba(251,191,36,0.07);
        }
        @media (max-width: 600px) {
            .delivery-history-item {
                padding: 16px 10px;
            }
            .delivery-history-id {
                font-size: 1rem;
            }
            .delivery-history-details {
                font-size: 0.95rem;
            }
            .delivery-history-status {
                font-size: 0.95em;
                padding: 5px 12px;
            }
        }
    </style>
</head>
<body>
<?php include 'navbar.php'; ?>
<div class="main-content">
    <h2 class="header-title">My Assigned Deliveries (Preparing)</h2>
    <?php
    $current_rider_user_id = null;
    $current_rider_id = null;

    if (isset($_SESSION['user_id'])) {
        $current_rider_user_id = intval($_SESSION['user_id']);
        try {
            $stmt_get_rider_info = $pdo->prepare("SELECT rider_id FROM riders WHERE user_id = :user_id");
            $stmt_get_rider_info->execute(['user_id' => $current_rider_user_id]);
            $rider_data = $stmt_get_rider_info->fetch();
            if ($rider_data) {
                $current_rider_id = $rider_data['rider_id'];
            } else {
                echo "<div class='no-orders-message'>Rider not found.</div>";
                exit();
            }
        } catch (PDOException $e) {
            echo "<div class='no-orders-message'>Database error.</div>";
            exit();
        }
    } else {
        header("Location: ../login.html");
        exit();
    }

    // Fetch orders with status 'Preparing' assigned to this rider
    $orders = [];
    try {
        $stmt = $pdo->prepare("
            SELECT
                O.order_id,
                O.order_date,
                O.total_price,
                O.delivery_charge,
                O.delivery_address,
                O.order_notes,
                M.store_name AS merchant_name,
                U.name AS customer_name,
                U.phone_number AS customer_phone,
                O.order_status
            FROM Orders O
            JOIN merchants M ON O.merchant_id = M.merchant_id
            JOIN customer C ON O.customer_id = C.customer_id
            JOIN user U ON C.user_id = U.user_id
            WHERE O.order_status = 'Preparing' AND O.rider_id = :rider_id
            ORDER BY O.order_date ASC
        ");
        $stmt->execute(['rider_id' => $current_rider_id]);
        $orders = $stmt->fetchAll();
    } catch (PDOException $e) {
        echo "<div class='no-orders-message'>Failed to load deliveries. Please try again later.</div>";
        $orders = [];
    }

    if (!empty($orders)) {
        echo '<section class="delivery-history-section">';
        echo '<div class="delivery-history-list">';
        foreach ($orders as $order) {
            $order_id = htmlspecialchars($order['order_id']);
            $merchant = htmlspecialchars($order['merchant_name']);
            $customer = htmlspecialchars($order['customer_name']);
            $customer_phone = htmlspecialchars($order['customer_phone']);
            $address = htmlspecialchars($order['delivery_address']);
            $order_date = htmlspecialchars(date('d M Y, H:i', strtotime($order['order_date'])));
            $total = htmlspecialchars(number_format($order['total_price'], 2));
            $delivery_charge = htmlspecialchars(number_format($order['delivery_charge'], 2));
            $order_notes = htmlspecialchars($order['order_notes']);
            $status = htmlspecialchars($order['order_status']);

            // Status badge styling (always 'Preparing' here)
            $statusClass = 'status-preparing';

            // Compose details string (address, customer, phone, etc.)
            $details_display = $address . ' | ' . $customer . ' (' . $customer_phone . ')<br>'
                . 'Order Date: ' . $order_date . '<br>'
                . 'Order Notes: ' . ($order_notes ? $order_notes : '-') . '<br>'
                . 'Total: RM ' . $total . ' | Delivery: RM ' . $delivery_charge;

            // Make the whole card clickable and link to delivery_detail.php
            echo '<a href="delivery_detail.php?order_id=' . $order_id . '" class="delivery-history-item-link">';
            echo '  <div class="delivery-history-item">';
            echo '      <div class="delivery-history-id">#' . $order_id . '</div>';
            echo '      <div class="delivery-history-details">' . $details_display . '</div>';
            echo '      <div class="delivery-history-status" style="background-color:#fef3c7;color:#b45309;">Preparing</div>';
            echo '  </div>';
            echo '</a>';
        }
        echo '</div>';
        echo '</section>';
    } else {
        echo "<div class='no-orders-message'>No assigned deliveries with status 'Preparing' at the moment.</div>";
    }
    ?>
</div>
</body>
</html>
