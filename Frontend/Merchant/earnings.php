<?php
session_start(); // Start a session to manage user login state

// Ensure db_connect.php is included only once and critically for database operations.
// It's assumed db_connect.php establishes a $conn (MySQLi) connection.
require_once '../../backend/db_connect.php';

// Include your existing sidebar. Assuming SideBar.php is in the same directory as this script.


// Initialize variables to prevent undefined variable errors
$merchant_id = null; // Will store the merchant_id associated with the logged-in user
$merchant_name = "Merchant"; // Default name, updated if found
$total_sales = 0;
$commission = 0;
$net_earnings = 0;
$recent_transactions = []; // Array to hold fetched recent transactions
$form_message = ""; // To display success or error messages (from redirects, though not used much here)
$message_type = ""; // 'success' or 'error' (from redirects)

try {
    // Explicitly check if the connection object ($conn) was created successfully by db_connect.php.
    if (!isset($conn) || $conn->connect_error) {
        throw new Exception("Database connection object (\$conn) not set or connection failed: " . ($conn->connect_error ?? 'Unknown connection error from db_connect.php'));
    }
} catch (Exception $e) {
    // Log the critical error for server-side debugging
    error_log("Critical DB Connection Error in earnings.php: " . $e->getMessage());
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

// --- Get the merchant_id and name for the logged-in user ---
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
    error_log("Database query preparation failed for fetching merchant ID/Name in earnings.php: " . $conn->error);
    echo "<p style='color: red; text-align: center;'>Error: Failed to retrieve merchant details. Please contact support.</p>";
    $conn->close();
    exit();
}

if ($merchant_id === null) {
    echo "<p style='color: red; text-align: center;'>Error: Merchant not found or user is not linked to a merchant profile. Please ensure your user account is correctly set up as a merchant.</p>";
    $conn->close();
    exit(); // Stop execution if merchant_id cannot be determined
}

// --- Fetch earnings and recent transactions for this merchant ---
// Fetch orders that are 'Delivered' (or 'Out for Delivery' if you consider them part of sales for earnings)
$sql_earnings_and_transactions = "
    SELECT 
        o.order_id,
        o.order_date,
        o.total_price,
        o.order_status -- Keep original status for display if needed
    FROM Orders o
    JOIN Order_Items oi ON o.order_id = oi.order_id
    JOIN Food_Items fi ON oi.food_id = fi.food_id
    WHERE fi.merchant_id = ?
    AND o.order_status IN ('Delivered') -- Only count 'Delivered' for final earnings
    ORDER BY o.order_date DESC
";

if ($stmt = $conn->prepare($sql_earnings_and_transactions)) {
    $stmt->bind_param("i", $merchant_id);
    $stmt->execute();
    $result = $stmt->get_result();

    while ($row = $result->fetch_assoc()) {
        $recent_transactions[] = [
            'order_id' => $row['order_id'],
            'order_date' => $row['order_date'],
            'total_price' => (float)$row['total_price'],
            'fees' => (float)($row['total_price'] * 0.10), // 10% commission fee
            'status' => 'Complete' // Assuming 'Delivered' orders are 'Complete' for earnings report
        ];
        // Sum total sales from delivered orders
        $total_sales += (float)$row['total_price'];
    }
    $stmt->close();
} else {
    error_log("Database query preparation failed for fetching earnings/transactions in earnings.php: " . $conn->error);
    echo "<p style='color: red; text-align: center;'>Error: Failed to load earnings data. Please try again later.</p>";
}

// Calculate commission (10% of total sales)
$commission = $total_sales * 0.10;
// Calculate net earnings
$net_earnings = $total_sales - $commission;




