<?php
// Customer/customerprofile.php

// Start the session to access user ID and other session variables
session_start();



// Include database connection. Adjust path as necessary.
// Assuming db_connect.php is in 'backend' folder, which is two levels up from 'Customer'
// It's crucial that db_connect.php establishes a connection and assigns it to $conn,
// and potentially throws an exception on failure for robust error handling.
try {
    // The "Fatal error: Failed opening required..." indicates that PHP could not find
    // the 'db_connect.php' file at the specified path.
    // Ensure that 'db_connect.php' exists in 'C:\xampp\htdocs\testing\backend\'
    // and that 'customerprofile.php' is in 'C:\xampp\htdocs\testing\Frontend\Customer\'
    // The relative path '../../backend/db_connect.php' is correct for this structure.
    require_once '../../backend/db_connect.php'; 

    // Explicitly check if the connection object ($conn) was created successfully.
    // If db_connect.php has issues or doesn't define $conn, this check catches it.
    if (!isset($conn) || $conn->connect_error) {
        throw new Exception("Database connection object (\$conn) not set or connection failed after require_once: " . ($conn->connect_error ?? 'Unknown connection error in db_connect.php'));
    }
} catch (Exception $e) {
    error_log("Critical DB Connection Error: " . $e->getMessage());
    echo "<div style='background-color:#f8d7da;color:#721c24;padding:15px;border-radius:5px;border:1px solid #f5c6cb;'>";
    echo "<strong>Critical Error:</strong> Could not connect to the database. Please check your 'db_connect.php' file and database server status.";
    echo "<br>Details: " . htmlspecialchars($e->getMessage());
    echo "</div>";
    // It's important to stop execution if the database connection fails,
    // as the rest of the page relies on it.
    exit(); 
}

$customer_info = []; // Initialize empty array for customer info
$message = ''; // To store success or error messages
$message_type = ''; // 'success' or 'error'

// IMPORTANT SECURITY CHECK: Verify if the user is logged in and is a customer
if (!isset($_SESSION['user_id']) || !isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'customer') {
    // If not logged in or not a customer, redirect to login page
    header('Location: ../login.html'); // Redirect to login page outside Customer folder
    exit();
}

$user_id = $_SESSION['user_id']; // Get user_id from session

