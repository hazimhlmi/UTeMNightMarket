<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>UTeM Night Market Rider Dashboard - Current Delivery</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <link rel="stylesheet" href="style.css">
    <style>
        /* Specific styles for sendorders.php */
        .map-container {
            background-color: #e0e0e0;
            border-radius: 12px;
            overflow: hidden;
            margin-bottom: 24px;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06);
            height: 400px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #6b7280;
            font-weight: 500;
        }

        /* Ensure the iframe fills the container */
        .map-container iframe {
            width: 100%;
            height: 100%;
            border: 0;
        }

        .delivery-actions {
            display: flex;
            gap: 8px;
            justify-content: flex-end; /* Align buttons to the right */
            margin-top: 20px; /* Space above action buttons */
        }

        .delivery-action-button {
            padding: 8px 16px; /* py-2 px-4 */
            border-radius: 8px; /* rounded-lg */
            font-weight: 500; /* font-medium */
            transition: background-color 0.2s ease, color 0.2s ease;
            border: 1px solid #d1d5db; /* border-gray-300 */
            cursor: pointer;
            background-color: white;
            color: #4b5563; /* text-gray-700 */
            display: inline-flex;
            align-items: center;
            gap: 4px;
            text-decoration: none; /* Add this if using anchor tags styled as buttons */
        }

        .delivery-action-button:hover {
            background-color: #f3f4f6; /* hover:bg-gray-100 */
        }

        .delivery-action-button.pick-up {
            background-color: #4f46e5; /* Indigo-600 */
            color: white;
            border-color: #4f46e5;
        }

        .delivery-action-button.pick-up:hover {
            background-color: #4338ca; /* Indigo-700 */
        }

        .delivery-action-button svg {
            width: 14px;
            height: 14px;
            fill: currentColor;
        }

        /* Styles for customer details block */
        .customer-details-card {
            background-color: #ffffff;
            border-radius: 12px;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06);
            padding: 24px;
            margin-top: 24px; /* Space above this new card */
        }

        .customer-details-card h3 {
            font-size: 1.125rem;
            font-weight: 600;
            color: #111827;
            margin-bottom: 12px;
        }

        .customer-details-card p {
            font-size: 0.875rem;
            color: #374151;
            margin-bottom: 4px;
        }
        /* Message Box styles for sendorders.php */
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
session_start(); // Start session to allow for message passing
include 'db_connect.php'; // Include your database connection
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
            error_log("No rider_id found for user_id: " . $current_rider_user_id . " in sendorders.php");
            header('Location: ../login.html'); // Redirect to login page (adjust path if needed)
            exit();
        }
    } catch (PDOException $e) {
        error_log("Error fetching rider_id in sendorders.php: " . $e->getMessage());
        header('Location: ../login.html'); 
        exit();
    }
} else {
    // If user is not logged in, redirect to login page
    header('Location: ../login.html'); // Adjust path as necessary for your login page
    exit();
}


