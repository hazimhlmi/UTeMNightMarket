<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Customer Delivery Confirmation</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <link rel="stylesheet" href="style.css">
    <style>
       

.delivery-action-button {
    padding: 8px 16px;
    border-radius: 8px;
    font-weight: 500;
    transition: background-color 0.2s ease, color 0.2s ease;
    border: 1px solid #d1d5db;
    cursor: pointer;
    background-color: white;
    color: #4b5563;
    display: inline-flex;
    align-items: center;
    gap: 4px;
    justify-content: flex-end;
}

.delivery-action-button:hover {
    background-color: #f3f4f6;
}

.delivery-action-button.pick-up {
    background-color: #4f46e5;
    color: white;
    border-color: #4f46e5;
}

.delivery-action-button.pick-up:hover {
    background-color: #4338ca;
}

.customer-delivery-summary {
    background-color: #ffffff;
    border-radius: 12px;
    box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06);
    padding: 24px; 
    margin-bottom: 16px; 
}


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

.map-container iframe {
    width: 100%;
    height: 100%;
    border: 0;
}

.message-box {
    padding: 20px;
    border-radius: 8px;
    margin-bottom: 20px;
    font-size: 1.1em;
    font-weight: 500;
    text-align: center;
}

.message-box.success {
    background-color: #d1fae5; 
    color: #065f46; 
    border: 1px solid #10b981; 
}

.message-box.error {
    background-color: #fef2f2; 
    color: #b91c1c; 
    border: 1px solid #ef4444; 
}
    </style>
