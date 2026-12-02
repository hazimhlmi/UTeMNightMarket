<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>UTeM Night Market Rider Dashboard</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <link rel="stylesheet" href="style.css">
    <style>
        .status-toggle-btn.online {
            background: #22c55e;
            color: #fff;
        }

        .status-toggle-btn.offline {
            background: #f87171;
            color: #fff;
        }

        .status-text.online {
            color: #22c55e;
        }

        .status-text.offline {
            color: #f87171;
        }
    </style>
</head>

<body class="flex-body">

    <?php
    session_start(); // Start session to access user_id
    // Include the database connection file
    include './db_connect.php';
    // Include the navigation bar
    include './navbar.php'; 

    // --- Dynamic Rider ID and User ID Fetching ---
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
                // If user_id is in session but no corresponding rider_id, something is wrong
                // or the rider profile information hasn't been completed yet.
                // Redirect or show error.
                error_log("No rider_id found for user_id: " . $current_rider_user_id);
                // For production, consider redirecting to an error page or completion page
                header('Location: ../login.html'); // Redirect to login page
                exit();
            }
        } catch (PDOException $e) {
            error_log("Error fetching rider_id: " . $e->getMessage());
            // Redirect to login page on database error
            header('Location: ../login.html'); 
            exit();
        }
    } else {
        // If user is not logged in, redirect to login page
        header('Location: ../login.html'); // Adjust path as necessary for your login page
        exit();
    }

    // --- Fetch Dashboard Data ---
    $total_completed_orders = 0;
    $total_earnings = 0.00;

    // Ensure we have a valid $current_rider_id before proceeding with dashboard data fetches
    if ($current_rider_id !== null) {
        try {
            // 1. Fetch total completed orders for the rider
            $stmt_orders = $pdo->prepare("SELECT COUNT(order_id) AS total_orders FROM Orders WHERE rider_id = :rider_id AND order_status = 'Delivered'");
            $stmt_orders->execute(['rider_id' => $current_rider_id]);
            $result_orders = $stmt_orders->fetch();
            $total_completed_orders = $result_orders['total_orders'];

            // 2. Fetch total earnings for the rider (sum of delivery_charge or a calculated fee)
            // Using a dummy 15% of total_price for demonstration. Adjust as per your business logic.
            $stmt_earnings = $pdo->prepare("SELECT SUM(O.total_price * 0.15) AS total_rider_earnings 
                                            FROM Orders O
                                            WHERE O.rider_id = :rider_id AND O.order_status = 'Delivered'");
            $stmt_earnings->execute(['rider_id' => $current_rider_id]);
            $result_earnings = $stmt_earnings->fetch();
            $total_earnings = round($result_earnings['total_rider_earnings'], 2) ?: 0.00; // Round to 2 decimal places

        } catch (PDOException $e) {
            error_log("Dashboard data fetch error: " . $e->getMessage());
            // For now, values will remain 0 or empty.
        }
    }


    // --- Fetch Rider Name for Welcome Message ---
    $rider_name = "Rider"; // Default name
    if ($current_rider_user_id !== null) {
        try {
            $stmt_rider_name = $pdo->prepare("SELECT name FROM User WHERE user_id = :user_id");
            $stmt_rider_name->execute(['user_id' => $current_rider_user_id]);
            $result_rider_name = $stmt_rider_name->fetch();
            if ($result_rider_name) {
                $rider_name = htmlspecialchars($result_rider_name['name']);
            }
        } catch (PDOException $e) {
            error_log("Rider name fetch error: " . $e->getMessage());
        }
    }

    // --- Dynamic Status based on Database ---
    $rider_status = "Offline"; // Default status
    if ($current_rider_id !== null) {
        try {
            $stmt_status = $pdo->prepare("SELECT availability_status FROM Riders WHERE rider_id = :rider_id");
            $stmt_status->execute(['rider_id' => $current_rider_id]);
            $result_status = $stmt_status->fetch();
            if ($result_status) {
                $rider_status = htmlspecialchars($result_status['availability_status']);
            }
        } catch (PDOException $e) {
            error_log("Rider status fetch error: " . $e->getMessage());
        }
    }

    $status_class = (strtolower($rider_status) == 'online') ? 'online' : 'offline';
    $status_text_display = (strtolower($rider_status) == 'online') ? 'Online' : 'Offline';

    ?>
    

    <main class="main-content">
        <header class="main-header">
            <div class="title-group">
                <h2>Dashboard</h2>
                <p class="welcome-text">Hi, Welcome back <?php echo $rider_name; ?> to Rider Dashboard!</p>
            </div>
            <div class="actions">
                <span id="statusText" class="status-text <?php echo $status_class; ?>"><?php echo $status_text_display; ?></span>
                <button id="statusToggleBtn" class="status-toggle-btn <?php echo $status_class; ?>" data-status="<?php echo $status_text_display; ?>" data-rider-id="<?php echo $current_rider_id; ?>">
                    <i class="fas fa-circle text-white text-xs"></i>
                </button>
            </div>
        </header>

        <section class="dashboard-cards">
            <div class="card">
                <div class="card-header">
                    <span class="card-title">Orders</span>
                    <i class="fas fa-ellipsis-h card-icon"></i>
                </div>
                <div class="card-value"><?php echo $total_completed_orders; ?> Completed</div>
                <p class="card-description">
                   
                </p>
            </div>

            <div class="card">
                <div class="card-header">
                    <span class="card-title">Earnings</span>
                    <i class="fas fa-ellipsis-h card-icon"></i>
                </div>
                <div class="card-value earnings-value">RM <?php echo number_format($total_earnings, 2); ?></div>
                <p class="card-description">
                    
                </p>
            </div>

            <!-- New Card: Today -->
            <div class="card">
                <div class="card-header">
                    <span class="card-title">Today</span>
                    <i class="fas fa-calendar-day card-icon"></i>
                </div>
                <div class="card-value">
                    <?php
                        // Show day and date, e.g. "Monday, 01 Jul 2025"
                        echo date('l, d M Y');
                    ?>
                </div>
                <p class="card-description">
                    <?php echo date('D'); // Short day, e.g. "Mon" ?>
                </p>
            </div>
        </section>

        <section class="map-section">
            <!-- Updated iframe src to a more stable Universiti Teknikal Malaysia Melaka search embed -->
            <iframe src="https://maps.google.com/maps?q=Universiti%20Teknikal%20Malaysia%20Melaka&z=15&output=embed"
                width="100%" height="100%" style="border:0; border-radius: 8px;" allowfullscreen="" loading="lazy" referrerpolicy="no-referrer-when-downgrade"></iframe>
            <div class="offline-warning <?php echo (strtolower($rider_status) == 'available') ? 'hidden' : ''; ?>" id="offlineWarning">
                You're offline
            </div>
        </section>
    </main>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const statusToggleBtn = document.getElementById('statusToggleBtn');
            const statusText = document.getElementById('statusText');
            const offlineWarning = document.getElementById('offlineWarning');

            // Initial status is loaded from PHP (database)
            let isOnline = statusText.classList.contains('online');

            // Function to update button and text appearance
            function updateStatusUI(newStatus) {
                isOnline = newStatus; // Update the JS state based on the newStatus
                if (isOnline) {
                    statusToggleBtn.classList.remove('offline');
                    statusToggleBtn.classList.add('online');
                    statusText.textContent = 'Online';
                    statusText.classList.remove('offline');
                    statusText.classList.add('online');
                    offlineWarning.classList.add('hidden'); // Hide the offline warning
                } else {
                    statusToggleBtn.classList.remove('online');
                    statusToggleBtn.classList.add('offline');
                    statusText.textContent = 'Offline';
                    statusText.classList.remove('online');
                    statusText.classList.add('offline');
                    offlineWarning.classList.remove('hidden'); // Show the offline warning
                }
            }

            // Add click event listener to toggle status and update database
            statusToggleBtn.addEventListener('click', function () {
                const newStatus = !isOnline; // Toggle the state for database update
                const statusString = newStatus ? 'Online' : 'Offline';

                // Get rider_id from a hidden input or PHP variable directly
                const currentRiderId = <?php echo json_encode($current_rider_id); ?>;

                if (currentRiderId === null) {
                    console.error('Rider ID not available. Cannot update status.');
                    return;
                }

                // Send request to update status in database
                fetch('update_rider_status.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                    },
                    body: 'status=' + encodeURIComponent(statusString) + '&rider_id=' + encodeURIComponent(currentRiderId)
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        updateStatusUI(newStatus); // Only update UI if DB update is successful
                        console.log('Rider is now: ' + (newStatus ? 'Online' : 'Offline'));
                    } else {
                        console.error('Failed to update status in DB:', data.message);
                    }
                })
                .catch(error => {
                    console.error('Error sending status update request:', error);
                });
            });

            // No Google Maps API Key or initMap function needed for iframe embed
        });
    </script>
</body>

</html>
