<?php
session_start(); // Start a session to manage user login state

// Ensure db_connect.php is included only once and critically for database operations.
// It's assumed db_connect.php establishes a $conn (MySQLi) connection.
require_once '../../backend/db_connect.php';

// Include your existing sidebar. Its content is not modified here.
// Assuming SideBar.php is in the same directory as this script.
include 'SideBar.php';

// Initialize variables to prevent undefined variable errors
$merchant_id = null; // Will store the merchant_id associated with the logged-in user
$merchant_name = "Merchant"; // Default name, updated if found
$orders = []; // Array to hold fetched orders
$form_message = ""; // To display success or error messages (from redirects)
$message_type = ""; // 'success' or 'error' (from redirects)

try {
    // Explicitly check if the connection object ($conn) was created successfully by db_connect.php.
    if (!isset($conn) || $conn->connect_error) {
        throw new Exception("Database connection object (\$conn) not set or connection failed: " . ($conn->connect_error ?? 'Unknown connection error from db_connect.php'));
    }
} catch (Exception $e) {
    // Log the critical error for server-side debugging
    error_log("Critical DB Connection Error in orders.php: " . $e->getMessage());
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

// --- Get merchant info (merchant_id and name) for the logged-in user ---
if ($stmt = $conn->prepare("SELECT m.merchant_id, u.name FROM Merchants m JOIN User u ON m.user_id = u.user_id WHERE m.user_id = ?")) {
    $stmt->bind_param("i", $user_id); // Use $user_id from session
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result->num_rows > 0) {
        $row = $result->fetch_assoc();
        $merchant_id = $row['merchant_id'];
        $merchant_name = $row['name'];
    }
    $stmt->close();
} else {
    error_log("Database query preparation failed for fetching merchant ID/Name in orders.php: " . $conn->error);
    // This error is critical for page functionality, so we'll stop execution.
    echo "<p style='color: red; text-align: center;'>Error: Failed to retrieve merchant details. Please contact support.</p>";
    $conn->close();
    exit();
}

if (!$merchant_id) {
    echo "<p style='color: red; text-align: center;'>Error: Merchant not found or user is not linked to a merchant profile. Please ensure your user account is correctly set up as a merchant.</p>";
    $conn->close();
    exit(); // Stop execution if merchant_id cannot be determined
}

// --- Fetch all relevant orders for this Merchant ---
// This query fetches orders that contain food items belonging to the logged-in merchant.
// It groups items within the same order so they can be displayed together.
$sql_orders = "
    SELECT
        o.order_id,
        o.order_date,
        o.total_price AS order_total_price,
        o.order_status,
        cu.name AS customer_name,
        cu.phone_number AS customer_phone,
        o.payment_method,
        GROUP_CONCAT(CONCAT(fi.food_name, ' (x', oi.quantity, ')') SEPARATOR ', ') AS items_details_concat,
        SUM(oi.quantity) AS total_items_quantity_in_order_for_merchant
    FROM Orders o
    JOIN Order_Items oi ON o.order_id = oi.order_id
    JOIN Food_Items fi ON oi.food_id = fi.food_id
    JOIN Customer c ON o.customer_id = c.customer_id
    JOIN User cu ON c.user_id = cu.user_id
    WHERE o.merchant_id = ?
    GROUP BY o.order_id, o.order_date, o.total_price, o.order_status, cu.name, cu.phone_number, o.payment_method
    ORDER BY o.order_date DESC
";

if ($stmt = $conn->prepare($sql_orders)) {
    $stmt->bind_param("i", $merchant_id);
    $stmt->execute();
    $result = $stmt->get_result();

    while ($row = $result->fetch_assoc()) {
        $orders[] = [
            'id' => $row['order_id'],
            'customer_name' => htmlspecialchars($row['customer_name']), // Added customer name
            'customer_phone' => htmlspecialchars($row['customer_phone']), // Added customer phone
            'items_details' => htmlspecialchars($row['items_details_concat']),
            'total_quantity' => (int)$row['total_items_quantity_in_order_for_merchant'],
            'price' => (float)$row['order_total_price'],
            'status' => strtolower($row['order_status']), // Ensure status is lowercase for JS mapping
            'order_date' => htmlspecialchars(date("j F Y, h:i A", strtotime($row['order_date']))),
            'payment_method' => htmlspecialchars($row['payment_method'] ?? 'N/A')
            // 'name' field from original JS was ambiguous; assuming 'customer_name' is preferred.
            // If the merchant name was intended, it's available via $merchant_name
        ];
    }
    $stmt->close();
} else {
    error_log("Database query preparation failed for fetching orders in orders.php: " . $conn->error);
    echo "<p style='color: red; text-align: center;'>Error: Failed to load order data. Please try again later.</p>";
}