</head>
<body>
    <?php
    session_start(); // Start session to enable session messages
    include 'db_connect.php'; 
    include 'navbar.php';    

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
                error_log("No rider_id found for user_id: " . $current_rider_user_id . " in sendorderscustomer.php");
                header('Location: ../login.html'); // Redirect to login page
                exit();
            }
        } catch (PDOException $e) {
            error_log("Error fetching rider_id in sendorderscustomer.php: " . $e->getMessage());
            header('Location: ../login.html'); 
            exit();
        }
    } else {
        // If user is not logged in, redirect to login page
        header('Location: ../login.html'); // Adjust path as necessary for your login page
        exit();
    }


    $order_id = isset($_GET['order_id']) ? intval($_GET['order_id']) : null;
    $deliveryForCustomer = [];
    $error_message = '';
    $success_message = '';

    // Define mapping of delivery locations to Google Maps embed URLs (from delivery_detail.php)
    $location_maps = [
        'jebat' => 'https://www.google.com/maps/embed?pb=!1m18!1m12!1m3!1d3986.57983600207!2d102.31199317599084!3d2.3086672976711458!2m3!1f0!2f0!3f0!3m2!1i1024!2i768!4f13.1!3m3!1m2!1s0x31d1e5ee7e59fd19%3A0x85ef103bbcf5a945!2sKolej%20Kediaman%20Satria%20Blok%20Jebat!5e0!3m2!1sen!2smy!4v1750337239829!5m2!1sen!2smy',
        'tuah' => 'https://www.google.com/maps/embed?pb=!1m18!1m12!1m3!1d3986.582697843343!2d102.30612147599086!3d2.3079972976712395!2m3!1f0!2f0!3f0!3m2!1i1024!2i768!4f13.1!3m3!1m2!1s0x31d1e5e01f78e0e3%3A0x673c683c31d1e5e0!2sKolej%20Kediaman%20Satria%20Blok%20Tuah%2C%20Universiti%20Teknikal%20Malaysia%20Melaka!5e0!3m2!1sen!2smy!4v1718870750000!5m2!1sen!2smy',
        'lekir' => 'https://www.google.com/maps/embed?pb=!1m18!1m12!1m3!1d3986.587848393529!2d102.31682497599101!3d2.304415897671372!2m3!1f0!2f0!3f0!3m2!1i1024!2i768!4f13.1!3m3!1m2!1s0x31d1e5e01f78e0e3%3A0xc331a9b23261f9c3!2sKolej%20Kediaman%20Satria%20Blok%20Lekir%2C%20Universiti%20Teknikal%20Malaysia%20Melaka!5e0!3m2!1sen!2smy!4v1718870600000!5m2!1sen!2smy',
        'lekiu' => 'https://www.google.com/maps/embed?pb=!1m18!1m12!1m3!1d3986.587848393529!2d102.31682497599101!3d2.304415897671372!2m3!1f0!2f0!3f0!3m2!1i1024!2i768!4f13.1!3m3!1m2!1s0x31d1e5e01f78e0e3%3A0xc331a9b23261f9c3!2sKolej%20Kediaman%20Satria%20Blok%20Lekiu%2C%20Universiti%20Teknikal%20Malaysia%20Melaka!5e0!3m2!1sen!2smy!4v1718870800000!5m2!1sen!2smy',
        'kasturi' => 'https://www.google.com/maps/embed?pb=!1m18!1m12!1m3!1d3986.57983600207!2d102.31199317599084!3d2.3086672976711458!2m3!1f0!2f0!3f0!3m2!1i1024!2i768!4f13.1!3m3!1m2!1s0x31d1e5ee7e59fd19%3A0x85ef103bbcf5a945!2sKolej%20Kediaman%20Satria%20Blok%20Kasturi%2C%20Universiti%20Teknikal%20Malaysia%20Melaka!5e0!3m2!1sen!2smy!4v1718870850000!5m2!1sen!2smy',
        'lestari' => 'https://www.google.com/maps/embed?pb=!1m18!1m12!1m3!1d3986.582697843343!2d102.30612147599086!3d2.3079972976712395!2m3!1f0!2f0!3f0!3m2!1i1024!2i768!4f13.1!3m3!1m2!1s0x31d1e5e01f78e0e3%3A0x673c683c31d1e5e0!2sKolej%20Kediaman%20Lestari%2C%20Universiti%20Teknikal%20Malaysia%20Melaka!5e0!3m2!1sen!2smy!4v1718870900000!5m2!1sen!2smy',
        'al-jazari' => 'https://www.google.com/maps/embed?pb=!1m18!1m12!1m3!1d3986.5446813402204!2d102.32567517599095!3d2.3211657976585567!2m3!1f0!2f0!3f0!3m2!1i1024!2i768!4f13.1!3m3!1m2!1s0x31d1e40c0e2ea983%3A0x7b6456cc1556d48c!2sKolej%20Al-jazari%20UTeM!5e0!3m2!1sen!2smy!4v1750403227595!5m2!1sen!2smy',
        'laman hikmah' => 'https://www.google.com/maps/embed?pb=!1m18!1m12!1m3!1d3986.5772393390297!2d102.30752177599088!3d2.3099958976710927!2m3!1f0!2f0!3f0!3m2!1i1024!2i768!4f13.1!3m3!1m2!1s0x31d1e5e01f78e0e3%3A0x673c683c31d1e5e0!2sPerpustakaan%20Laman%20Hikmah%2C%20Universiti%20Teknikal%20Malaysia%20Melaka!5e0!3m2!1sen!2smy!4v1718870950000!5m2!1sen!2smy',
        'default' => 'https://www.google.com/maps/embed?pb=!1m18!1m12!1m3!1d3986.565868670868!2d102.3039755759909!3d2.313437597670966!2m3!1f0!2f0!3f0!3m3!1m2!1s0x31d1e5e0f7e15d8f%3A0x673c683c31d1e5e0!2sUniversiti%20Teknikal%20Malaysia%20Melaka!5e0!3m2!1sen!2smy!4v1718870700000!5m2!1sen!2smy' // General UTeM map
    ];
    $map_src = $location_maps['default']; // Default map source

    // Only proceed if a valid rider_id was found
    if ($current_rider_id !== null) {
        if ($order_id) {
            try {
                // Check current order status and rider assignment BEFORE attempting update
                $stmt_check_status = $pdo->prepare("SELECT order_status, rider_id, DA.address_line FROM Orders O JOIN Customer C ON O.customer_id = C.customer_id JOIN Address DA ON C.address_id = DA.address_id WHERE O.order_id = :order_id");
                $stmt_check_status->execute(['order_id' => $order_id]);
                $current_order_state = $stmt_check_status->fetch();

                if ($current_order_state) {
                    // Determine map URL based on current dropoff address
                    $dropoff_address_lower = strtolower($current_order_state['address_line']);
                    $matched = false;
                    foreach ($location_maps as $keyword => $url) {
                        if ($keyword !== 'default' && strpos($dropoff_address_lower, $keyword) !== false) {
                            $map_src = $url;
                            $matched = true;
                            break;
                        }
                    }
                    if (!$matched) {
                        $map_src = $location_maps['default']; // Fallback to default if no specific match
                    }
                    
                    // Logic for updating status to 'Out for Delivery' only if 'Accepted' and assigned to current rider
                    if ($current_order_state['order_status'] === 'Accepted' && $current_order_state['rider_id'] == $current_rider_id) {
                        $stmt_update_status = $pdo->prepare("UPDATE Orders SET order_status = 'Out for Delivery' WHERE order_id = :order_id AND rider_id = :rider_id");
                        $stmt_update_status->execute(['order_id' => $order_id, 'rider_id' => $current_rider_id]);
                        if ($stmt_update_status->rowCount() > 0) {
                            $success_message = "Order #{$order_id} is now Out for Delivery!";
                        } else {
                            $error_message = "Failed to mark order as 'Out for Delivery'. It might have been updated by another action or already 'Out for Delivery'.";
                        }
                    } else if ($current_order_state['order_status'] === 'Out for Delivery' && $current_order_state['rider_id'] == $current_rider_id) {
                        $success_message = "Order #{$order_id} is already Out for Delivery.";
                    } else if ($current_order_state['order_status'] === 'Delivered' && $current_order_state['rider_id'] == $current_rider_id) {
                        $success_message = "Order #{$order_id} has already been Delivered.";
                    } else if ($current_order_state['rider_id'] != $current_rider_id) {
                        $error_message = "Order #{$order_id} is not assigned to you.";
                    } else {
                        $error_message = "Order #{$order_id} is not eligible to be marked 'Out for Delivery'. Current status: " . htmlspecialchars($current_order_state['order_status']);
                    }
                } else {
                    $error_message = "Order details not found.";
                }

                // Always fetch the latest details after any potential update
                $stmt = $pdo->prepare("
                    SELECT
                        O.order_id,
                        GROUP_CONCAT(FI.food_name SEPARATOR ', ') AS food_items_summary,
                        U.name AS customer_name,
                        U.phone_number AS customer_phone,
                        DA.address_line AS dropoff_address,
                        O.total_price AS order_total_price,
                        O.delivery_note AS customer_notes,
                        O.order_status
                    FROM Orders O
                    JOIN Order_Items OI ON O.order_id = OI.order_id
                    JOIN Food_Items FI ON OI.food_id = FI.food_id
                    JOIN Customer C ON O.customer_id = C.customer_id
                    JOIN User U ON C.user_id = U.user_id
                    JOIN Address DA ON C.address_id = DA.address_id
                    WHERE O.order_id = :order_id AND O.rider_id = :rider_id
                    GROUP BY O.order_id, U.name, U.phone_number, DA.address_line, O.total_price, O.delivery_note, O.order_status
                ");
                $stmt->execute(['order_id' => $order_id, 'rider_id' => $current_rider_id]);
                $deliveryForCustomer = $stmt->fetch();

                if (!$deliveryForCustomer && empty($error_message)) { // If not found and no other error, set specific message
                    $error_message = "Order details not found or not assigned to you.";
                }

            } catch (PDOException $e) {
                error_log("Error in sendorderscustomer.php: " . $e->getMessage());
                $error_message = "A database error occurred. Please try again later. (Error: " . $e->getMessage() . ")"; // Include error for debugging
            }
        } else {
            $error_message = "No order ID provided for confirmation.";
        }
    } else {
        // This block is reached if $current_rider_id is null, meaning the user was redirected.
        // The error_message should already be set by the initial rider ID fetching block.
        $error_message = $error_message ?: "Rider ID not found. Please log in."; // Fallback if no specific message set.
    }


    // Prepare variables for display, ensuring they are set even if $deliveryForCustomer is null
    $title = $deliveryForCustomer['food_items_summary'] ?? 'Order Details Unavailable';
    $customer_name = $deliveryForCustomer['customer_name'] ?? 'Unknown Customer';
    $dropoff = $deliveryForCustomer['dropoff_address'] ?? 'Unknown Location';
    $total = number_format($deliveryForCustomer['order_total_price'] ?? 0.00, 2);
    $customer_phone = $deliveryForCustomer['customer_phone'] ?? 'N/A';
    $customer_notes = $deliveryForCustomer['customer_notes'] ?? 'N/A';
    $order_current_status = $deliveryForCustomer['order_status'] ?? 'Unknown';

    ?>
    <main class="main-content">
        <header class="header">
            <div class="header-left">
                <h2 class="header-title">Delivery Confirmation</h2>
            </div>
        </header>

        <section class="map-container">
            <iframe src="<?php echo htmlspecialchars($map_src); ?>" 
                width="100%" height="100%" style="border:0; border-radius: 12px;" allowfullscreen="" loading="lazy" referrerpolicy="no-referrer-when-downgrade"></iframe>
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

            <?php if ($deliveryForCustomer && $current_rider_id !== null): // Ensure $deliveryForCustomer is not null and rider is valid before displaying details ?>
                <div class="customer-delivery-summary">
                    <h2>Delivery Details</h2>
                    <p>Order: <span class="highlight"><?php echo htmlspecialchars($title); ?></span></p>
                    <p>Customer: <span class="highlight"><?php echo htmlspecialchars($customer_name); ?></span></p>
                    <p>Phone No: <span class="highlight"><?php echo htmlspecialchars($customer_phone); ?></span></p>
                    <p>Delivering to: <span class="highlight"><?php echo htmlspecialchars($dropoff); ?></span></p>
                    <p>Total amount: <span class="highlight">RM <?php echo htmlspecialchars($total); ?></span></p>
                    <p>Notes: <span class="highlight"><?php echo htmlspecialchars($customer_notes); ?></span></p>
                    <p style="margin-top: 30px;">Thank you for your service!</p>
                    
                    <?php if ($order_current_status === 'Out for Delivery'): ?>
                        <form action="deliveryhistory.php" method="POST">
                            <input type="hidden" name="order_id" value="<?php echo htmlspecialchars($order_id); ?>">
                            <input type="hidden" name="action" value="mark_delivered">
                            <button type="submit" class="delivery-action-button pick-up" style="margin-top: 20px;">MARK AS DELIVERED</button>
                        </form>
                    <?php else: ?>
                        <p style="text-align: center; color: #6b7280; font-style: italic; margin-top: 20px;">Order is <?php echo htmlspecialchars($order_current_status); ?>. You can proceed to Delivery History.</p>
                        <a href="deliveryhistory.php" class="delivery-action-button" style="margin-top: 10px; width: fit-content; margin-left: auto; margin-right: auto; display: block;">
                            Go to Delivery History
                        </a>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </section>

    </main>
</body>
</html>