try {
    // Handle form submission for profile update first
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        // Sanitize and get input data
        $new_name = trim($_POST['name'] ?? '');
        $new_email = trim($_POST['email'] ?? '');
        $new_phone = trim($_POST['phone'] ?? '');
        // $new_address = trim($_POST['address'] ?? ''); // Removed: Address update logic simplified
        // $new_payment_method = trim($_POST['paymentMethod'] ?? ''); // Removed: paymentMethod not in User/Customer profile

        // Basic server-side validation
        if (empty($new_name) || empty($new_email) || empty($new_phone)) { // Removed address and paymentMethod from required fields
            $message = "Name, Email, and Phone Number are required."; // Updated message
            $message_type = 'error';
        } else if (!filter_var($new_email, FILTER_VALIDATE_EMAIL)) {
            $message = "Invalid email format.";
            $message_type = 'error';
        } else {
            // Update the User table (only name, email, phone_number, as per schema)
            $update_user_sql = "UPDATE User 
                           SET name = ?, email = ?, phone_number = ? 
                           WHERE user_id = ?"; // Removed payment_method

            $stmt_update_user = $conn->prepare($update_user_sql);
            if ($stmt_update_user === false) {
                error_log("Update User prepare failed: " . $conn->error);
                throw new Exception("Failed to prepare update statement for user: " . $conn->error);
            }
            $stmt_update_user->bind_param("sssi", $new_name, $new_email, $new_phone, $user_id); // Removed 's' for payment_method

            $user_updated = $stmt_update_user->execute();
            if (!$user_updated) {
                error_log("Update User execute failed: " . $stmt_update_user->error);
                throw new Exception("Failed to execute update statement for user: " . $stmt_update_user->error);
            }
            $stmt_update_user->close();

            // Removed address update logic for now.
            // Address update would require fetching customer's address_id,
            // then either updating the existing Address record or inserting a new one
            // and linking it to the customer. This is more complex given single textarea.
            
            // Re-fetch customer info to ensure display is updated after POST
            // This will be done by the main fetch logic below.
            
            $message = "Profile updated successfully!";
            $message_type = 'success';
        }
    }

    // Fetch customer details from the database (always fetch fresh data after potential update)
    // FIX: Corrected SQL JOINs and removed payment_method as it's not in User/Customer table directly.
    $fetch_sql = "SELECT 
                    u.user_id, 
                    u.name, 
                    u.email, 
                    u.phone_number, 
                    u.role,
                    u.profile_picture_url, 
                    a.address_line,
                    a.city,
                    a.state,
                    a.postal_code
                  FROM User u
                  JOIN Customer c ON u.user_id = c.user_id  -- Corrected join: User to Customer
                  LEFT JOIN Address a ON c.address_id = a.address_id -- Corrected join: Customer to Address
                  WHERE u.user_id = ?";
    
    $stmt_fetch = $conn->prepare($fetch_sql);
    if ($stmt_fetch === false) {
        // Log and show error for prepare statement failure
        error_log("Fetch User prepare failed: " . $conn->error);
        throw new Exception("Failed to prepare fetch statement for user: " . $conn->error);
    }
    $stmt_fetch->bind_param("i", $user_id);
    $stmt_fetch->execute();
    $result_fetch = $stmt_fetch->get_result();

    if ($result_fetch->num_rows === 1) {
        $customer_info = $result_fetch->fetch_assoc();
        // Path adjustment for profile picture URL, assuming it's relative
        if (!empty($customer_info['profile_picture_url']) && !filter_var($customer_info['profile_picture_url'], FILTER_VALIDATE_URL)) {
            $customer_info['profile_picture_url'] = '../Assets/' . $customer_info['profile_picture_url'];
        } else if (empty($customer_info['profile_picture_url'])) {
            // Default placeholder if no URL is set
            $customer_info['profile_picture_url'] = 'https://placehold.co/80x80/dc3545/FFFFFF?text=' . 
                                                        (empty($customer_info['name']) ? 'C' : strtoupper(substr($customer_info['name'], 0, 1)));
        }
        // Combine address parts for display if they are separate columns
        $customer_info['full_address'] = implode(', ', array_filter([
            $customer_info['address_line'], 
            $customer_info['city'], 
            $customer_info['state'], 
            $customer_info['postal_code']
        ]));

        // Fallbacks for display in case database fields are truly null but session has data
        // These are mostly safeguards if DB returns NULL for some columns.
        $customer_info['name'] = $customer_info['name'] ?? $_SESSION['user_name'] ?? '';
        $customer_info['email'] = $customer_info['email'] ?? $_SESSION['user_email'] ?? '';
        $customer_info['phone_number'] = $customer_info['phone_number'] ?? ''; 
        // $customer_info['payment_method'] = $customer_info['payment_method'] ?? ''; // Removed
        $customer_info['role'] = $customer_info['role'] ?? $_SESSION['user_role'] ?? ''; 

    } else {
        // This 'else' block will execute if $result_fetch->num_rows is 0.
        // It means no user was found with the given $user_id in the database.
        $message = "User data not found in the database for ID: " . htmlspecialchars($user_id) . ". Please ensure a customer record exists for this user ID and it's linked correctly in the 'Customer' and 'Address' tables.";
        $message_type = 'error';
    }
    $stmt_fetch->close();

} catch (Exception $e) {
    error_log("Error in customerprofile.php: " . $e->getMessage());
    $message = "An error occurred while loading or updating your profile: " . htmlspecialchars($e->getMessage()) . ". Please try again.";
    $message_type = 'error';
} finally {
    // Ensure the connection is closed even if errors occur
    if (isset($conn) && $conn) {
        $conn->close();
    }
}