// Get today's date for display
$today_date = date("j/n/y");

$conn->close(); // Close the database connection

// Retrieve message from GET parameters if redirected (e.g., from an update action)
if (isset($_GET['status']) && isset($_GET['message'])) {
    $form_message = htmlspecialchars(urldecode($_GET['message']));
    $message_type = htmlspecialchars($_GET['status']);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Merchant Orders</title>
    <link rel="stylesheet" href="style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        /* Basic Table Styling */
        .order-table-wrapper {
            overflow-x: auto; /* Enables horizontal scrolling on small screens */
            width: 100%;
            border-radius: 8px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.05);
            background-color: #ffffff;
            margin-top: 20px;
        }

        .order-table-wrapper table {
            width: 100%;
            border-collapse: collapse;
            min-width: 700px; /* Ensure table is not too narrow on mobile */
        }

        .order-table-wrapper table.order-table {
            font-size: 0.92em;
        }

        .order-table-wrapper th,
        .order-table-wrapper td {
            padding: 12px 15px;
            text-align: left;
            border-bottom: 1px solid #e0e0e0;
        }

        .order-table-wrapper th {
            background-color: #f5f5f5;
            color: #333;
            font-weight: 600;
            text-transform: uppercase;
            font-size: 0.9em;
        }

        .order-table-wrapper tbody tr:nth-child(even) {
            background-color: #f9f9f9;
        }

        .order-table-wrapper tbody tr:hover {
            background-color: #f0f0f0;
        }

        /* Status Badges */
        .status-badge {
            display: inline-block;
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 0.85em;
            font-weight: bold;
            color: #fff;
            text-align: center;
            min-width: 80px; /* Ensure badges have a consistent width */
        }

        .status-badge.status-new { background-color: #007bff; } /* Blue */
        .status-badge.status-preparing { background-color: #ffc107; color: #333;} /* Yellow */
        .status-badge.status-ready { background-color: #28a745; } /* Green */
        .status-badge.status-delivered { background-color:rgb(26, 167, 42); } /* Grey */
        .status-badge.status-cancelled { background-color: #dc3545; } /* Red */
        .status-badge.status-pending { background-color: #17a2b8; } /* Teal */
        .status-badge.status-completed { background-color: #6610f2; } /* Purple */
        .status-badge.status-out_for_delivery {
    background-color: #6610f2; /* Purple */
    color: #fff;
}

        /* Filter Buttons */
        .status-filter-buttons {
            display: flex;
            flex-wrap: wrap; /* Allow buttons to wrap */
            gap: 10px;
            margin-top: 20px;
            justify-content: center; /* Center buttons */
        }

        .filter-button {
            background-color: #e9ecef;
            color: #495057;
            border: 1px solid #ced4da;
            padding: 8px 15px;
            border-radius: 5px;
            cursor: pointer;
            font-size: 0.95em;
            transition: all 0.3s ease;
        }

        .filter-button:hover {
            background-color: #dee2e6;
        }

        .filter-button.active {
            background-color: #007bff;
            color: #fff;
            border-color: #007bff;
            box-shadow: 0 2px 5px rgba(0, 123, 255, 0.2);
        }

        /* Order Categories */
        .order-category {
            margin-bottom: 30px;
        }

        .order-category h3 {
            font-size: 1.3em;
            margin-bottom: 15px;
            color: #343a40;
            border-bottom: 2px solid #007bff;
            padding-bottom: 5px;
            display: inline-block; /* Makes border-bottom fit content */
        }

        /* Button Styles */
        .accept-btn {
            background-color: #28a745;
            width: 80px;
            color: #fff;
            border: none;
            padding: 7px 16px;
            border-radius: 30px;
            cursor: pointer;
            font-size: 0.95em;
         
            margin: 10px 5px 10px 0; /* Add margin for spacing */
            transition: background 0.2s;
        }
        .accept-btn:hover {
            background-color: #218838;
        }

        .reject-btn {
            background-color: #dc3545;
             width: 80px;
            color: #fff;
            border: none;
            padding: 7px 16px;
            border-radius: 30px;
            cursor: pointer;
            font-size: 0.95em;
             margin: 10px 5px 10px 0; /* Add margin for spacing */
            transition: background 0.2s;
        }
        .reject-btn:hover {
            background-color: #c82333;
        }
        .status-badge.status-processing { 
    background-color: #ffc107;  /* Bootstrap yellow */
    color: #333;
}
        /* New button style for "Done Preparing" */
        .done-preparing-btn {
            background-color: #28a745;   /* Green, matches Ready for Delivery badge */
            width: 120px;
            color: #fff;
            border: none;
            padding: 7px 16px;
            border-radius: 30px;
            cursor: pointer;
            font-size: 0.75em;
            margin: 10px 5px 10px 0;
            transition: background 0.2s;
        }
        .done-preparing-btn:hover {
            background-color: #218838; /* Darker green on hover */
        }

        /* Responsive adjustments */
        @media (max-width: 768px) {
            .filter-button {
                flex-basis: calc(50% - 5px); /* Two buttons per row */
                text-align: center;
            }
        }

        @media (max-width: 480px) {
            .filter-button {
                flex-basis: 100%; /* One button per row on very small screens */
            }
            .order-table-wrapper table {
                min-width: 100%; /* Allow table to shrink more */
            }
            .order-table-wrapper th,
            .order-table-wrapper td {
                padding: 8px 10px;
                font-size: 0.85em;
            }
        }
    </style>
</head>
<body>
<?php // The SideBar.php content would be rendered here, typically outside or before the main content-wrapper ?>
<div class="content-wrapper">
    <div class="main-content-card">
        <div class="header-section">
            <div class="header-top-row">
                <h1>Order Status for <?= htmlspecialchars($merchant_name) ?></h1>
            </div>
            <p class="section-subtitle">UTeM Night Market</p>

            <div class="order-management">
                <h3>Order Management</h3>
                <div class="status-filter-buttons">
                    <button class="filter-button active" data-status="all">All Orders</button>
                    <button class="filter-button" data-status="preparing">Preparing</button>
                    <button class="filter-button" data-status="ready">Ready to Deliver</button>
                    <button class="filter-button" data-status="delivered">Delivered</button>
                    <button class="filter-button" data-status="cancelled">Cancelled</button>
                </div>
            </div>  

            <?php if (!empty($form_message)): ?>
                <div class="message <?php echo $message_type; ?>">
                    <?php echo $form_message; ?>
                </div>
            <?php endif; ?>

            <div class="order-categories">
                <?php
                // Define the statuses that will have their own categories/tables
                $statuses = ['all', 'preparing', 'ready', 'delivered', 'cancelled'];
                foreach ($statuses as $status_key):
                    $id_suffix = ($status_key === 'all') ? '' : '-' . $status_key;
                    $category_id = "orders-category" . $id_suffix;
                    // Change the display name for 'ready'
                    if ($status_key === 'ready') {
                        $title_display = 'Ready to Deliver Orders';
                    } else {
                        $title_display = ucfirst($status_key === 'all' ? 'All Orders' : $status_key . ' Orders');
                    }
                    $display_style = ($status_key === 'all') ? 'block' : 'none';
                ?>
                    <div class="order-category" id="<?= $category_id ?>" style="display: <?= $display_style ?>;">
                        <h3><?= $title_display ?></h3>
                        <div class="order-table-wrapper">
                            <table class="order-table">
                                <thead>
                                    <tr>
                                        <th>Order ID</th>
                                        <th>Customer Name</th>
                                        <th>Contact No</th>
                                        <th>Items</th>
                                        <th>Quantity</th>
                                        <th>Total Price</th>
                                        <th>Payment Method</th>
                                        <th>Status</th>
                                        <th>Order Date</th>
                                        <th>Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <!-- Order rows will be populated by JavaScript -->
                                </tbody>
                            </table>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</div>

<script>
    document.addEventListener('DOMContentLoaded', function () {
        // Data populated from PHP
        let allOrdersData = <?php echo json_encode($orders); ?>;

        const filterButtons = document.querySelectorAll('.filter-button');
        const orderCategories = document.querySelectorAll('.order-category');

        function populateOrderTables() {
            document.querySelectorAll('.order-category tbody').forEach(tbody => tbody.innerHTML = '');

            const ordersByStatus = {
                'preparing': [],
                'ready': [],
                'delivered': [],
                'cancelled': []
            };

            allOrdersData.forEach(order => {
                let statusKey = order.status.toLowerCase();
                // Treat 'out_for_delivery' as 'ready' for table grouping
                if (statusKey === 'out_for_delivery') {
                    ordersByStatus['ready'].push(order);
                } else if (ordersByStatus[statusKey]) {
                    ordersByStatus[statusKey].push(order);
                }
            });

            // Populate the "All Orders" table with all orders
            window.currentTableStatus = 'all';
            const allOrdersTbody = document.querySelector('#orders-category tbody');
            if (allOrdersTbody) {
                allOrdersData.forEach(order => {
                    allOrdersTbody.insertAdjacentHTML('beforeend', createOrderRow(order));
                });
                if (allOrdersData.length === 0) {
                    allOrdersTbody.insertAdjacentHTML('beforeend', `<tr><td colspan="10" style="text-align: center; padding: 20px;">No orders found.</td></tr>`);
                }
            }

            // Populate other status-specific tables
            for (const status in ordersByStatus) {
                window.currentTableStatus = status;
                const tbody = document.querySelector(`#orders-category-${status} tbody`);
                if (tbody) {
                    if (ordersByStatus[status].length > 0) {
                        ordersByStatus[status].forEach(order => {
                            tbody.insertAdjacentHTML('beforeend', createOrderRow(order));
                        });
                    } else {
                        tbody.insertAdjacentHTML('beforeend', `<tr><td colspan="9" style="text-align: center; padding: 20px;">No ${status} orders found.</td></tr>`);
                    }
                }
            }
            window.currentTableStatus = null;
        }

        function createOrderRow(order) {
            let actionButtons = '';
            // Show Accept/Reject for pending, Done Preparing for preparing only in preparing table
            if (order.status === 'pending') {
                actionButtons = `
                    <button class="accept-btn" data-id="${order.id}">Accept</button>
                    <button class="reject-btn" data-id="${order.id}">Reject</button>
                `;
            }
            // Only show "Done Preparing" button in the preparing table
            if (order.status === 'preparing' && window.currentTableStatus === 'preparing') {
                actionButtons = `
                    <button class="done-preparing-btn" data-id="${order.id}">Done Preparing</button>
                `;
            }
            // Map status to badge class and display
            let badgeStatus = order.status.replace(/\s+/g, '_').toLowerCase();
            let statusDisplay = order.status
    .split('_').map(w => w.charAt(0).toUpperCase() + w.slice(1)).join(' ');
            return `
                <tr>
                    <td>${order.id}</td>
                    <td>${order.customer_name}</td>
                    <td>${order.customer_phone}</td>
                    <td>${order.items_details}</td>
                    <td>${order.total_quantity}</td>
                    <td>RM${order.price.toFixed(2)}</td>
                    <td>${order.payment_method}</td>
                    <td><span class="status-badge status-${badgeStatus}">${statusDisplay}</span></td>
                    <td>${order.order_date}</td>
                    <td>${actionButtons}</td>
                </tr>
            `;
        }

        function attachActionHandlers() {
            document.querySelectorAll('.accept-btn').forEach(btn => {
                btn.addEventListener('click', function() {
                    const orderId = this.dataset.id;
                    updateOrderStatus(orderId, 'preparing');
                });
            });
            document.querySelectorAll('.reject-btn').forEach(btn => {
                btn.addEventListener('click', function() {
                    const orderId = this.dataset.id;
                    updateOrderStatus(orderId, 'cancelled');
                });
            });
            document.querySelectorAll('.done-preparing-btn').forEach(btn => {
                btn.addEventListener('click', function() {
                    const orderId = this.dataset.id;
                    updateOrderStatus(orderId, 'out_for_delivery');
                });
            });
        }

        function updateOrderStatus(orderId, newStatus) {
            fetch('update-order-status.php', {
                method: 'POST',
                headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                body: `order_id=${encodeURIComponent(orderId)}&new_status=${encodeURIComponent(newStatus)}`
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    location.reload(); // Reload to refresh orders
                } else {
                    alert('Failed to update order status.');
                }
            })
            .catch(() => alert('Error updating order status.'));
        }

        filterButtons.forEach(button => {
            button.addEventListener('click', function () {
                filterButtons.forEach(btn => btn.classList.remove('active'));
                this.classList.add('active');

                const selectedStatus = this.dataset.status;

                orderCategories.forEach(category => {
                    const categoryId = category.id.replace('orders-category-', ''); // 'recent' or 'new', 'preparing', etc.
                    // Handle 'recent' which has id 'orders-category' without '-recent'
                    const actualCategoryId = (category.id === 'orders-category') ? 'all' : categoryId;
                    
                    if (selectedStatus === actualCategoryId) {
                        category.style.display = 'block';
                    } else {
                        category.style.display = 'none';
                    }
                });
            });
        });

        // Initial population of tables when the page loads
        populateOrderTables();
        attachActionHandlers();
    });
</script>
</body>
</html>
