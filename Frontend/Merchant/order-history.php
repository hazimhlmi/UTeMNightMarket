<?php
session_start(); // Start a session to manage user login state
// Ensure db_connect.php is included only once and critically for database operations.
// It's assumed db_connect.php establishes a $conn (MySQLi) connection.
require_once '../../backend/db_connect.php';
// Include your existing sidebar. Its content is not modified here.
include 'SideBar.php';

// Initialize variables
$merchant_id = null; // Will store the merchant_id associated with the logged-in user
$merchant_name = "Merchant"; // Default name, updated if found
$merchant_orders = []; // Array to hold fetched orders
$total_orders = 0; // Counter for total orders
$best_seller = null; // Variable to hold best seller information

try {
    // Explicitly check if the connection object ($conn) was created successfully by db_connect.php.
    if (!isset($conn) || $conn->connect_error) {
        throw new Exception("Database connection object (\$conn) not set or connection failed: " . ($conn->connect_error ?? 'Unknown connection error from db_connect.php'));
    }
} catch (Exception $e) {
    // Log the critical error for server-side debugging
    error_log("Critical DB Connection Error in order-history.php: " . $e->getMessage());
    // Display a user-friendly error message on the page
    echo "<div style='background-color:#f8d7da;color:#721c24;padding:15px;border-radius:5px;border:1px solid #f5c6cb;'>";
    echo "<strong>Critical Error:</strong> Could not connect to the database. Please check your system configuration.";
    echo "<br>Details: " . htmlspecialchars($e->getMessage()); // Show details for debugging if needed
    echo "</div>";
    // Stop script execution as database connection is essential
    exit();
}

// IMPORTANT SECURITY CHECK: Verify if the user is logged in and is a merchant
if (!isset($_SESSION['user_id']) || !isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'merchant') {
    // If not logged in or not a merchant, redirect to login page
    header('Location: ../login.html'); // Adjust path as necessary for your login page
    exit();
}

$user_id = $_SESSION['user_id']; // Get user_id from session for database operations

// --- 1. Get the merchant_id and name for the logged-in user ---
if ($stmt = $conn->prepare("SELECT m.merchant_id, u.name FROM Merchants m JOIN User u ON m.user_id = u.user_id WHERE m.user_id = ?")) {
    $stmt->bind_param("i", $user_id); // FIX: Use $user_id from session consistently
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result->num_rows > 0) {
        $row = $result->fetch_assoc();
        $merchant_id = $row['merchant_id'];
        $merchant_name = $row['name'];
    }
    $stmt->close();
} else {
    // Log the error if the prepare statement for merchant ID fails
    error_log("Database query preparation failed for fetching merchant ID: {$conn->error}");
}


if ($merchant_id === null) {
    echo "<p style='color: red; text-align: center;'>Error: Merchant profile not found or user is not assigned as a merchant.</p>";
    $conn->close();
    exit(); // Stop execution if merchant_id cannot be determined
}

// --- 2. Fetch Order History for this Merchant ---
// This query fetches orders that contain food items belonging to the logged-in merchant.
// It groups items within the same order so they can be displayed together.
$sql_orders = "
    SELECT
        o.order_id,
        o.order_date,
        o.total_price AS order_total_price,
        o.order_status,
        u.name AS customer_name,
        u.phone_number AS customer_phone,
        o.payment_method,
        o.order_notes AS delivery_note,
        GROUP_CONCAT(CONCAT(fi.food_name, ' (x', oi.quantity, ') - RM ', FORMAT(oi.subtotal, 2)) SEPARATOR '|') AS order_items_details
    FROM orders o
    JOIN customer c ON o.customer_id = c.customer_id
    JOIN user u ON c.user_id = u.user_id
    JOIN order_items oi ON o.order_id = oi.order_id
    JOIN food_items fi ON oi.food_id = fi.food_id
    WHERE o.merchant_id = ?
    GROUP BY o.order_id, o.order_date, o.total_price, o.order_status, u.name, u.phone_number, o.payment_method, o.order_notes
    ORDER BY o.order_date DESC
";

if ($stmt = $conn->prepare($sql_orders)) {
    $stmt->bind_param("i", $merchant_id);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows > 0) {
        while ($row = $result->fetch_assoc()) {
            $merchant_orders[] = $row;
        }
        $total_orders = count($merchant_orders); // Count the number of fetched orders
    }
    $stmt->close();
} else {
    echo "<p style='color: red; text-align: center;'>Database query preparation failed for fetching orders: {$conn->error}</p>";
    error_log("DB Prepare Error (Fetch Orders): {$conn->error}");
}

// --- 3. Get Best Seller Food Item for this Merchant ---
$sql_best_seller = "
    SELECT fi.food_id, fi.food_name, fi.image_url, SUM(oi.quantity) AS total_sold
    FROM food_items fi
    JOIN order_items oi ON fi.food_id = oi.food_id
    JOIN orders o ON oi.order_id = o.order_id
    WHERE fi.merchant_id = ?
    GROUP BY fi.food_id, fi.food_name, fi.image_url
    ORDER BY total_sold DESC
    LIMIT 1
";
if ($stmt = $conn->prepare($sql_best_seller)) {
    $stmt->bind_param("i", $merchant_id);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result->num_rows > 0) {
        $best_seller = $result->fetch_assoc();
    }
    $stmt->close();
}

// Get today's date for display
$today_date = date("j/n/y"); // e.g., 22/6/25

$conn->close(); // Close the database connection
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Merchant Order History</title>
    <link rel="stylesheet" href="style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
