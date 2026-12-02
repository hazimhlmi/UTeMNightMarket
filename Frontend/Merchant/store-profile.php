<?php
session_start(); // Start a session to manage user login state
// Ensure db_connect.php is included only once and critically for database operations.
// It's assumed db_connect.php establishes a $conn (MySQLi) connection.
require_once '../../backend/db_connect.php';
// Include your existing sidebar. Its content is not modified here.
include 'SideBar.php';

// Initialize variables to prevent undefined variable errors
$store_data = []; // Will hold the fetched store data
$form_message = ""; // To display success or error messages

try {
    // Explicitly check if the connection object ($conn) was created successfully by db_connect.php.
    if (!isset($conn) || $conn->connect_error) {
        throw new Exception("Database connection object (\$conn) not set or connection failed: " . ($conn->connect_error ?? 'Unknown connection error from db_connect.php'));
    }
} catch (Exception $e) {
    // Log the critical error for server-side debugging
    error_log("Critical DB Connection Error in store-profile.php: " . $e->getMessage());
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

// --- Handle Form Submission (Update Store Profile) ---
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    // Sanitize and get form inputs
    $store_name = htmlspecialchars($_POST['storeName'] ?? '');
    $store_description = htmlspecialchars($_POST['storeDescription'] ?? '');
    $contact_number = htmlspecialchars($_POST['contactNumber'] ?? '');
    $store_email = htmlspecialchars($_POST['storeEmail'] ?? '');
    $store_address = htmlspecialchars($_POST['storeAddress'] ?? ''); // This will be from the dropdown
    // Removed operation_days, opening_time, closing_time as these fields are no longer in the form

    // No longer need to fetch or initialize $new_banner_url as banner upload is removed

    // --- File Upload Handling for Store Banner --- (REMOVED THIS ENTIRE BLOCK)


    // Start a transaction for atomicity
    $conn->begin_transaction();
    $update_success = true; // Flag to track overall update status

    try {
        // Fetch current merchant_id and address_id for the logged-in user
        // This is done again to ensure we have the latest address_id, especially if it was just inserted
        $current_merchant_info = [];
        if ($stmt = $conn->prepare("SELECT merchant_id, address_id FROM Merchants WHERE user_id = ?")) {
            $stmt->bind_param("i", $user_id);
            $stmt->execute();
            $result = $stmt->get_result();
            if ($result->num_rows > 0) {
                $current_merchant_info = $result->fetch_assoc();
            } else {
                throw new Exception("Merchant not found for update (re-check after form submission).");
            }
            $stmt->close();
        } else {
            throw new Exception("Failed to prepare statement for re-fetching merchant info: " . $conn->error);
        }

        $merchant_id = $current_merchant_info['merchant_id'];
        $address_id = $current_merchant_info['address_id'];

        // 1. Update User table (for contact number and email associated with the merchant's user account)
        if ($stmt = $conn->prepare("UPDATE User SET phone_number = ?, email = ? WHERE user_id = ?")) {
            $stmt->bind_param("ssi", $contact_number, $store_email, $user_id);
            if (!$stmt->execute()) {
                $update_success = false;
                error_log("User update failed in store_profile.php: " . $stmt->error);
            }
            $stmt->close();
        } else {
            $update_success = false;
            error_log("User update prepare failed in store_profile.php: " . $conn->error);
        }

        // 2. Update Merchants table
        // Removed image_url, opening_time, closing_time, day_of_week from update query
        $update_merchant_sql = "UPDATE Merchants SET store_name = ?, description = ?";
        $update_merchant_sql .= " WHERE merchant_id = ?";

        if ($stmt = $conn->prepare($update_merchant_sql)) {
            // Updated bind_param for the modified query
            $stmt->bind_param("ssi", $store_name, $store_description, $merchant_id);
            
            if (!$stmt->execute()) {
                $update_success = false;
                error_log("Merchant update failed in store_profile.php: " . $stmt->error);
            }
            $stmt->close();
        } else {
            $update_success = false;
            error_log("Merchant update prepare failed in store_profile.php: " . $conn->error);
        }

        // 3. Update Address table
        if ($update_success) {
            if ($address_id) { // If an address_id already exists, update it
                if ($stmt = $conn->prepare("UPDATE Address SET address_line = ? WHERE address_id = ?")) {
                    $stmt->bind_param("si", $store_address, $address_id);
                    if (!$stmt->execute()) {
                        $update_success = false;
                        error_log("Address update failed in store_profile.php: " . $stmt->error);
                    }
                    $stmt->close();
                } else {
                    $update_success = false;
                    error_log("Address update prepare failed in store_profile.php: " . $conn->error);
                }
            } else { // If no address_id, insert new address and link to merchant
                if ($stmt = $conn->prepare("INSERT INTO Address (address_line, city, state, postal_code) VALUES (?, '', '', '')")) { // Assuming city, state, postal_code are not managed here
                    $stmt->bind_param("s", $store_address);
                    if ($stmt->execute()) {
                        $new_address_id = $conn->insert_id;
                        $stmt->close();

                        // Link new address_id to the merchant
                        if ($stmt_update_merchant_address = $conn->prepare("UPDATE Merchants SET address_id = ? WHERE merchant_id = ?")) {
                            $stmt_update_merchant_address->bind_param("ii", $new_address_id, $merchant_id);
                            if (!$stmt_update_merchant_address->execute()) {
                                $update_success = false;
                                error_log("Failed to link new address to merchant in store_profile.php: " . $stmt_update_merchant_address->error);
                            }
                            $stmt_update_merchant_address->close();
                        } else {
                            $update_success = false;
                            error_log("Prepare failed for linking new address to merchant in store_profile.php: " . $conn->error);
                        }
                    } else {
                        $update_success = false;
                        error_log("New address insert failed in store_profile.php: " . $stmt->error);
                    }
                } else {
                    $update_success = false;
                    error_log("New address insert prepare failed in store_profile.php: " . $conn->error);
                }
            }
        }


        if ($update_success) {
            $conn->commit();
            $form_message .= "Store profile updated successfully!";
            // Redirect to prevent form resubmission and display updated values
            header("Location: store_profile.php?status=success");
            exit();
        } else {
            $conn->rollback();
            // If form_message was already set by other error, keep it.
            // Otherwise, set a generic update error message.
            if (empty($form_message)) {
                $form_message .= "Error updating store profile: " . ($conn->error ?? 'Transaction rolled back.');
            }
        }

    } catch (Exception $e) {
        $conn->rollback();
        $form_message .= "An unexpected error occurred during update: " . $e->getMessage();
        error_log("Unexpected error during store profile update transaction: " . $e->getMessage());
    }
}

