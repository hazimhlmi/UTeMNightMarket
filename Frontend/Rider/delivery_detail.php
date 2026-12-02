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
            $stmt_get_rider_id = $pdo->prepare("SELECT rider_id FROM riders WHERE user_id = :user_id");
            $stmt_get_rider_id->execute(['user_id' => $current_rider_user_id]);
            $rider_data = $stmt_get_rider_id->fetch();
            
            if ($rider_data) {
                $current_rider_id = $rider_data['rider_id'];
            } else {
                // If user_id is in session but no corresponding rider_id, something is wrong.
                // Redirect to login page or an error page.
                error_log("No rider_id found for user_id: " . $current_rider_user_id . " in delivery_detail.php");
                header('Location: ../login.html'); // Redirect to login page (adjust path if needed)
                exit();
            }
        } catch (PDOException $e) {
            error_log("Error fetching rider_id in delivery_detail.php: " . $e->getMessage());
            header('Location: ../login.html'); 
            exit();
        }
    } else {
        // If user is not logged in, redirect to login page
        header('Location: ../login.html'); // Adjust path as necessary for your login page
        exit();
    }


    $order_id = isset($_GET['order_id']) ? intval($_GET['order_id']) : null;
    $delivery_details = null;
    $error_message = '';
    
    // Define mapping of delivery locations to Google Maps embed URLs
    $location_maps = [
        'jebat' => 'https://www.google.com/maps/embed?pb=!1m18!1m12!1m3!1d3986.57983600207!2d102.3119931743972!3d2.3086672976711333!2m3!1f0!2f0!3f0!3m2!1i1024!2i768!4f13.1!3m3!1m2!1s0x31d1e5ee7e59fd19%3A0x85ef103bbcf5a945!2sKolej%20Kediaman%20Satria%20Blok%20Jebat!5e0!3m2!1sen!2smy!4v1751258861282!5m2!1sen!2smy',
        'tuah' => 'https://www.google.com/maps/embed?pb=!1m18!1m12!1m3!1d3986.579781301969!2d102.31238127439725!3d2.308686797671121!2m3!1f0!2f0!3f0!3m2!1i1024!2i768!4f13.1!3m3!1m2!1s0x31d1e50077357ee1%3A0xd9b1814b2dea9c56!2sKolej%20Kediaman%20Satria%20Blok%20Tuah!5e0!3m2!1sen!2smy!4v1751258914117!5m2!1sen!2smy',
        'lekir' => 'https://www.google.com/maps/embed?pb=!1m18!1m12!1m3!1d3986.5766084673555!2d102.31170872439716!3d2.309817597669974!2m3!1f0!2f0!3f0!3m2!1i1024!2i768!4f13.1!3m3!1m2!1s0x31d1e5005215d381%3A0xb9fce867285dc1ec!2sKOLEJ%20KEDIAMAN%20SATRIA%20LEKIR!5e0!3m2!1sen!2smy!4v1751258949227!5m2!1sen!2smy',
        'lekiu' => 'https://www.google.com/maps/embed?pb=!1m18!1m12!1m3!1d3986.573379325785!2d102.31142427439717!3d2.3109678976688155!2m3!1f0!2f0!3f0!3m2!1i1024!2i768!4f13.1!3m3!1m2!1s0x31d1e54427a5801f%3A0xd0d2ff4fec32267!2sKolej%20Kediaman%20Satria(%20Lekiu)!5e0!3m2!1sen!2smy!4v1751258598748!5m2!1sen!2smy',
        'kasturi' => 'https://www.google.com/maps/embed?pb=!1m18!1m12!1m3!1d3986.5738004994223!2d102.31201727439719!3d2.3108178976689726!2m3!1f0!2f0!3f0!3m2!1i1024!2i768!4f13.1!3m3!1m2!1s0x31d1e5003fb03841%3A0x81ef79cdb2c4b45b!2sKolej%20Kediaman%20Satria%20Blok%20Kasturi!5e0!3m2!1sen!2smy!4v1751258698069!5m2!1sen!2smy',
        'lestari' => 'https://www.google.com/maps/embed?pb=!1m18!1m12!1m3!1d3986.5602781599605!2d102.31346587439731!3d2.3156289976641267!2m3!1f0!2f0!3f0!3m2!1i1024!2i768!4f13.1!3m3!1m2!1s0x31d1e5506448c77f%3A0x797face83de19d44!2sKolej%20Kediaman%20Lestari%20Blok%20A!5e0!3m2!1sen!2smy!4v1751258999983!5m2!1sen!2smy',
        'al-jazari' => 'https://www.google.com/maps/embed?pb=!1m18!1m12!1m3!1d3986.5446813402204!2d102.32567517439726!3d2.3211657976585567!2m3!1f0!2f0!3f0!3m2!1i1024!2i768!4f13.1!3m3!1m2!1s0x31d1e40c0e2ea983%3A0x7b6456cc1556d48c!2sKolej%20Al-jazari%20UTeM!5e0!3m2!1sen!2smy!4v1751259037488!5m2!1sen!2smy',
        'laman hikmah' => 'https://www.google.com/maps/embed?pb=!1m18!1m12!1m3!1d3986.5788802435363!2d102.31568407493167!3d2.3090079916650588!2m3!1f0!2f0!3f0!3m2!1i1024!2i768!4f13.1!3m3!1m2!1s0x31d1e46a583252ad%3A0x24877972988d31c!2sPerpustakaan%20Laman%20Hikmah%20UTeM!5e0!3m2!1sen!2smy!4v1751259077395!5m2!1sen!2smy',
        'masjid sayyidina abu bakar' => 'https://www.google.com/maps/embed?pb=!1m16!1m12!1m3!1d249.1606478898478!2d102.31838230964564!3d2.312040718258808!2m3!1f0!2f0!3f0!3m2!1i1024!2i768!4f13.1!2m1!1smasjid%20saidina%20abu%20bakar%20utem!5e0!3m2!1sen!2smy!4v1751259686177!5m2!1sen!2smy',
        'default' => 'https://www.google.com/maps/embed?pb=!1m18!1m12!1m3!1d3986.565868670868!2d102.3039755759909!3d2.313437597670966!2m3!1f0!2f0!3f0!3m3!1m2!1s0x31d1e5e0f7e15d8f%3A0x673c683c31d1e5e0!2sUniversiti%20Teknikal%20Malaysia%20Melaka!5e0!3m2!1sen!2smy!4v1718870700000!5m2!1sen!2smy' // General UTeM map
    ];
    $map_src = $location_maps['default']; // Default map source

    // Only proceed if a valid rider_id was found
    if ($current_rider_id !== null) {
        if ($order_id) {
            try {
                // Retrieve comprehensive order details, ensuring it's for the current rider
                $stmt = $pdo->prepare("
                    SELECT
                        O.order_id,
                        O.order_date,
                        O.total_price,
                        O.order_status,
                        NULL AS estimated_arrival_time,
                        O.order_notes AS delivery_note,
                        U_cust.name AS customer_name,
                        U_cust.phone_number AS customer_phone,
                        O.delivery_address AS dropoff_address, -- Use delivery address from Orders table
                        DA.city AS dropoff_city,
                        DA.postal_code AS dropoff_postal_code,
                        M.store_name AS merchant_name,
                        PA.address_line AS pickup_address,
                        PA.city AS pickup_city,
                        PA.postal_code AS pickup_postal_code,
                        (
                            SELECT GROUP_CONCAT(CONCAT(OI.quantity, ' x ', FI.food_name) SEPARATOR '<br>')
                            FROM Order_Items OI
                            JOIN Food_Items FI ON OI.food_id = FI.food_id
                            WHERE OI.order_id = O.order_id
                        ) AS food_items_list
                    FROM Orders O
                    JOIN Customer C ON O.customer_id = C.customer_id
                    JOIN User U_cust ON C.user_id = U_cust.user_id
                    LEFT JOIN Address DA ON C.address_id = DA.address_id -- Only for city/postal_code
                    LEFT JOIN Order_Items OII ON O.order_id = OII.order_id
                    LEFT JOIN Food_Items FIF ON OII.food_id = FIF.food_id
                    LEFT JOIN Merchants M ON FIF.merchant_id = M.merchant_id
                    LEFT JOIN Address PA ON M.address_id = PA.address_id
                    WHERE O.order_id = :order_id AND O.rider_id = :rider_id
                    GROUP BY O.order_id, O.order_date, O.total_price, O.order_status, O.order_notes,
                            U_cust.name, U_cust.phone_number, O.delivery_address, DA.city, DA.postal_code,
                            M.store_name, PA.address_line, PA.city, PA.postal_code
                ");
                $stmt->execute(['order_id' => $order_id, 'rider_id' => $current_rider_id]); // Pass rider_id to query
                $delivery_details = $stmt->fetch();

                if (!$delivery_details) {
                    $error_message = "Order details not found or this order is not assigned to you.";
                } else {
                    // Determine the map URL based on dropoff_address
                    $dropoff_address_lower = strtolower($delivery_details['dropoff_address']);
                    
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
                }

            } catch (PDOException $e) {
                error_log("Error retrieving delivery details: " . $e->getMessage());
                $error_message = "Database error. Please try again later. (Debug: " . $e->getMessage() . ")"; // Added debug for dev
            }
        } else {
            $error_message = "No order ID provided.";
        }
    } else {
        // This block is reached if $current_rider_id is null, meaning the user was redirected.
        $error_message = "Rider ID not found. Please log in.";
    }
    ?>
    <?php
// Handle Accept/Reject/Done Deliver POST
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'], $_POST['order_id'])) {
    $order_id = intval($_POST['order_id']);
    if ($_POST['action'] === 'accept') {
        $stmt = $pdo->prepare("UPDATE Orders SET order_status = 'out_for_delivery' WHERE order_id = :order_id");
        $stmt->execute(['order_id' => $order_id]);
        echo "<script>window.location.href='availabledeliveries.php';</script>";
        exit;
    } elseif ($_POST['action'] === 'reject') {
        // Find a random online rider (excluding the current one)
        $stmt = $pdo->prepare("SELECT rider_id FROM riders WHERE availability_status = 'Online' AND rider_id != :current_rider_id ORDER BY RAND() LIMIT 1");
        $stmt->execute(['current_rider_id' => $current_rider_id]);
        $random_rider = $stmt->fetch();

        if ($random_rider && isset($random_rider['rider_id'])) {
            // Assign to the new random rider, keep status unchanged
            $stmt = $pdo->prepare("UPDATE Orders SET rider_id = :new_rider_id WHERE order_id = :order_id");
            $stmt->execute([
                'new_rider_id' => $random_rider['rider_id'],
                'order_id' => $order_id
            ]);
        } else {
            // If no other online rider found, unassign the order (optional fallback)
            $stmt = $pdo->prepare("UPDATE Orders SET rider_id = NULL WHERE order_id = :order_id");
            $stmt->execute(['order_id' => $order_id]);
        }
        echo "<script>window.location.href='availabledeliveries.php';</script>";
        exit;
    } elseif ($_POST['action'] === 'done_deliver') {
        $stmt = $pdo->prepare("UPDATE Orders SET order_status = 'Delivered' WHERE order_id = :order_id");
        $stmt->execute(['order_id' => $order_id]);
        echo "<script>window.location.href='deliveryhistory.php';</script>";
        exit;
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Delivery Details</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <link rel="stylesheet" href="style.css">
    <style>
        .detail-card {
            background-color: #ffffff;
            border-radius: 12px;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06);
            padding: 24px;
            margin-bottom: 24px;
        }
        .detail-card h3 {
            font-size: 1.25rem;
            font-weight: 600;
            color: #111827;
            margin-bottom: 16px;
            border-bottom: 1px solid #e5e7eb;
            padding-bottom: 8px;
        }
        .detail-card p {
            font-size: 0.9375rem;
            color: #4b5563;
            margin-bottom: 8px;
        }
        .detail-card .highlight {
            font-weight: 600;
            color: #1f2937;
        }
        .detail-card ul {
            list-style: none;
            padding-left: 0;
            margin-top: 10px;
        }
        .detail-card ul li {
            background-color: #f9fafb;
            padding: 8px 12px;
            border-radius: 6px;
            margin-bottom: 5px;
            font-size: 0.9em;
            color: #374151;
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
        .back-button-container {
            text-align: center;
            margin-top: 30px;
        }
        .back-button {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 10px 20px;
            border-radius: 8px;
            font-weight: 500;
            background-color: #6b7280; /* Gray-600 */
            color: white;
            border: 1px solid #6b7280;
            text-decoration: none;
            transition: background-color 0.2s ease, border-color 0.2s ease;
            cursor: pointer;
        }
        .back-button:hover {
            background-color: #4b5563; /* Gray-700 */
            border-color: #4b5563;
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
            background-color: #d1fae5; /* green-100 */
            color: #065f46; /* green-700 */
            border: 1px solid #10b981; /* green-500 */
        }

        .message-box.error {
            background-color: #fef2f2; /* red-100 */
            color: #b91c1c; /* red-700 */
            border: 1px solid #ef4444; /* red-500 */
        }

        /* Add to your <style> section or style.css */
        .accept-btn, .reject-btn {
            font-size: 1.1rem;
            font-weight: 600;
            padding: 12px 28px;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            transition: background 0.2s, box-shadow 0.2s;
            box-shadow: 0 2px 8px rgba(0,0,0,0.08);
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .accept-btn {
            background: linear-gradient(90deg, #34d399 0%, #10b981 100%);
            color: #fff;
        }
        .accept-btn:hover {
            background: linear-gradient(90deg, #10b981 0%, #059669 100%);
            box-shadow: 0 4px 16px rgba(16,185,129,0.15);
        }
        .reject-btn {
            background: linear-gradient(90deg, #f87171 0%, #ef4444 100%);
            color: #fff;
        }
        .reject-btn:hover {
            background: linear-gradient(90deg, #ef4444 0%, #b91c1c 100%);
            box-shadow: 0 4px 16px rgba(239,68,68,0.15);
        }
        .done-deliver-btn {
            font-size: 1.1rem;
            font-weight: 600;
            padding: 12px 28px;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            background: linear-gradient(90deg,rgb(144, 250, 139) 0%,rgb(43, 185, 62) 100%);
            color: #fff;
            transition: background 0.2s, box-shadow 0.2s;
            box-shadow: 0 2px 8px rgba(124,58,237,0.08);
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .done-deliver-btn:hover {
            background: linear-gradient(90deg, #22c55e 0%, #16a34a 100%);
            box-shadow: 0 4px 16px rgba(124,58,237,0.15);
        }
    </style>
</head>
<body>
   

    <main class="main-content">
        <header class="header">
            <div class="header-left">
                <h2 class="header-title">Delivery Details (ID: <?php echo htmlspecialchars($order_id); ?>)</h2>
            </div>
        </header>

        <?php if ($error_message): ?>
            <div class="message-box error">
                <?php echo htmlspecialchars($error_message); ?>
            </div>
        <?php elseif ($delivery_details): // Only show details if no error and $delivery_details is fetched ?>
            <section class="map-container">
                <iframe src="<?php echo htmlspecialchars($map_src); ?>" 
                    width="100%" height="100%" style="border:0; border-radius: 8px;" allowfullscreen="" loading="lazy" referrerpolicy="no-referrer-when-downgrade"></iframe>
            </section>

            <?php if (strtolower($delivery_details['order_status']) === 'preparing'): ?>
    <div class="accept-reject-button-container" style="display: flex; justify-content: center; gap: 24px; margin-bottom: 24px;">
        <form method="post" action="" style="display: flex; gap: 24px;">
            <input type="hidden" name="order_id" value="<?php echo htmlspecialchars($delivery_details['order_id']); ?>">
            <button type="submit" name="action" value="accept" class="accept-btn">
                <i class="fas fa-check"></i> Accept Order
            </button>
            <button type="submit" name="action" value="reject" class="reject-btn">
                <i class="fas fa-times"></i> Reject Order
            </button>
        </form>
    </div>
            <?php endif; ?>

            <?php if (strtolower($delivery_details['order_status']) === 'out_for_delivery'): ?>
    <div class="done-deliver-button-container" style="display: flex; justify-content: center; margin-bottom: 24px;">
        <form method="post" action="">
            <input type="hidden" name="order_id" value="<?php echo htmlspecialchars($delivery_details['order_id']); ?>">
            <button type="submit" name="action" value="done_deliver" class="done-deliver-btn">
                <i class="fas fa-box"></i> Done Deliver
            </button>
        </form>
    </div>
            <?php endif; ?>

            <section class="delivery-details-section">
                <div class="detail-card">
                    <h3>Order Information</h3>
                    <p><strong>Order ID:</strong> <span class="highlight">#<?php echo htmlspecialchars($delivery_details['order_id']); ?></span></p>
                    <p><strong>Order Date:</strong> <?php echo htmlspecialchars((new DateTime($delivery_details['order_date']))->format('d M Y, h:i A')); ?></p>
                    <p><strong>Order Status:</strong> <span class="highlight"><?php echo htmlspecialchars($delivery_details['order_status']); ?></span></p>
                    <p><strong>Total Price:</strong> RM <?php echo htmlspecialchars(number_format($delivery_details['total_price'], 2)); ?></p>
                    <p><strong>Delivery Note:</strong> <?php echo !empty($delivery_details['delivery_note']) ? htmlspecialchars($delivery_details['delivery_note']) : 'No specific notes.'; ?></p>
                </div>

                <div class="detail-card">
                    <h3>Order Items</h3>
                    <ul>
                        <?php 
                        // Split the food items list by '<br>' which was used as separator in GROUP_CONCAT
                        $food_items = explode('<br>', $delivery_details['food_items_list'] ?? '');
                        if (!empty($food_items)) {
                            foreach($food_items as $item) {
                                if (trim($item) !== '') { // Ensure empty items aren't listed
                                    echo '<li>' . htmlspecialchars(trim($item)) . '</li>';
                                }
                            }
                        } else {
                            echo '<li>No items found.</li>';
                        }
                        ?>
                    </ul>
                </div>

                <div class="detail-card">
                    <h3>Customer Information</h3>
                    <p><strong>Name:</strong> <?php echo htmlspecialchars($delivery_details['customer_name']); ?></p>
                    <p><strong>Phone:</strong> <?php echo htmlspecialchars($delivery_details['customer_phone']); ?></p>
                    <p><strong>Delivery Address:</strong> <?php echo htmlspecialchars($delivery_details['dropoff_address'] . ', ' . $delivery_details['dropoff_postal_code'] . ' ' . $delivery_details['dropoff_city'] . ', Malacca'); ?></p>
                </div>

                <div class="detail-card">
                    <h3>Merchant Information (Pickup)</h3>
                    <p><strong>Store Name:</strong> <?php echo htmlspecialchars($delivery_details['merchant_name']); ?></p>
                    <p><strong>Pickup Address:</strong> <?php echo htmlspecialchars($delivery_details['pickup_address'] . ', ' . $delivery_details['pickup_postal_code'] . ' ' . $delivery_details['pickup_city'] . ', Malacca'); ?></p>
                </div>
            </section>
        <?php endif; ?>

        <div class="back-button-container">
            <a href="availabledeliveries.php" class="back-button">
                <i class="fas fa-arrow-left"></i> Back to Delivery History
            </a>
        </div>
    </main>


</body>
</html>