?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Customer Profile</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        /* Global box-sizing for consistent layout */
        html {
            box-sizing: border-box;
        }
        *, *::before, *::after {
            box-sizing: inherit;
        }

        /* General Body and Layout */
        body {
            font-family: 'Inter', sans-serif; /* Ensures Inter font is applied globally */
            margin: 0;
            background-color: #f0f2f5; /* Light grey background for the entire page */
            display: flex; /* Enables flexbox for the body to arrange sidebar and main content */
            min-height: 100vh; /* Ensures body takes full viewport height */
            width: 100%; /* Ensure body takes full width */
            overflow-x: hidden; /* Prevent horizontal scroll */
        }

        /* --- Main Content Area (Common to pages using this navigation) --- */
        /* This is where the profile content will be displayed, alongside the sidebar */
        .main-content {
            flex-grow: 1; /* Allows main content to fill remaining space */
            padding: 32px; /* Consistent padding with rider profile's main content */
            min-width: 0; /* Prevents content shrinking issues in some flexbox contexts */
            overflow-y: auto; /* Enable scrolling for content if it overflows */
            display: flex; /* Use flexbox for layout */
            flex-direction: column; /* Stack content vertically */
            justify-content: flex-start; /* Aligns content to the top */
            align-items: center; /* Center the profile content horizontally within main-content */
        }

        /* Message Box Styles for success/error messages */
        .message-box {
            padding: 10px 15px;
            margin-bottom: 15px;
            border-radius: 4px;
            font-size: 0.95em;
            border: 1px solid transparent;
            width: 100%; /* Ensure it spans the width of its parent container */
            max-width: 900px; /* Consistent with the wider profile-page */
            box-sizing: border-box;
        }

        .message-box.success {
            background-color: #d4edda;
            color: #155724;
            border-color: #c3e6cb;
        }

        .message-box.error {
            background-color: #f8d7da;
            color: #721c24;
            border-color: #f5c6fb;
        }

        /* Profile Page specific container styles */
        .profile-page {
            width: 100%; /* Take full width up to max-width */
            max-width: 900px; /* Set max-width for the profile page content */
            background-color: #fff; /* White background for page content */
            border-radius: 8px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.05); /* Subtle shadow for the container */
            padding: 20px; /* Internal padding for content within the profile card */
            box-sizing: border-box; /* Include padding in width calculation */
        }

        /* Header for the profile section */
        .profile-page .page-header {
            margin-bottom: 10px; /* Consistent with rider profile */
            padding-bottom: 10px; /* Adds a line under the header */
            border-bottom: 1px solid #eee;
        }

        .profile-page .page-header h1 {
            color: #333;
            font-size: 1.50rem; /* Consistent with rider profile's header font size */
            font-weight: 600;
            margin: 0;
        }

        /* Overall container for profile details (cards) */
        .profile-details {
            display: flex;
            flex-direction: column;
            gap: 15px; /* Consistent spacing between detail cards */
            margin-top: 20px; /* Space between header and first detail card */
        }

        /* Individual detail cards */
        .detail-card {
            background-color: #fff;
            padding: 20px;
            border-radius: 8px;
            box-shadow: 0 1px 4px rgba(0, 0, 0, 0.05);
            border: 1px solid #eee;
        }

        /* Styling for the first detail card (avatar and user info) */
        .detail-card:first-child {
            display: flex;
            align-items: center;
            padding: 15px; /* Consistent padding for the first card */
            flex-wrap: wrap; /* Allows content to wrap on smaller screens */
            justify-content: flex-start; /* Aligns content to the start */
            text-align: left; /* Ensures text alignment is left */
        }

        /* User avatar styling */
        .avatar {
            width: 80px; /* Consistent size with rider profile */
            height: 80px; /* Consistent size with rider profile */
            border-radius: 50%;
            background-color: #ddd;
            overflow: hidden;
            margin-right: 15px; /* Consistent spacing with rider profile */
            display: flex;
            justify-content: center;
            align-items: center;
            font-size: 32px; /* Consistent font size for placeholder text */
            color: #666;
            flex-shrink: 0; /* Prevents avatar from shrinking */
            border: 2px solid #f0f0f0; /* Subtle border for the avatar */
        }

        .avatar img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        /* User information section (name and tag) */
        .user-info {
            display: flex;
            flex-direction: column;
            justify-content: center;
            flex-grow: 1; /* Allows user info to take available space */
        }

        .user-name {
            font-size: 1.5em; /* Consistent font size with rider profile */
            font-weight: bold;
            color: #333;
            margin-bottom: 5px;
            margin-top: 0;
        }

        /* Profile tag (e.g., "Customer" or "Rider") styling */
        .profile-tag { /* Renamed from .customer-tag to a more general .profile-tag */
            background-color: #dc3545; /* Changed to red to match rider profile's visual style */
            color: #fff;
            padding: 5px 10px; /* Consistent padding with rider profile */
            border-radius: 4px; /* Consistent border-radius with rider profile */
            font-size: 0.9em;
            display: inline-block;
            font-weight: 500;
        }

        /* Form group (label + input/select/textarea) styling */
        .form-group {
            margin-bottom: 15px; /* Consistent spacing for form groups */
        }

        .form-group:last-of-type {
            margin-bottom: 0; /* No bottom margin for the last form group */
        }

        .form-group label {
            display: block;
            margin-bottom: 5px; /* Consistent spacing for labels */
            font-weight: bold;
            color: #555;
            font-size: 0.95em; /* Consistent font size for labels */
        }

        /* Styling for all input, select, and textarea elements */
        .form-group input,
        .form-group select,
        .form-group textarea {
            width: 100%; /* Occupy full width of their parent */
            padding: 10px; /* Consistent padding for inputs */
            border: 1px solid #ccc;
            border-radius: 5px; /* Consistent border-radius for inputs */
            font-size: 1.05em; /* Consistent font size for inputs */
            box-sizing: border-box; /* Ensures padding doesn't increase element width */
            transition: border-color 0.2s ease, box-shadow 0.2s ease; /* Smooth transitions for focus states */
        }

        .form-group input:focus,
        .form-group select:focus,
        .form-group textarea:focus {
            outline: none;
            border-color: #007bff; /* Blue border on focus */
            box-shadow: 0 0 0 0.2rem rgba(0, 123, 255, 0.25); /* Blue shadow on focus */
        }

        /* Styling for read-only input fields */
        .form-group input:read-only {
            background-color: #f7f7f7; /* Lighter background for read-only fields */
            cursor: not-allowed; /* Indicates non-editable field */
            border-color: #e0e0e0; /* Lighter border for read-only fields */
        }

        /* Update Profile button styling */
        .update-button {
            background-color: #007bff; /* Blue background */
            color: #fff; /* White text */
            border: none;
            padding: 10px 20px; /* Consistent padding with rider profile */
            border-radius: 4px; /* Consistent border-radius with rider profile */
            cursor: pointer;
            font-size: 1.1em; /* Consistent font size with rider profile */
            font-weight: 500;
            transition: background-color 0.3s ease, transform 0.2s ease; /* Smooth hover effects */
            width: fit-content; /* Button width adjusts to content */
            margin-top: 20px;
            align-self: flex-start; /* Aligns button to the left within the flex container */
            box-shadow: 0 2px 5px rgba(0, 123, 255, 0.2); /* Subtle shadow for the button */
        }

        .update-button:hover {
            background-color: #0056b3; /* Darker blue on hover */
            transform: translateY(-1px); /* Slight lift effect on hover */
        }

        /* Responsive adjustments for various screen sizes */
        @media (min-width: 1200px) {
            /* If you want to limit it on very large screens, you could add max-width here, e.g.: */
            /* .profile-page { max-width: 900px; } */
        }

        @media (max-width: 768px) {
            body {
                flex-direction: column; /* Stack sidebar and main content on smaller screens */
            }

            .main-content {
                padding: 15px; /* Adjust padding for smaller screens */
            }

            .profile-page {
                padding: 15px; /* Adjust internal padding for smaller screens */
            }

            .detail-card:first-child {
                flex-direction: column; /* Stack avatar and user info vertically */
                align-items: center; /* Center items when stacked */
                text-align: center; /* Center text when stacked */
                justify-content: center;
            }

            .avatar {
                margin-right: 0; /* Remove right margin when stacked */
                margin-bottom: 15px; /* Add bottom margin for spacing when stacked */
            }
        }

        @media (max-width: 480px) {
            .profile-page .page-header h1 {
                font-size: 1.3rem; /* Slightly smaller header for very small screens */
            }

            .profile-details .detail-card {
                padding: 15px; /* Reduce card padding for very small screens */
            }

            .profile-details .form-group label {
                font-size: 0.9em; /* Smaller label font size */
            }

            .profile-details .form-group input,
            .form-group select,
            .form-group textarea {
                font-size: 0.95em; /* Smaller input font size */
                padding: 8px; /* Smaller input padding */
            }

            .profile-details .update-button {
                padding: 10px 20px; /* Smaller button padding */
                font-size: 1em; /* Smaller button font size */
            }
        }
    </style>