// --- Fetch Store Data for Display (always runs, for initial load or after update) ---
// This query joins User, Merchants, and Address tables
// Removed m.image_url, m.opening_time, m.closing_time, m.day_of_week from SELECT
$sql_fetch_store_data = "
    SELECT
        u.phone_number, u.email,
        m.store_name, m.description,
        a.address_line, a.address_id -- Get address_id to use in update logic
    FROM User u
    JOIN Merchants m ON u.user_id = m.user_id
    LEFT JOIN Address a ON m.address_id = a.address_id
    WHERE u.user_id = ? AND u.role = 'merchant';
";

if ($stmt = $conn->prepare($sql_fetch_store_data)) {
    $stmt->bind_param("i", $user_id); // Use $user_id from session
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows > 0) {
        $store_data = $result->fetch_assoc();
    } else {
        $form_message = "Error: Store profile not found for this user.";
        error_log("Store profile not found for user_id: " . $user_id . " during fetch for display.");
    }
    $stmt->close();
} else {
    $form_message = "Database query preparation failed for fetching data for display: " . $conn->error;
    error_log("DB Prepare Error (Fetch for Display): " . $conn->error);
}

// Display messages after potential redirect (from GET parameters)
if (isset($_GET['status'])) {
    if ($_GET['status'] == 'success') {
        $form_message = "Store profile updated successfully!";
    } else if ($_GET['status'] == 'error') {
        $form_message = "Error updating store profile. Please try again.";
    }
}

$conn->close(); // Close the database connection
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <title>Merchant Store Profile</title>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
</head>
<body>
    <?php // The SideBar.php content would be rendered here ?>
    <div class="content-wrapper">
        <div class="main-content-card">
            <div class="header-section">
                <div class="header-top-row">
                    <h1>Store Profile</h1>
                </div>
                <div><p class="section-subtitle">UTeM Night Market</p></div>
            

            <?php if (!empty($form_message)): ?>
                <div class="message <?php echo (strpos($form_message, 'success') !== false) ? 'success-message' : 'error-message'; ?>">
                    <?php echo $form_message; ?>
                </div>
            <?php endif; ?>

            <!-- Removed enctype="multipart/form-data" as there are no file uploads anymore -->
            <form class="profile-form" method="POST" action="store_profile.php">
                <div class="section-card">
                    <h3 class="section-sub-title">Overview</h3>
                    
                    <div class="form-row">
                        <label for="storeName">Store Name</label>
                        <input type="text" id="storeName" name="storeName" value="<?php echo htmlspecialchars($store_data['store_name'] ?? ''); ?>" required>
                    </div>
                    <div class="form-row">
                        <label for="storeDescription">Store Description</label>
                        <textarea id="storeDescription" name="storeDescription"><?php echo htmlspecialchars($store_data['description'] ?? ''); ?></textarea>
                    </div>
                    <div class="form-row">
                        <label for="contactNumber">Contact Number</label>
                        <input type="text" id="contactNumber" name="contactNumber" value="<?php echo htmlspecialchars($store_data['phone_number'] ?? ''); ?>" required>
                    </div>
                    <div class="form-row">
                        <label for="storeEmail">Store Email</label>
                        <input type="email" id="storeEmail" name="storeEmail" value="<?php echo htmlspecialchars($store_data['email'] ?? ''); ?>" required>
                    </div>
                    <div class="form-row">
                        <label for="storeAddress">Store Address</label>
                        <select id="storeAddress" name="storeAddress" required>
                            <option value="">Select Address</option>
                            <option value="Sasana Niaga" <?php echo (isset($store_data['address_line']) && $store_data['address_line'] == 'Sasana Niaga') ? 'selected' : ''; ?>>Sasana Niaga</option>
                            <option value="Parking Satria" <?php echo (isset($store_data['address_line']) && $store_data['address_line'] == 'Parking Satria') ? 'selected' : ''; ?>>Parking Satria</option>
                            <option value="Sasana Niaga & Parking Satria" <?php echo (isset($store_data['address_line']) && $store_data['address_line'] == 'Sasana Niaga & Parking Satria') ? 'selected' : ''; ?>>Sasana Niaga & Parking Satria</option>
                        </select>
                    </div>
                    
                    <!-- Removed Store Banner section -->
                </div>

                <!-- Removed Operation Hours section -->
                
                <div class="button-row">
                    <button type="submit" class="submit-btn-profile">Save Changes</button>
                </div>
            </form>
        </div>
    </div>
</div>
</div>

<!-- Removed JavaScript related to storeBanner as the element is no longer present -->
</body>
</html>