// Define mapping of delivery locations to Google Maps embed URLs
// Keywords used for matching will be the address parts found in your database.
$location_maps = [
    'jebat' => 'https://www.google.com/maps/embed?pb=!1m18!1m12!1m3!1d3986.57983600207!2d102.31199317599084!3d2.3086672976711458!2m3!1f0!2f0!3f0!3m2!1i1024!2i768!4f13.1!3m3!1m2!1s0x31d1e5ee7e59fd19%3A0x85ef103bbcf5a945!2sKolej%20Kediaman%20Satria%20Blok%20Jebat!5e0!3m2!1sen!2smy!4v1750337239829!5m2!1sen!2smy',
    'tuah' => 'https://www.google.com/maps/embed?pb=!1m18!1m12!1m3!1d3986.582697843343!2d102.30612147599086!3d2.3079972976712395!2m3!1f0!2f0!3f0!3m2!1i1024!2i768!4f13.1!3m3!1m2!1s0x31d1e5e01f78e0e3%3A0x673c683c31d1e5e0!2sKolej%20Kediaman%20Satria%20Blok%20Tuah%2C%20Universiti%20Teknikal%20Malaysia%20Melaka!5e0!3m2!1sen!2smy!4v1718870750000!5m2!1sen!2smy',
    'lekir' => 'https://www.google.com/maps/embed?pb=!1m18!1m12!1m3!1d3986.587848393529!2d102.31682497599101!3d2.304415897671372!2m3!1f0!2f0!3f0!3m2!1i1024!2i768!4f13.1!3m3!1m2!1s0x31d1e5e01f78e0e3%3A0xc331a9b23261f9c3!2sKolej%20Kediaman%20Satria%20Blok%20Lekir%2C%20Universiti%20Teknikal%20Malaysia%20Melaka!5e0!3m2!1sen!2smy!4v1718870600000!5m2!1sen!2smy',
    'lekiu' => 'https://www.google.com/maps/embed?pb=!1m18!1m12!1m3!1d3986.587848393529!2d102.31682497599101!3d2.304415897671372!2m3!1f0!2f0!3f0!3m2!1i1024!2i768!4f13.1!3m3!1m2!1s0x31d1e5e01f78e0e3%3A0xc331a9b23261f9c3!2sKolej%20Kediaman%20Satria%20Blok%20Lekiu%2C%20Universiti%20Teknikal%20Malaysia%20Melaka!5e0!3m2!1sen!2smy!4v1718870800000!5m2!1sen!2smy',
    'kasturi' => 'https://www.google.com/maps/embed?pb=!1m18!1m12!1m3!1d3986.57983600207!2d102.31199317599084!3d2.3086672976711458!2m3!1f0!2f0!3f0!3m2!1i1024!2i768!4f13.1!3m3!1m2!1s0x31d1e5ee7e59fd19%3A0x85ef103bbcf5a945!2sKolej%20Kediaman%20Satria%20Blok%20Kasturi%2C%20Universiti%20Teknikal%20Malaysia%20Melaka!5e0!3m2!1sen!2smy!4v1718870850000!5m2!1sen!2smy',
    'lestari' => 'https://www.google.com/maps/embed?pb=!1m18!1m12!1m3!1d3986.582697843343!2d102.30612147599086!3d2.3079972976712395!2m3!1f0!2f0!3f0!3m2!1i1024!2i768!4f13.1!3m3!1m2!1s0x31d1e5e01f78e0e3%3A0x673c683c31d1e5e0!2sKolej%20Kediaman%20Lestari%2C%20Universiti%20Teknikal%20Malaysia%20Melaka!5e0!3m2!1sen!2smy!4v1718870900000!5m2!1sen!2smy',
    'al-jazari' => 'https://www.google.com/maps/embed?pb=!1m18!1m12!1m3!1d3986.5446813402204!2d102.32567517599095!3d2.3211657976585567!2m3!1f0!2f0!3f0!3m2!1i1024!2i768!4f13.1!3m3!1m2!1s0x31d1e40c0e2ea983%3A0x7b6456cc1556d48c!2sKolej%20Al-jazari%20UTeM!5e0!3m2!1sen!2smy!4v1750403227595!5m2!1sen!2smy',
    'laman hikmah' => 'https://www.google.com/maps/embed?pb=!1m18!1m12!1m3!1d3986.5772393390297!2d102.30752177599088!3d2.3099958976710927!2m3!1f0!2f0!3f0!3m2!1i1024!2i768!4f13.1!3m3!1m2!1s0x31d1e5e01f78e0e3%3A0x673c683c31d1e5e0!2sPerpustakaan%20Laman%20Hikmah%2C%20Universiti%20Teknikal%20Malaysia%20Melaka!5e0!3m2!1sen!2smy!4v1718870950000!5m2!1sen!2smy',
    // Default map if no specific location is matched
    'default' => 'https://www.google.com/maps/embed?pb=!1m18!1m12!1m3!1d3986.565868670868!2d102.3039755759909!3d2.313437597670966!2m3!1f0!2f0!3f0!3m3!1m2!1s0x31d1e5e0f7e15d8f%3A0x673c683c31d1e5e0!2sUniversiti%20Teknikal%20Malaysia%20Melaka!5e0!3m2!1sen!2smy!4v1718870700000!5m2!1sen!2smy' // General UTeM map
];
$map_src = $location_maps['default']; // Default map source

// Initialize variables for the page
$order_id = isset($_GET['order_id']) ? intval($_GET['order_id']) : null;
$currentDelivery = [];
$error_message = '';
$success_message = '';