</head>
<body>
    <?php
    // Include the shared customer navigation bar
    // This will provide the sidebar and general body/html styles
    include 'customernavbar.php';
    ?>

    <div class="main-content">
        <div class="profile-page">
            <div class="page-header">
                <h1>Profile</h1>
            </div>

            <?php
            // Display messages if any
            if ($message): ?>
                <div class="message-box <?php echo $message_type; ?>">
                    <?php echo htmlspecialchars($message); ?>
                </div>
            <?php endif; ?>

            <form method="POST" action="customerprofile.php" class="profile-details">
                <div class="detail-card">
                    <div class="avatar">
                        <img src="<?php echo htmlspecialchars($customer_info['profile_picture_url'] ?? ''); ?>" alt="Customer Avatar" onerror="this.onerror=null;this.src='https://placehold.co/80x80/dc3545/FFFFFF?text=<?php echo empty($customer_info['name']) ? 'C' : strtoupper(substr($customer_info['name'], 0, 1) ?? 'U'); ?>';">
                    </div>
                    <div class="user-info">
                        <h2 class="user-name"><?php echo htmlspecialchars($customer_info['name'] ?? 'N/A'); ?></h2>
                        <span class="profile-tag"><?php echo htmlspecialchars(ucfirst($customer_info['role'] ?? 'Guest')); ?></span>
                    </div>
                </div>

                <div class="detail-card">
                    <div class="form-group">
                        <label for="name">Name</label>
                        <input type="text" id="name" name="name" value="<?php echo htmlspecialchars($customer_info['name'] ?? ''); ?>" required>
                    </div>
                    <div class="form-group">
                        <label for="email">Email</label>
                        <input type="email" id="email" name="email" value="<?php echo htmlspecialchars($customer_info['email'] ?? ''); ?>" required>
                    </div>
                    <div class="form-group">
                        <label for="phone">Phone Number</label>
                        <input type="tel" id="phone" name="phone" value="<?php echo htmlspecialchars($customer_info['phone_number'] ?? ''); ?>" required>
                    </div>
                    <div class="form-group">
                        <label for="role">Role</label>
                        <!-- Role is typically read-only for users -->
                        <input type="text" id="role" value="<?php echo htmlspecialchars(ucfirst($customer_info['role'] ?? '')); ?>" readonly>
                    </div>
                    <div class="form-group">
                        <label for="address">Address</label>
                        <!-- Address is displayed but not directly editable in this simplified form -->
                        <textarea id="address" name="address" rows="3" readonly><?php echo htmlspecialchars($customer_info['full_address'] ?? ''); ?></textarea>
                    </div>
                    <!-- Payment Method field removed as per schema not being a direct profile attribute -->
                    <!-- 
                    <div class="form-group">
                        <label for="paymentMethod">Payment Method</label>
                        <select id="paymentMethod" name="paymentMethod" required>
                            <option value="">Select Payment Method</option>
                            <option value="e-wallet" <?php echo (($customer_info['payment_method'] ?? '') == 'e-wallet') ? 'selected' : ''; ?>>E-wallet</option>
                            <option value="cod" <?php echo (($customer_info['payment_method'] ?? '') == 'cod') ? 'selected' : ''; ?>>COD (Cash on Delivery)</option>
                        </select>
                    </div>
                    -->
                </div>

                <button type="submit" class="update-button">Update Profile</button>
            </form>
        </div>
    </div>
</body>
</html>
