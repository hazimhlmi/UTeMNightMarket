<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Delivery History</title>
    <link rel="stylesheet" href="style.css">
    <style>
        /* Add some hover effect to make it obvious it's clickable */
        .delivery-history-item-link {
            text-decoration: none; /* Remove underline from link */
            color: inherit; /* Inherit text color */
            display: block; /* Make the entire div clickable */
            margin-bottom: 16px; /* Spacing between items */
            border-radius: 8px; /* Match card styling */
            transition: transform 0.2s ease-in-out, box-shadow 0.2s ease-in-out; /* Smooth transition */
            box-shadow: 0 2px 4px rgba(0,0,0,0.05); /* Initial subtle shadow */
        }
        .delivery-history-item-link:hover {
            transform: translateY(-3px); /* Lift effect on hover */
            box-shadow: 0 4px 8px rgba(0,0,0,0.1); /* Stronger shadow on hover */
        }
        /* Ensure the inner item styling remains */
        .delivery-history-item {
            padding: 18px 20px;
            border-bottom: 1px solid #e5e7eb;
            display: flex;
            flex-direction: column;
            gap: 5px;
            background-color: #ffffff;
            border-radius: 8px; /* Apply border-radius here as well */
            overflow: hidden; /* For rounded corners to work with content */
        }
        .delivery-history-item:last-child {
            border-bottom: none;
        }
        /* Status specific styles */
        .delivery-history-status {
            font-weight: 600;
            padding: 4px 8px;
            border-radius: 5px;
            display: inline-block; /* To make padding effective */
        }

        .delivery-history-status.status-completed {
            background-color: #d1fae5; /* green-100 */
            color: #065f46; /* green-700 */
        }

        .delivery-history-status.status-cancelled {
            background-color: #fef2f2; /* red-100 */
            color: #b91c1c; /* red-700 */
        }


        .delivery-history-status.status-ofd {
    background-color: #ede9fe; /* purple-100 */
    color: #7c3aed;           /* purple-600 */
}

        /* Message Box styles from delivery_detail.php */
        .message-box {
            padding: 20px;
            border-radius: 8px;
            margin-bottom: 20px;
            font-size: 1.1em;
            font-weight: 500;
            text-align: center;
        }

        .message-box.success {
            background-color: #d1fae5; /* green-100 */
            color: #065f46; /* green-700 */
            border: 1px solid #10b981; /* green-500 */
        }

        .message-box.error {
            background-color: #fef2f2; /* red-100 */
            color: #b91c1c; /* red-700 */
            border: 1px solid #ef4444; /* red-500 */
        }
        .no-orders-message {
            text-align: center; padding: 30px; font-size: 1.125rem; color: #6b7280; background-color: #f3f4f6; border-radius: 12px; margin-top: 30px;
        }
    </style>
</head>
<body>
<?php
session_start(); // Start session to use for one-time messages
include 'db_connect.php'; // Include your database connection file
include 'navbar.php';     // Include the navigation bar

// --- Dynamic Rider ID Fetching ---
$current_rider_user_id = null;
$current_rider_id = null;

if (isset($_SESSION['user_id'])) {
    $current_rider_user_id = intval($_SESSION['user_id']);

    try {
        // Fetch the rider_id from the Riders table using the user_id
        $stmt_get_rider_id = $pdo->prepare("SELECT rider_id FROM Riders WHERE user_id = :user_id");
        $stmt_get_rider_id->execute(['user_id' => $current_rider_user_id]);
        $rider_data = $stmt_get_rider_id->fetch();
        
        if ($rider_data) {
            $current_rider_id = $rider_data['rider_id'];
        } else {
            // If user_id is in session but no corresponding rider_id, something is wrong.
            // Redirect to login page or an error page.
            error_log("No rider_id found for user_id: " . $current_rider_user_id . " in deliveryhistory.php");
            header('Location: ../login.html'); // Redirect to login page (adjust path if needed)
            exit();
        }
    } catch (PDOException $e) {
        error_log("Error fetching rider_id in deliveryhistory.php: " . $e->getMessage());
        header('Location: ../login.html'); 
        exit();
    }
} else {
    // If user is not logged in, redirect to login page
    header('Location: ../login.html'); // Adjust path as necessary for your login page
    exit();
}