</head>
<body>
    <?php // The SideBar.php content would be rendered here, typically outside or before the main content-wrapper ?>
    <div class="content-wrapper">
        <div class="main-content-card">
            <div class="header-section">
                <h1>Order History for <?php echo htmlspecialchars($merchant_name); ?></h1>
                <div><p class="section-subtitle">UTeM Night Market</p></div>
                <div class="summary-cards" style="display: flex; gap: 20px;">
    <div class="summary-card best-seller" style="min-width:180px; color: #eee;">
        <p class="card-title">Best Seller :</p>
        <?php if ($best_seller): ?>
            <div style="display: flex; flex-direction: column; align-items: center;">
                <?php if (!empty($best_seller['image_url'])): ?>
                    <img src="<?php echo htmlspecialchars('../../Assets/' . $best_seller['image_url']); ?>" alt="Best Seller" style="width:70px;height:70px;object-fit:cover;border-radius:8px;margin-bottom:8px;">
                <?php else: ?>
                    <div style="width:70px;height:70px;background:#eee;display:flex;align-items:center;justify-content:center;border-radius:8px;margin-bottom:8px;">
                        <i class="fas fa-utensils" style="font-size:32px;color:#bbb;"></i>
                    </div>
                <?php endif; ?>
                <span style="font-weight:bold;"><?php echo htmlspecialchars($best_seller['food_name']); ?></span>
                <span style="font-size:13px;color:#1bfb65;">Ordered <?php echo (int)$best_seller['total_sold']; ?> times</span>
            </div>
        <?php else: ?>
            <div style="text-align:center;color:#888;">
                <i class="fas fa-utensils" style="font-size:32px;"></i>
                <div>No orders yet</div>
            </div>
        <?php endif; ?>
    </div>
    <div class="summary-card total-order">
        <p class="card-title">Total Orders :</p>
        <p class="card-value" ><?php echo $total_orders; ?></p>
    </div>
    <div class="summary-card today-date">
        <p class="card-title">Today's Date :</p>
        <p class="card-value"><?php echo htmlspecialchars($today_date); ?></p>
    </div>
</div>
           

            <div class="section-card order-history-section">
                <h3 class="section-sub-title">Order History :</h3>

                <?php if (empty($merchant_orders)): ?>
                    <p style="text-align: center; padding: 20px;">No orders found for this merchant.</p>
                <?php else: ?>
                    <?php foreach ($merchant_orders as $order): ?>
                        <div class="order-card">
                            <div class="order-summary" id="order-<?php echo htmlspecialchars($order['order_id']); ?>">
                                <div class="order-id-status">
                                    <span class="order-id">#<?php echo htmlspecialchars($order['order_id']); ?></span>
                                    <?php
$status_class = strtolower(str_replace(' ', '_', $order['order_status']));
$status_display = $order['order_status'];
if ($status_class === 'out_for_delivery') {
    $status_display = 'Out for Delivery';
}
else if (strpos($status_display, '_') !== false) {
    // Prettify any other snake_case status
    $status_display = ucwords(str_replace('_', ' ', $status_display));
}
echo '<span class="status-tag ' . htmlspecialchars($status_class) . '">' . htmlspecialchars($status_display) . '</span>';
?>
                                </div>
                                <div class="order-date">
                                    <p><?php echo htmlspecialchars(date("j F Y, h:i A", strtotime($order['order_date']))); ?></p>
                                </div>
                                <div class="dropdown-arrow">&#9660;</div>
                            </div>
                            <div class="order-details-content">
                                <p>Customer Name : <span class="detail-value"><?php echo htmlspecialchars($order['customer_name']); ?></span></p>
                                <p>Contact No : <span class="detail-value"><?php echo htmlspecialchars($order['customer_phone']); ?></span></p>
                                <p>Items :</p>
                                <ul>
                                    <?php
                                    $items = explode('|', $order['order_items_details']);
                                    foreach ($items as $item) {
                                        echo '<li>' . htmlspecialchars($item) . '</li>';
                                    }
                                    ?>
                                </ul>
                                <!-- The delivery fee is usually added per order, not per merchant's items. 
                                     Assuming a fixed RM2.00 delivery fee per order for now, consistent with previous code.
                                     If 'total_price' from Orders table already includes delivery, this might be redundant.
                                     Your query gets 'o.total_price AS order_total_price', which should be the final total. -->
                                <p>Delivery Fee : <span class="detail-value">RM2.00</span></p>
                                <p class="total-price">Total : <span class="detail-value">RM<?php echo htmlspecialchars(number_format($order['order_total_price'], 2)); ?></span></p>
                                <p>Payment Method : <span class="detail-value"><?php echo htmlspecialchars($order['payment_method'] ?? 'N/A'); ?></span></p>
                                <?php if (!empty($order['delivery_note'])): ?>
                                    <p>Delivery Note : <span class="detail-value"><?php echo htmlspecialchars($order['delivery_note']); ?></span></p>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>

            </div>
        </div>
    </div>
     </div>
            
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const orderSummaries = document.querySelectorAll('.order-summary');

            orderSummaries.forEach(summary => {
                summary.addEventListener('click', function() {
                    const orderCard = this.closest('.order-card');
                    const detailsContent = orderCard.querySelector('.order-details-content');
                    const arrow = this.querySelector('.dropdown-arrow');

                    orderCard.classList.toggle('expanded');
                    detailsContent.classList.toggle('active');

                    if (detailsContent.classList.contains('active')) {
                        detailsContent.style.maxHeight = detailsContent.scrollHeight + 'px';
                        arrow.innerHTML = '&#9650;'; // Up arrow
                    } else {
                        detailsContent.style.maxHeight = '0';
                        arrow.innerHTML = '&#9660;'; // Down arrow
                    }
                });
            });
        });
    </script>
</body>
</html>
