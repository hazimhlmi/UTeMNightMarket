<?php
session_start(); // Start a session to manage user login state

// Ensure db_connect.php is included only once and critically for database operations.
// It's assumed db_connect.php establishes a $conn (MySQLi) connection.
require_once '../../backend/db_connect.php';

// Include your existing sidebar. Its content is not modified here.
include 'SideBar.php';

// Initialize variables to prevent undefined variable errors
$merchant_data = [];
$form_message = ""; // To display success or error messages

// Define upload directory relative to the project root, for database storage
$db_profile_pic_upload_path_prefix = 'uploads/profile_pictures/'; // Path stored in DB for profile pic

// Actual file system path
$filesystem_profile_pic_upload_dir = '../../Assets/' . $db_profile_pic_upload_path_prefix;

// Ensure upload directories exist
if (!is_dir($filesystem_profile_pic_upload_dir)) {
    mkdir($filesystem_profile_pic_upload_dir, 0755, true);
}

try {
    // Explicitly check if the connection object ($conn) was created successfully by db_connect.php.
    if (!isset($conn) || $conn->connect_error) {
        throw new Exception("Database connection object (\$conn) not set or connection failed: " . ($conn->connect_error ?? 'Unknown connection error from db_connect.php'));
    }
} catch (Exception $e) {
    // Log the critical error for server-side debugging
    error_log("Critical DB Connection Error in profile.php: " . $e->getMessage());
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

// --- Handle Form Submission (Profile Picture or General Profile Update) ---
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $update_success = true; // Flag to track overall update status

    // --- Handle Profile Picture Upload (Click on User Profile Image) ---
    if (isset($_FILES['profile_picture']) && $_FILES['profile_picture']['error'] === UPLOAD_ERR_OK) {
        $file_tmp_name = $_FILES['profile_picture']['tmp_name'];
        $file_name = $_FILES['profile_picture']['name'];
        $file_size = $_FILES['profile_picture']['size'];
        $file_ext = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));

        $allowed_extensions = ['jpg', 'jpeg', 'png', 'gif'];
        $max_file_size = 20 * 1024 * 1024; // 5 MB

        if (in_array($file_ext, $allowed_extensions) && $file_size <= $max_file_size) {
            $unique_file_name = uniqid('profile_', true) . '.' . $file_ext;
            $destination_filesystem = $filesystem_profile_pic_upload_dir . $unique_file_name;
            $new_profile_picture_url_db = $db_profile_pic_upload_path_prefix . $unique_file_name;
            
            if (move_uploaded_file($file_tmp_name, $destination_filesystem)) {
                if ($stmt = $conn->prepare("UPDATE User SET profile_picture_url = ? WHERE user_id = ?")) {
                    $stmt->bind_param("si", $new_profile_picture_url_db, $user_id);
                    if (!$stmt->execute()) {
                        $update_success = false;
                        error_log("User profile picture update failed: " . $stmt->error);
                        $form_message = "Failed to update profile picture in database.";
                    }
                    $stmt->close();
                } else {
                    $update_success = false;
                    error_log("User profile picture update prepare failed: " . $conn->error);
                    $form_message = "Database error during profile picture update preparation.";
                }
            } else {
                $update_success = false;
                $form_message = "Error moving uploaded profile picture file.";
                error_log("Error moving uploaded profile picture for user_id: " . $user_id);
            }
        } else {
            $update_success = false;
            $form_message = "Invalid profile picture file type or size. Allowed: JPG, PNG, GIF (max 5MB).";
            error_log("Invalid profile picture upload for user_id: " . $user_id . " - Type: " . $_FILES['profile_picture']['type'] . ", Size: " . $file_size);
        }
        // Redirect immediately after handling the image upload
        header("Location: " . $_SERVER['PHP_SELF'] . "?status=" . ($update_success ? "success" : "error") . "&message=" . urlencode($form_message));
        exit();
    }

    // --- Handle General Form Submission (If not an image upload) ---
    // Sanitize and get form inputs
    $name = htmlspecialchars($_POST['name'] ?? '');
    $phone_number = htmlspecialchars($_POST['phone'] ?? '');
    $email = htmlspecialchars($_POST['email'] ?? '');
    $address_line = htmlspecialchars($_POST['address'] ?? ''); // This will be the selected address option
    $store_name = htmlspecialchars($_POST['store_name'] ?? '');
    $description = htmlspecialchars($_POST['description'] ?? '');
    $opening_time = htmlspecialchars($_POST['opening_time'] ?? '');
    $closing_time = htmlspecialchars($_POST['closing_time'] ?? '');
    $day_of_week = htmlspecialchars($_POST['day_of_week'] ?? '');
    // payment_method_pref is read-only, so no need to fetch from POST unless it was dynamic

    // Start a transaction for atomicity
    $conn->begin_transaction();
    $update_success = true; // Flag to track overall update status

    try {
        // --- Fetch current address_id before updates for linking ---
        $current_address_id = null;
        if ($stmt = $conn->prepare("
            SELECT a.address_id
            FROM Merchants m
            LEFT JOIN Address a ON m.address_id = a.address_id
            WHERE m.user_id = ?
        ")) {
            $stmt->bind_param("i", $user_id);
            $stmt->execute();
            $result = $stmt->get_result();
            if ($result->num_rows > 0) {
                $current_data = $result->fetch_assoc();
                $current_address_id = $current_data['address_id'];
            }
            $stmt->close();
        } else {
            throw new Exception("Database query preparation failed for fetching current address_id: " . $conn->error);
        }

        // Update User table
        if ($update_success) {
            if ($stmt = $conn->prepare("UPDATE User SET name = ?, email = ?, phone_number = ? WHERE user_id = ?")) {
                $stmt->bind_param("sssi", $name, $email, $phone_number, $user_id);
                if (!$stmt->execute()) {
                    $update_success = false;
                    error_log("User update failed: " . $stmt->error);
                    $form_message = "Failed to update user information.";
                }
                $stmt->close();
            } else {
                $update_success = false;
                error_log("User update prepare failed: " . $conn->error);
                $form_message = "Database error during user update preparation.";
            }
        }

        // Update Merchants table (excluding image_url as it's not needed now)
        if ($update_success) {
            if ($stmt = $conn->prepare("
                UPDATE Merchants
                SET store_name = ?, description = ?, opening_time = ?, closing_time = ?, day_of_week = ?
                WHERE user_id = ?
            ")) {
                $stmt->bind_param("sssssi", $store_name, $description, $opening_time, $closing_time, $day_of_week, $user_id);
                if (!$stmt->execute()) {
                    $update_success = false;
                    error_log("Merchant update failed: " . $stmt->error);
                    $form_message = "Failed to update merchant details.";
                }
                $stmt->close();
            } else {
                $update_success = false;
                error_log("Merchant update prepare failed: " . $conn->error);
                $form_message = "Database error during merchant update preparation.";
            }
        }

        // Update Address table logic: Link the selected fixed address
        $selected_address_id = null;
        
                        $address_row = $result->fetch_assoc();
                        $selected_address_id = $address_row['address_id'];
                   

        // Update the Merchants table with the correct address_id
        if ($update_success) {
            // Using NULL if no address is selected (if address_id column in Merchants allows NULL)
            if ($selected_address_id === null) {
                // Need to use call_user_func_array for binding NULL properly if using strict types in MySQLi bind_param
                // Or simply change the type in bind_param to 'i' and let MySQL handle NULL for int columns
                if ($stmt = $conn->prepare("UPDATE Merchants SET address_id = ? WHERE user_id = ?")) {
                    $stmt->bind_param("ii", $selected_address_id, $user_id); // 'i' works for NULL in MySQLi if column is nullable
                    if (!$stmt->execute()) {
                        $update_success = false;
                        error_log("Failed to unlink address from merchant: " . $stmt->error);
                        $form_message = "Failed to update merchant's address link (unlinking issue).";
                    }
                    $stmt->close();
                } else {
                    $update_success = false;
                    error_log("Prepare failed for unlinking address from merchant: " . $conn->error);
                    $form_message = "Database error during address unlinking preparation.";
                }
            } else {
                if ($stmt = $conn->prepare("UPDATE Merchants SET address_id = ? WHERE user_id = ?")) {
                    $stmt->bind_param("ii", $selected_address_id, $user_id);
                    if (!$stmt->execute()) {
                        $update_success = false;
                        error_log("Failed to link address to merchant: " . $stmt->error);
                        $form_message = "Failed to update merchant's address link.";
                    }
                    $stmt->close();
                } else {
                    $update_success = false;
                    error_log("Prepare failed for linking address to merchant: " . $conn->error);
                    $form_message = "Database error during address linking preparation.";
                }
            }
        }

        if ($update_success) {
            $conn->commit();
            // Redirect with success status to prevent form resubmission on refresh
            header("Location: " . $_SERVER['PHP_SELF'] . "?status=success");
            exit();
        } else {
            $conn->rollback();
            // If form_message was not set by a specific error, set a generic one
            if (empty($form_message)) {
                $form_message = "Error updating profile. Please try again. Transaction rolled back.";
            }
            header("Location: " . $_SERVER['PHP_SELF'] . "?status=error" . "&message=" . urlencode($form_message));
            exit();
        }

    } catch (Exception $e) {
        $conn->rollback();
        $form_message = "An unexpected error occurred during profile update: " . $e->getMessage();
        error_log("Unexpected error during profile update transaction for user_id " . $user_id . ": " . $e->getMessage());
        header("Location: " . $_SERVER['PHP_SELF'] . "?status=error" . "&message=" . urlencode($form_message));
        exit();
    }
}

// --- Fetch Merchant Data for Display (Initial load or after redirect) ---
// This section will run on initial page load and after a redirect to display current data.
if ($stmt = $conn->prepare("
    SELECT
        u.name, u.email, u.phone_number, u.role, u.profile_picture_url,
        m.store_name, m.description, m.opening_time, m.closing_time, m.day_of_week,
        a.address_line, a.address_id
    FROM User u
    JOIN Merchants m ON u.user_id = m.user_id
    LEFT JOIN Address a ON m.address_id = a.address_id
    WHERE u.user_id = ? AND u.role = 'merchant'
")) {
    $stmt->bind_param("i", $user_id); // Use $user_id from session
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows > 0) {
        $merchant_data = $result->fetch_assoc();
    } else {
        // This case should ideally not be reached if the initial check was good,
        // but it's a fallback if data disappeared or role changed.
        $form_message = "Error: Merchant profile data not found after refresh.";
        error_log("Merchant profile data vanished or changed role after refresh for user_id: " . $user_id);
    }
    $stmt->close();
} else {
    // This error indicates a serious problem with the SELECT query itself
    $form_message = "Database query preparation failed for fetching display data: " . $conn->error;
    error_log("DB Prepare Error (Display Fetch): " . $conn->error);
}

// Display messages passed via GET parameters after a redirect
if (isset($_GET['status'])) {
    if ($_GET['status'] == 'success') {
        $form_message = $_GET['message'] ?? "Profile updated successfully!";
    } else if ($_GET['status'] == 'error') {
        $form_message = $_GET['message'] ?? "Error updating profile. Please try again.";
    }
}

$conn->close(); // Close the database connection
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Merchant Profile</title>
    <link rel="stylesheet" href="style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        /* Basic styling for messages */
        .message {
            padding: 10px;
            margin-bottom: 20px;
            border-radius: 5px;
            text-align: center;
        }
        .success-message {
            background-color: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }
        .error-message {
            background-color: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }
        /* Styles for profile picture container */
        .profile-image-container {
            position: relative;
            width: 100px; /* Adjust as needed */
            height: 100px; /* Adjust as needed */
            border-radius: 50%;
            overflow: hidden;
            margin: 0 auto 10px; /* Center and add some bottom margin */
            cursor: pointer; /* Indicate it's clickable */
            display: block; /* Ensures margin auto works */
            border: 2px solid #eee; /* Optional: subtle border */
            box-shadow: 0 2px 5px rgba(0,0,0,0.1); /* Optional: subtle shadow */
        }
        .profile-image-container img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: block; /* Remove extra space below image */
        }
        /* Hide the actual file input */
        #profile_picture {
            display: none;
        }

        /* Optional: Styles for the "Change Picture" labels to look like buttons */
        .upload-button-label {
            display: inline-block;
            padding: 8px 15px;
            background-color: #007bff;
            color: white;
            border-radius: 5px;
            cursor: pointer;
            font-size: 0.9em;
            margin-top: 10px;
            text-align: center;
            transition: background-color 0.3s ease;
        }
        .upload-button-label:hover {
            background-color: #0056b3;
        }
    </style>