// Handle POST request to mark order as delivered (from sendorderscustomer.php)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'mark_delivered') {
    $order_id_to_deliver = isset($_POST['order_id']) ? intval($_POST['order_id']) : 0;
    
    // Only proceed if a valid rider ID is found and order ID is valid
    if ($current_rider_id !== null && $order_id_to_deliver > 0) {
        try {
            $stmt_deliver = $pdo->prepare("UPDATE Orders SET order_status = 'Delivered', estimated_arrival_time = NOW() WHERE order_id = :order_id AND rider_id = :rider_id AND order_status = 'out_for_delivery'");
            $stmt_deliver->execute(['order_id' => $order_id_to_deliver, 'rider_id' => $current_rider_id]);

            if ($stmt_deliver->rowCount() > 0) {
                $_SESSION['delivery_status_message'] = ['type' => 'success', 'text' => "Order #{$order_id_to_deliver} successfully marked as 'Delivered'!"];
            } else {
                $_SESSION['delivery_status_message'] = ['type' => 'error', 'text' => "Failed to mark order #{$order_id_to_deliver} as 'Delivered'. Status might have changed or it's not assigned to you."];
            }
        } catch (PDOException $e) {
            error_log("Error marking order as delivered: " . $e->getMessage());
            $_SESSION['delivery_status_message'] = ['type' => 'error', 'text' => "Database error while marking order as delivered: " . $e->getMessage()];
        }
    } else {
        $_SESSION['delivery_status_message'] = ['type' => 'error', 'text' => "Invalid request to mark order as delivered."];
    }
    // Redirect to prevent form re-submission on refresh
    header('Location: deliveryhistory.php');
    exit();
}

$deliveries = [];
// Only attempt to fetch deliveries if a valid rider_id was found
if ($current_rider_id !== null) {
    try {
        // Fetch completed (Delivered), cancelled, or out_for_delivery orders for the current rider
        $stmt = $pdo->prepare("
            SELECT
                O.order_id,
                DA.address_line AS dropoff_address,
                DA.city,
                DA.postal_code,
                O.order_status,
                O.order_date
            FROM Orders O
            JOIN Customer C ON O.customer_id = C.customer_id
            JOIN Address DA ON C.address_id = DA.address_id
            WHERE O.rider_id = :rider_id
              AND LOWER(O.order_status) IN ('delivered', 'cancelled', 'out_for_delivery')
            ORDER BY O.order_date DESC
        ");
        $stmt->execute(['rider_id' => $current_rider_id]);
        $deliveries = $stmt->fetchAll();

    } catch (PDOException $e) {
        error_log("Error fetching delivery history: " . $e->getMessage());
        echo '<div class="no-orders-message" style="background-color: #fef2f2; color: #ef4444; border: 1px solid #ef4444;">Error loading delivery history. Please try again later.</div>';
        $deliveries = []; // Ensure it's empty if an error occurs
    }
} else {
    // If rider_id is null (meaning redirect happened or error occurred during ID fetch), no deliveries to show.
    echo '<div class="no-orders-message">Cannot load deliveries. Rider profile not found or session issue.</div>';
}
?>

    <div class="main-content">
        <header class="header">
            <div class="header-left">
                <h2 class="header-title">Delivery History</h2>
            </div>
        </header>

        <?php
        // Display session message if available
        if (isset($_SESSION['delivery_status_message'])) {
            $message_data = $_SESSION['delivery_status_message'];
            echo '<div class="message-box ' . htmlspecialchars($message_data['type']) . '">' . htmlspecialchars($message_data['text']) . '</div>';
            unset($_SESSION['delivery_status_message']); // Clear message after display
        }
        ?>

        <section class="delivery-history-section">
            <div class="delivery-history-list">
                <?php
                if (empty($deliveries)) {
                    echo '<div class="no-orders-message">';
                    echo '    No delivery history found for now.';
                    echo '</div>';
                } else {
                    foreach ($deliveries as $delivery) {
                        $statusClass = '';
                        $statusText = htmlspecialchars($delivery['order_status']);
                        if (strtolower($delivery['order_status']) === 'delivered') {
                            $statusClass = 'status-completed';
                        } elseif (strtolower($delivery['order_status']) === 'cancelled') {
                            $statusClass = 'status-cancelled';
                        } elseif (strtolower($delivery['order_status']) === 'out_for_delivery') {
                            $statusClass = 'status-ofd';
                            $statusText = 'Out for Delivery';
                        }
                        $delivery_id_display = '#' . htmlspecialchars($delivery['order_id']);
                        $details_display = htmlspecialchars($delivery['dropoff_address'] . ' - ' . $delivery['postal_code'] . ', ' . $delivery['city'] . ', Malacca');

                        // Link to detail page
                        echo '<a href="delivery_detail.php?order_id=' . htmlspecialchars($delivery['order_id']) . '" class="delivery-history-item-link">';
                        echo '<div class="delivery-history-item">';
                        echo '    <div class="delivery-history-id">' . $delivery_id_display . '</div>';
                        echo '    <div class="delivery-history-details">' . $details_display . '</div>';
                        echo '    <div class="delivery-history-status ' . $statusClass . '">';
                        echo '        ' . $statusText;
                        echo '    </div>';
                        echo '</div>';
                        echo '</a>';
                    }
                }
                ?>
            </div>
        </section>
    </div>
</body>
</html>