$conn->close(); // Close the database connection
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Merchant Earnings</title>
    <link rel="stylesheet" href="style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        /* General styling for cards and sections */
        .header-section {
            padding-bottom: 20px;
            border-bottom: 1px solid #eee;
            margin-bottom: 20px;
        }

        .section-card {
            background-color: #fff;
            border-radius: 8px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.05);
            padding: 20px;
            margin-bottom: 20px;
        }

        .section-sub-title {
            font-size: 1.2em;
            color: #333;
            margin-bottom: 15px;
            border-bottom: 2px solid #007bff;
            padding-bottom: 5px;
            display: inline-block;
        }

        /* Info Cards (Sales, Commission, Net Earnings) */
        .info-cards {
            display: flex;
            flex-wrap: wrap;
            gap: 20px;
            justify-content: space-around;
        }

        .info-card {
            background-color: #f8f9fa;
            border-radius: 8px;
            padding: 20px;
            flex: 1; /* Allow cards to grow */
            min-width: 250px; /* Minimum width for cards */
            display: flex;
            align-items: center;
            box-shadow: 0 1px 4px rgba(0,0,0,0.05);
            border: 1px solid #e9ecef;
        }

        .card-icon-wrapper {
            background-color: #007bff; /* Default blue for icons */
            color: white;
            padding: 15px;
            border-radius: 50%;
            font-size: 1.5em;
            margin-right: 15px;
            display: flex;
            justify-content: center;
            align-items: center;
            flex-shrink: 0;
        }
        .sales-card .card-icon-wrapper { background-color: #28a745; } /* Green for Sales */
        .commission-card .card-icon-wrapper { background-color: #ffc107; color: #333;} /* Yellow for Commission */
        .net-earnings-card .card-icon-wrapper { background-color: #6f42c1; } /* Purple for Net Earnings */

        .card-content {
            flex-grow: 1;
        }

        .card-title {
            font-size: 0.9em;
            color: #6c757d;
            margin-bottom: 5px;
            text-transform: uppercase;
        }

        .card-value {
            font-size: 1.8em;
            font-weight: bold;
            color: #343a40;
            margin-bottom: 5px;
        }

        .card-change {
            font-size: 0.8em;
            color: #6c757d;
        }

        .card-change.positive { color: #28a745; } /* Green for positive change */
        .card-change.negative { color: #dc3545; } /* Red for negative change */

        /* Available Earnings and Payout Method Section */
        .payment-summary-wrapper {
            display: flex;
            flex-direction: column;
            gap: 20px;
        }

        .available-earnings-summary {
            text-align: center;
            padding: 15px;
            background-color: #e2f0fb;
            border-radius: 8px;
            border: 1px solid #b3dff8;
        }

        .summary-title {
            font-size: 1.1em;
            color: #0056b3;
            margin-bottom: 5px;
        }

        .summary-amount {
            font-size: 2.2em;
            font-weight: bold;
            color: #007bff;
            margin: 0;
        }

        .payout-method-section {
            padding: 20px;
            background-color: #fff;
            border-radius: 8px;
            box-shadow: 0 1px 4px rgba(0,0,0,0.05);
            border: 1px solid #eee;
        }

        .payment-options-group {
            display: flex;
            flex-direction: column;
            gap: 15px;
            margin-top: 15px;
        }

        .payment-option {
            display: flex;
            align-items: center;
            cursor: pointer;
            position: relative;
            padding-left: 30px; /* Space for custom radio button */
            font-size: 1em;
            color: #343a40;
        }

        .payment-option input[type="radio"] {
            position: absolute;
            opacity: 0;
            cursor: pointer;
        }

        .custom-radio {
            position: absolute;
            left: 0;
            height: 20px;
            width: 20px;
            background-color: #eee;
            border-radius: 50%;
            border: 1px solid #ccc;
        }

        .payment-option input[type="radio"]:checked ~ .custom-radio {
            background-color: #007bff;
            border-color: #007bff;
        }

        .custom-radio:after {
            content: "";
            position: absolute;
            display: none;
        }

        .payment-option input[type="radio"]:checked ~ .custom-radio:after {
            display: block;
        }

        .payment-option .custom-radio:after {
            top: 6px;
            left: 6px;
            width: 8px;
            height: 8px;
            border-radius: 50%;
            background: white;
        }

        .bank-dropdown {
            margin-left: 10px;
            padding: 8px 12px;
            border: 1px solid #ced4da;
            border-radius: 5px;
            font-size: 0.95em;
            background-color: #f8f9fa;
        }
        
        .bank-dropdown:focus {
            outline: none;
            border-color: #007bff;
            box-shadow: 0 0 0 0.2rem rgba(0, 123, 255, 0.25);
        }

        .withdraw-button {
            background-color: #007bff;
            color: white;
            padding: 12px 25px;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            font-size: 1.1em;
            font-weight: 600;
            transition: background-color 0.2s ease, transform 0.2s ease, box-shadow 0.2s ease;
            box-shadow: 0 4px 8px rgba(0, 123, 255, 0.2);
            width: 100%; /* Make button full width */
            margin-top: 20px;
        }

        .withdraw-button:hover {
            background-color: #0056b3;
            transform: translateY(-2px);
            box-shadow: 0 6px 12px rgba(0, 123, 255, 0.3);
        }

        .withdraw-button:active {
            transform: translateY(0);
            box-shadow: 0 2px 4px rgba(0, 123, 255, 0.2);
        }

        /* Recent Transactions Table */
        .recent-transactions-section {
            margin-top: 30px;
        }

        .sales-table-wrapper {
            overflow-x: auto;
            width: 100%;
        }

        .sales-table-wrapper table {
            width: 100%;
            border-collapse: collapse;
            min-width: 500px; /* Ensure table is readable on smaller screens */
        }

        .sales-table-wrapper th,
        .sales-table-wrapper td {
            padding: 12px 15px;
            text-align: left;
            border-bottom: 1px solid #e0e0e0;
        }

        .sales-table-wrapper th {
            background-color: #f5f5f5;
            color: #333;
            font-weight: 600;
            text-transform: uppercase;
            font-size: 0.9em;
        }

        .sales-table-wrapper tbody tr:nth-child(even) {
            background-color: #f9f9f9;
        }

        .sales-table-wrapper tbody tr:hover {
            background-color: #f0f0f0;
        }

        .status-tag {
            display: inline-block;
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 0.8em;
            font-weight: bold;
            color: #fff;
            text-align: center;
        }
        .status-tag.complete { background-color: #28a745; } /* Green for complete */
        /* Add other status colors if needed (e.g., pending, cancelled) */

        /* Responsive adjustments */
        @media (max-width: 768px) {
            .info-card {
                flex-basis: calc(50% - 10px); /* Two cards per row */
            }
        }

        @media (max-width: 480px) {
            .info-cards {
                flex-direction: column; /* Stack cards vertically */
                align-items: center;
            }
            .info-card {
                min-width: 90%; /* Almost full width for cards */
            }
            .sales-table-wrapper table {
                min-width: 100%; /* Adjust table for very small screens */
            }
            .sales-table-wrapper th,
            .sales-table-wrapper td {
                padding: 8px 10px;
                font-size: 0.8em;
            }
            .card-value {
                font-size: 1.5em;
            }
            .summary-amount {
                font-size: 1.8em;
            }
            .withdraw-button {
                padding: 10px 20px;
                font-size: 1em;
            }
        }
    </style>
</head>
<body>
<?php include 'SideBar.php'; ?>
<div class="content-wrapper">
    <div class="main-content-card">
        <div class="header-section">
            <div class="header-top-row">
                <h1>Earnings / Payout</h1>
            </div>
            <div><p class="section-subtitle">UTeM Night Market</p></div>

            <?php if (!empty($form_message)): ?>
                <div class="message <?php echo $message_type; ?>">
                    <?php echo $form_message; ?>
                </div>
            <?php endif; ?>

            <div class="section-card">
                <h3 class="section-sub-title">Earning Reports</h3>
                <div class="info-cards">
                    <div class="info-card sales-card">
                        <div class="card-icon-wrapper">
                            <i class="fas fa-hand-holding-dollar"></i>
                        </div>
                        <div class="card-content">
                            <p class="card-title">Sales</p>
                            <p class="card-value">RM <?= number_format($total_sales, 2) ?></p>

                        </div>
                    </div>
                    <div class="info-card commission-card">
                        <div class="card-icon-wrapper">
                            <i class="fas fa-percent"></i>
                        </div>
                        <div class="card-content">
                            <p class="card-title">10% Commission</p>
                            <p class="card-value">RM <?= number_format($commission, 2) ?></p>
                        </div>
                    </div>
                    <div class="info-card net-earnings-card">
                        <div class="card-icon-wrapper">
                            <i class="fas fa-chart-line"></i>
                        </div>
                        <div class="card-content">
                            <p class="card-title">Net Earnings</p>
                            <p class="card-value">RM <?= number_format($net_earnings, 2) ?></p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Available earnings and payout method -->
            <div class="section-card payment-summary-wrapper">
                <div class="available-earnings-summary">
                    <p class="summary-title">Available earnings :</p>
                    <p class="summary-amount">RM <?= number_format($net_earnings, 2) ?></p>
                </div>

                <div class="payout-method-section" id="payoutMethodSection">
                    <h3 class="section-sub-title">Payout method</h3>
                    <div class="payment-options-group">
                        <label class="payment-option">
                            <input type="radio" name="payoutMethod" value="online" id="radioOnline" checked>
                            <span class="custom-radio"></span>
                            <span class="method-text">Online transaction</span>
                            <select class="bank-dropdown" id="bankDropdown">
                                <option value="maybank">MayBank</option>
                                <option value="cimb">CIMB Bank</option>
                                <option value="rhbbank">RHB Bank</option>
                            </select>
                        </label>
                        <label class="payment-option">
                            <input type="radio" name="payoutMethod" value="tng" id="radioTng">
                            <span class="custom-radio"></span>
                            <span class="method-text">Touch 'n Go eWallet(123456789)</span>
                        </label>
                        <label class="payment-option">
                            <input type="radio" name="payoutMethod" value="grabpay" id="radioGrabpay">
                            <span class="custom-radio"></span>
                            <span class="method-text">GrabPay</span>
                        </label>
                    </div>
                </div>
                <button id="withdrawNowBtn" class="withdraw-button full-width-button">Withdraw Now!</button>
            </div>

            <!-- Recent Transactions section removed as per request -->
        </div>
    </div>
</div>

<script>
    document.addEventListener('DOMContentLoaded', function () {
        const withdrawNowBtn = document.getElementById('withdrawNowBtn');
        const radioOnline = document.getElementById('radioOnline');
        const radioTng = document.getElementById('radioTng'); // Added for TNG radio
        const radioGrabpay = document.getElementById('radioGrabpay'); // Added for GrabPay radio
        const bankDropdown = document.getElementById('bankDropdown');

        if (withdrawNowBtn) {
            withdrawNowBtn.addEventListener('click', function () {
                // Check which radio button is selected and perform action
                if (radioOnline.checked) {
                    const selectedBank = bankDropdown.value;
                    let bankUrl = '';
                    switch (selectedBank) {
                        case 'maybank':
                            bankUrl = 'https://www.maybank2u.com.my/';
                            break;
                        case 'cimb':
                            bankUrl = 'https://www.cimbclicks.com.my/';
                            break;
                        case 'rhbbank':
                            bankUrl = 'https://onlinebanking.rhbgroup.com/my/login/';
                            break;
                        default:
                            console.log('No bank selected or unsupported bank for online transaction.');
                            alert('Please select a bank for online transaction.'); // User-friendly alert
                            return; // Stop function execution
                    }
                    if (bankUrl) {
                        window.open(bankUrl, '_blank'); // Open in new tab
                    }
                } else if (radioTng.checked) {
                    window.open('https://www.tngdigital.com.my/', '_blank'); // Open in new tab
                } else if (radioGrabpay.checked) {
                    window.open('https://www.grab.com/my/pay/', '_blank'); // Open in new tab
                } else {
                    console.log('No payout method selected.');
                    alert('Please select a payout method.'); // User-friendly alert
                }
            });
        }
    });
</script>
</body>
</html>