</head>
<body>
    <?php // The SideBar.php content would be rendered here ?>

    <div class="content-wrapper">
        <div class="main-content-card">
            <div class="header-section">
                <div class="header-top-row">
                    <h1>Profile</h1>
                </div>
                <div><p class="section-subtitle">UTeM Night Market</p></div>

                <div class="merchant-profile-details">
                    <label for="profile_picture" class="profile-image-container">
                        <img src="<?php echo htmlspecialchars($merchant_data['profile_picture_url'] ? '../../Assets/' . $merchant_data['profile_picture_url'] : '../../Assets/image0.png'); ?>" alt="User Profile" class="profile-image-large" />
                    </label>
                    <input type="file" id="profile_picture" name="profile_picture" accept="image/jpeg, image/png, image/gif" />

                    <div class="user-details-centered">
                        <div class="user-name-large"><?php echo htmlspecialchars($merchant_data['name'] ?? 'N/A'); ?></div>
                        <div class="user-type-centered"><?php echo htmlspecialchars($merchant_data['role'] ?? 'User'); ?></div>
                    </div>
                </div>

                <?php if (!empty($form_message)): ?>
                    <div class="message <?php echo (strpos($form_message, 'success') !== false) ? 'success-message' : 'error-message'; ?>">
                        <?php echo $form_message; ?>
                    </div>
                <?php endif; ?>

                <form class="profile-form" method="POST" action="profile.php" enctype="multipart/form-data">
                    <div class="form-row">
                        <label for="name">Name</label>
                        <input type="text" id="name" name="name" placeholder="Enter your name" value="<?php echo htmlspecialchars($merchant_data['name'] ?? ''); ?>" required />
                    </div>

                    <div class="form-row">
                        <label for="phone">Phone Number</label>
                        <input type="tel" id="phone" name="phone" placeholder="e.g., +6012-3456789" value="<?php echo htmlspecialchars($merchant_data['phone_number'] ?? ''); ?>" required />
                    </div>

                    <div class="form-row">
                        <label for="email">Email</label>
                        <input type="email" id="email" name="email" placeholder="your@email.com" value="<?php echo htmlspecialchars($merchant_data['email'] ?? ''); ?>" required />
                    </div>

                    <div class="form-row">
                        <label for="role">Role</label>
                        <input type="text" id="role" name="role" value="<?php echo htmlspecialchars($merchant_data['role'] ?? ''); ?>" readonly />
                    </div>

                    <div class="form-row">
                        <label for="store_name">Store Name</label>
                        <input type="text" id="store_name" name="store_name" placeholder="Your Store Name" value="<?php echo htmlspecialchars($merchant_data['store_name'] ?? ''); ?>" required />
                    </div>

                    <div class="form-row">
                        <label for="description">Description</label>
                        <textarea id="description" name="description" placeholder="Describe your store/cuisine"><?php echo htmlspecialchars($merchant_data['description'] ?? ''); ?></textarea>
                    </div>

                    <div class="form-row">
                        <label for="opening_time">Opening Time</label>
                        <input type="time" id="opening_time" name="opening_time" value="<?php echo htmlspecialchars($merchant_data['opening_time'] ?? ''); ?>" />
                    </div>

                    <div class="form-row">
                        <label for="closing_time">Closing Time</label>
                        <input type="time" id="closing_time" name="closing_time" value="<?php echo htmlspecialchars($merchant_data['closing_time'] ?? ''); ?>" />
                    </div>

                    <div class="form-row">
                        <label for="day_of_week">Day(s) of Week Open</label>
                        <select id="day_of_week" name="day_of_week">
                            <option value="Wednesday" <?php echo (isset($merchant_data['day_of_week']) && $merchant_data['day_of_week'] == 'Wednesday') ? 'selected' : ''; ?>>Wednesday</option>
                            </select>
                    </div>

                    <div class="form-row">
                        <label for="payment">Payment Method (Settlement Pref.)</label>
                        <input type="text" id="payment" name="payment_method_pref" value="COD" readonly />
                    </div>

                    <div class="form-row">
                        <label for="address">Address</label>
                        <select id="address" name="address" required>
                            <option value="">Select Address</option>
                            <option value="Sasana Niaga" <?php echo (isset($merchant_data['address_line']) && $merchant_data['address_line'] == 'Sasana Niaga') ? 'selected' : ''; ?>>Sasana Niaga</option>
                            <option value="Parking Satria" <?php echo (isset($merchant_data['address_line']) && $merchant_data['address_line'] == 'Parking Satria') ? 'selected' : ''; ?>>Parking Satria</option>
                            <option value="Sasana Niaga & Parking Satria" <?php echo (isset($merchant_data['address_line']) && $merchant_data['address_line'] == 'Sasana Niaga & Parking Satria') ? 'selected' : ''; ?>>Sasana Niaga & Parking Satria</option>
                        </select>
                    </div>

                    <div class="form-row button-row">
                        <button type="submit" class="submit-btn-profile">Update Profile</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const profilePictureInput = document.getElementById('profile_picture');
            const profileImagePreview = document.querySelector('.merchant-profile-details .profile-image-large'); // Specific selector

            // Function to handle image upload via fetch
            function uploadImage(fileInput, imageType) {
                const file = fileInput.files[0];
                if (file) {
                    const formData = new FormData();
                    formData.append(imageType, file); // 'profile_picture'

                    fetch(window.location.href, {
                        method: 'POST',
                        body: formData
                    })
                    .then(response => {
                        if (!response.ok) {
                            throw new Error('Network response was not ok for ' + imageType);
                        }
                        return response.text(); // Or response.json() if your PHP returns JSON
                    })
                    .then(data => {
                        console.log('Upload response for ' + imageType + ':', data);
                        // Reload the page to reflect the new image and messages
                        window.location.reload();
                    })
                    .catch(error => {
                        console.error('Error uploading ' + imageType + ':', error);
                        alert('Failed to upload ' + imageType.replace('_', ' ') + '. Please try again.');
                    });
                }
            }

            // Profile Picture: Client-side preview and auto-upload
            if (profilePictureInput && profileImagePreview) {
                profilePictureInput.addEventListener('change', function(event) {
                    const file = event.target.files[0];
                    if (file) {
                        const reader = new FileReader();
                        reader.onload = function(e) {
                            profileImagePreview.src = e.target.result; // Instant preview
                        };
                        reader.readAsDataURL(file);

                        // Trigger auto-upload
                        uploadImage(this, 'profile_picture');
                    }
                });
            }
        });
    </script>
</body>
</html>