// Only proceed if a valid rider_id was found from the session logic above
if ($current_rider_id !== null) {
    if ($order_id) {
        try {
            // Check current order status and rider assignment BEFORE attempting update
            $stmt_check_status = $pdo->prepare("SELECT order_status, rider_id, M.address_id, PA.address_line AS pickup_address_line
            FROM Orders O
            LEFT JOIN Order_Items OI ON O.order_id = OI.order_id
            LEFT JOIN Food_Items FI ON OI.food_id = FI.food_id
            LEFT JOIN Merchants M ON FI.merchant_id = M.merchant_id
            LEFT JOIN Address PA ON M.address_id = PA.address_id
            WHERE O.order_id = :order_id
            GROUP BY O.order_id, O.order_status, O.rider_id, M.address_id, PA.address_line
            ");
            $stmt_check_status->execute(['order_id' => $order_id]);
            $order_check = $stmt_check_status->fetch();

            if ($order_check) {
                // Determine the map URL based on pickup_address_line for this page
                $pickup_address_lower = strtolower($order_check['pickup_address_line'] ?? '');
                $matched = false;
                foreach ($location_maps as $keyword => $url) {
                    if ($keyword !== 'default' && strpos($pickup_address_lower, $keyword) !== false) {
                        $map_src = $url;
                        $matched = true;
                        break;
                    }
                }
                if (!$matched) {
                    $map_src = $location_maps['default']; // Fallback to default if no specific match
                }

                // Logic to assign rider and set status to 'Accepted'
                if (($order_check['order_status'] === 'Pending' || $order_check['order_status'] === 'Accepted') && $order_check['rider_id'] === null) {
                    // If the order is pending/accepted but not yet assigned, assign it to the current rider
                    $stmt_assign_rider = $pdo->prepare("
                        UPDATE Orders SET rider_id = :rider_id, order_status = 'Accepted' WHERE order_id = :order_id AND rider_id IS NULL AND (order_status = 'Pending' OR order_status = 'Accepted')
                    ");
                    $stmt_assign_rider->execute(['rider_id' => $current_rider_id, 'order_id' => $order_id]);
                    if ($stmt_assign_rider->rowCount() > 0) {
                        $success_message = "Order #{$order_id} successfully accepted!";
                    } else {
                        // This indicates a race condition or status mismatch
                        $error_message = "Order #{$order_id} could not be accepted. It might have already been taken by another rider or its status has changed.";
                        error_log("Failed to accept order {$order_id} by rider {$current_rider_id}. rowCount was 0. Current DB state: status={$order_check['order_status']}, rider_id={$order_check['rider_id']}");
                    }
                } else if ($order_check['rider_id'] == $current_rider_id && ($order_check['order_status'] === 'Accepted' || $order_check['order_status'] === 'Out for Delivery')) {
                    // Already accepted by this rider, or already out for delivery by this rider, just display it
                    $success_message = "Order #{$order_id} is already assigned to you and is " . htmlspecialchars($order_check['order_status']) . ".";
                } else if ($order_check['rider_id'] !== null && $order_check['rider_id'] != $current_rider_id) {
                    // Accepted by another rider
                    $error_message = "Order #{$order_id} has already been accepted by another rider.";
                } else {
                    // Other statuses (Delivered, Cancelled, etc.) or unknown state
                    $error_message = "Order #{$order_id} cannot be accepted. Current status: " . htmlspecialchars($order_check['order_status']) . ".";
                }
            } else {
                $error_message = "Order details not found for ID: {$order_id}.";
            }

            // --- Step 2: Fetch and display the current order details for the assigned rider ---
            // This query runs regardless of whether the order was just accepted or already assigned.
            // It will only fetch if the rider_id matches, ensuring accuracy.
            $stmt = $pdo->prepare("
                SELECT
                    O.order_id,
                    GROUP_CONCAT(FI.food_name SEPARATOR '<br>') AS food_items_summary,
                    M.store_name AS merchant_name,
                    PA.address_line AS pickup_address,
                    C.customer_id,
                    U.name AS customer_name,
                    U.phone_number AS customer_phone,
                    DA.address_line AS dropoff_address,
                    O.total_price AS order_total_price,
                    (O.total_price * 0.15) AS estimated_delivery_fee, -- Dummy calc for display
                    O.delivery_note AS customer_notes,
                    O.order_status
                FROM Orders O
                JOIN Order_Items OI ON O.order_id = OI.order_id
                JOIN Food_Items FI ON OI.food_id = FI.food_id
                JOIN Merchants M ON FI.merchant_id = M.merchant_id
                JOIN Address PA ON M.address_id = PA.address_id -- Pickup address from Merchant's address
                JOIN Customer C ON O.customer_id = C.customer_id
                JOIN User U ON C.user_id = U.user_id
                JOIN Address DA ON C.address_id = DA.address_id -- Dropoff address from Customer's address
                WHERE O.order_id = :order_id AND O.rider_id = :rider_id -- Only show if assigned to this rider
                GROUP BY O.order_id, M.store_name, PA.address_line, C.customer_id, U.name, U.phone_number, DA.address_line, O.total_price, O.delivery_note, O.order_status
            ");
            $stmt->execute(['order_id' => $order_id, 'rider_id' => $current_rider_id]);
            $currentDelivery = $stmt->fetch();

            if (!$currentDelivery && empty($error_message)) {
                // This specific error means the order is genuinely not assigned to this rider
                $error_message = "Order details not found or not assigned to you. This order might have been accepted by another rider or its status has changed.";
            }

        } catch (PDOException $e) {
            error_log("Error in sendorders.php: " . $e->getMessage());
            $error_message = "A database error occurred. Please try again later. (Error: " . $e->getMessage() . ")";
        }
    } else {
        $error_message = "No order ID provided.";
    }
} else {
    // This block is reached if $current_rider_id is null due to session issue/redirect.
    $error_message = "Rider ID not found. Please log in.";
}


// Prepare variables for display, ensuring they are set even if $currentDelivery is null
$title = $currentDelivery['food_items_summary'] ?? 'Order Details Unavailable';
$pickup = ($currentDelivery['merchant_name'] ?? 'N/A') . ' (' . ($currentDelivery['pickup_address'] ?? 'N/A') . ')';
$dropoff = $currentDelivery['dropoff_address'] ?? 'N/A';
$total = number_format($currentDelivery['order_total_price'] ?? 0.00, 2);
$delivery_fee = number_format($currentDelivery['estimated_delivery_fee'] ?? 0.00, 2);
$customer_name = $currentDelivery['customer_name'] ?? 'N/A';
$customer_phone = $currentDelivery['customer_phone'] ?? 'N/A';
$customer_notes = $currentDelivery['customer_notes'] ?? 'No specific notes.';
$order_status = $currentDelivery['order_status'] ?? 'Unknown';

// Determine if the "PICK UP" button should be shown
$show_pickup_button = ($order_status === 'Accepted');




?>

    <main class="main-content">
        <header class="header">
            <div class="header-left">
                <h2 class="header-title">Current Delivery</h2>
            </div>
        </header>

        <section class="map-container">
            <!-- Dynamic iframe src -->
            <iframe src="<?php echo htmlspecialchars($map_src); ?>" 
                width="100%" height="100%" style="border:0; border-radius: 8px;" allowfullscreen="" loading="lazy" referrerpolicy="no-referrer-when-downgrade"></iframe>
        </section>

        <section class="delivery-section">
            <?php if ($success_message): ?>
                <div class="message-box success">
                    <?php echo htmlspecialchars($success_message); ?>
                </div>
            <?php endif; ?>
            <?php if ($error_message): ?>
                <div class="message-box error">
                    <?php echo htmlspecialchars($error_message); ?>
                </div>
            <?php endif; ?>

            <?php if ($currentDelivery): ?>
                <div class="delivery-card">
                    <h3 class="delivery-card-title"><?php echo htmlspecialchars($title); ?></h3>
                    <p>Pickup: <?php echo htmlspecialchars($pickup); ?></p>
                    <p>Drop-off: <?php echo htmlspecialchars($dropoff); ?></p>
                    <p>Total: RM <?php echo htmlspecialchars($total); ?></p>
                    <p>Delivery Fee: RM <?php echo htmlspecialchars($delivery_fee); ?></p>
                    <p>Status: <span style="font-weight: bold; color: #4f46e5;"><?php echo htmlspecialchars($order_status); ?></span></p>

                    <div class="delivery-actions">
                        <?php if ($show_pickup_button): ?>
                            <form action="sendorderscustomer.php" method="GET">
                                <input type="hidden" name="order_id" value="<?php echo htmlspecialchars($order_id); ?>">
                                <button type="submit" class="delivery-action-button pick-up">
                                    PICK UP
                                    <svg width="1em" height="1em" viewBox="0 0 16 16" fill="currentColor"
                                        xmlns="http://www.w3.org/2000/svg">
                                        <path fill-rule="evenodd"
                                            d="M4.646 1.646a.5.5 0 01.708 0l6 6a.5.5 0 010 .708l-6 6a.5.5 0 01-.708-.708L10.293 8 4.646 2.354a.5.5 0 010-.708z" />
                                    </svg>
                                </button>
                            </form>
                        <?php else: ?>
                            <p style="text-align: right; color: #6b7280; font-style: italic;">Order status: <?php echo htmlspecialchars($order_status); ?></p>
                        <?php endif; ?>
                    </div>
                </div>

                <section class="customer-details-card">
                    <h3>Customer Details</h3>
                    <p>Name: <?php echo htmlspecialchars($customer_name); ?></p>
                    <p>Phone: <?php echo htmlspecialchars($customer_phone); ?></p>
                    <p>Notes: <?php echo htmlspecialchars($customer_notes); ?></p>
                </section>
            <?php endif; ?>
        </section>

    </main>
</body>
</html>
