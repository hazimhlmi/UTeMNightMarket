<?php
session_start(); // Start session to access user_id

include 'db_connect.php'; // Include your database connection file (assuming it's in the same directory)
include 'navbar.php';     // Include the navigation bar (assuming it's in the same directory)

// Initialize variables
$current_user_id = null;
$current_rider_id = null;
$rider_info = [];
$message = '';
$message_type = '';

// Define upload directory
// IMPORTANT: Make sure this directory exists and your web server has write permissions to it!
$upload_dir = '../../Assets/uploads/profile_pictures/';
if (!is_dir($upload_dir)) {
    mkdir($upload_dir, 0755, true); // Create directory if it doesn't exist
}

// Check if user is logged in via session
if (isset($_SESSION['user_id'])) {
    $current_user_id = intval($_SESSION['user_id']);
} else {
    $message = "Please log in to view your profile.";
    $message_type = 'error';
    // REMOVE THIS LINE IN PRODUCTION IF USERS MUST LOG IN:
    $current_user_id = 4; // Example hardcoded user_id for testing
}

// --- Handle Form Submission for Profile Update ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $current_user_id !== null) {
    // Check if it's a general profile update (distinguished by the hidden 'update_profile' field)
    if (isset($_POST['update_profile'])) {
        $new_name = trim($_POST['name'] ?? '');
        $new_phone = trim($_POST['phone'] ?? '');
        $new_plate_number = trim($_POST['plateNumber'] ?? '');
        $new_driving_license = trim($_POST['drivingLicense'] ?? '');
        $new_vehicle_type = trim($_POST['vehicleType'] ?? '');

        // Server-side validation
        if (empty($new_name) || empty($new_phone) || empty($new_vehicle_type)) {
            $message = "Name, Phone Number, and Vehicle Type are required.";
            $message_type = 'error';
        } elseif (!preg_match('/^[0-9]{10,11}$/', $new_phone)) {
            $message = "Invalid phone number format. Please enter 10 or 11 digits.";
            $message_type = 'error';
        } else {
            // Validation for driving_license and plate_number based on vehicle type
            if (($new_vehicle_type === 'Motorcycle' || $new_vehicle_type === 'Car' || $new_vehicle_type === 'Van') && (empty($new_driving_license) || empty($new_plate_number))) {
                $message = 'Driving License and Vehicle Number Plate are required for ' . $new_vehicle_type . '.';
                $message_type = 'error';
            } else { // Proceed with DB update only if all validation passes
                try {
                    $stmt_get_rider_id = $pdo->prepare("SELECT rider_id FROM Riders WHERE user_id = :user_id");
                    $stmt_get_rider_id->execute(['user_id' => $current_user_id]);
                    $rider_row = $stmt_get_rider_id->fetch(PDO::FETCH_ASSOC);

                    if ($rider_row) {
                        $current_rider_id = $rider_row['rider_id'];

                        $pdo->beginTransaction();

                        // Update User table (name and phone_number only)
                        $stmt_user = $pdo->prepare("UPDATE User SET name = :name, phone_number = :phone_number WHERE user_id = :user_id AND role = 'rider'");
                        $stmt_user->execute([
                            'name' => $new_name,
                            'phone_number' => $new_phone,
                            'user_id' => $current_user_id
                        ]);

                        // Determine values for driving_license and vehicle_number_plate based on vehicle type
                        $final_driving_license = ($new_vehicle_type === 'Walk' || $new_vehicle_type === 'Bicycle') ? NULL : $new_driving_license;
                        $final_plate_number = ($new_vehicle_type === 'Walk' || $new_vehicle_type === 'Bicycle') ? NULL : $new_plate_number;

                        // Update Riders table (driving_license, vehicle_type, vehicle_number_plate)
                        $stmt_rider = $pdo->prepare("
                            UPDATE Riders
                            SET
                                driving_license = :driving_license,
                                vehicle_type = :vehicle_type,
                                vehicle_number_plate = :vehicle_number_plate
                            WHERE rider_id = :rider_id AND user_id = :user_id
                        ");
                        $stmt_rider->execute([
                            'driving_license' => $final_driving_license,
                            'vehicle_type' => $new_vehicle_type,
                            'vehicle_number_plate' => $final_plate_number,
                            'rider_id' => $current_rider_id,
                            'user_id' => $current_user_id
                        ]);

                        $pdo->commit();
                        $message = "Profile updated successfully!";
                        $message_type = 'success';

                    } else {
                        $message = "Rider profile not found for the current user. Cannot update.";
                        $message_type = 'error';
                    }

                } catch (PDOException $e) {
                    $pdo->rollBack();
                    error_log("Profile update error: " . $e->getMessage());
                    $message = "Database Error: " . $e->getMessage();
                    $message_type = 'error';
                }
            }
        }
    } elseif (isset($_FILES['profile_picture']) && $current_user_id !== null) { // Handle profile picture upload (triggered by JS fetch)
        $file = $_FILES['profile_picture'];

        // Basic file validation
        $allowed_types = ['image/jpeg', 'image/png', 'image/gif'];
        $max_size = 20 * 1024 * 1024; // 5 MB

        if ($file['error'] !== UPLOAD_ERR_OK) {
            $message = "File upload error: " . $file['error'];
            $message_type = 'error';
        } elseif (!in_array($file['type'], $allowed_types)) {
            $message = "Invalid file type. Only JPG, PNG, and GIF are allowed.";
            $message_type = 'error';
        } elseif ($file['size'] > $max_size) {
            $message = "File size exceeds the limit of 5MB.";
            $message_type = 'error';
        } else {
            // Generate a unique file name
            $file_extension = pathinfo($file['name'], PATHINFO_EXTENSION);
            $new_file_name = uniqid('profile_') . '.' . $file_extension;
            $destination = $upload_dir . $new_file_name;

            if (move_uploaded_file($file['tmp_name'], $destination)) {
                try {
                    // Update the profile_picture_url in the User table
                    $stmt_update_pic = $pdo->prepare("UPDATE User SET profile_picture_url = :url WHERE user_id = :user_id");
                    $stmt_update_pic->execute([
                        'url' => $destination,
                        'user_id' => $current_user_id
                    ]);
                    $message = "Profile picture updated successfully!";
                    $message_type = 'success';
                } catch (PDOException $e) {
                    error_log("Profile picture update error: " . $e->getMessage());
                    $message = "Database Error updating profile picture: " . $e->getMessage();
                    $message_type = 'error';
                    // Delete the uploaded file if DB update fails
                    if (file_exists($destination)) {
                        unlink($destination);
                    }
                }
            } else {
                $message = "Failed to move uploaded file.";
                $message_type = 'error';
            }
        }
    }
}

// --- Fetch Current Rider Info for Display (runs on initial load and after POST) ---
if ($current_user_id !== null) {
    try {
        $stmt = $pdo->prepare("
            SELECT
                U.name,
                U.email,
                U.phone_number,
                U.profile_picture_url,
                R.driving_license,
                R.vehicle_type,
                R.vehicle_number_plate,
                R.availability_status
            FROM User U
            JOIN Riders R ON U.user_id = R.user_id
            WHERE U.user_id = :user_id AND U.role = 'rider'
        ");
        $stmt->execute(['user_id' => $current_user_id]);
        $rider_info = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$rider_info) {
            $message = "Rider profile not found for this user. Please ensure you are logged in as a rider and your profile is complete.";
            $message_type = 'error';
            $rider_info = [
                'name' => '', 'email' => '', 'phone_number' => '', 'profile_picture_url' => '',
                'driving_license' => '', 'vehicle_type' => '', 'vehicle_number_plate' => '', 'availability_status' => ''
            ];
        } else {
            if ($current_rider_id === null) {
                $stmt_get_rider_id_again = $pdo->prepare("SELECT rider_id FROM Riders WHERE user_id = :user_id");
                $stmt_get_rider_id_again->execute(['user_id' => $current_user_id]);
                $temp_rider_id_row = $stmt_get_rider_id_again->fetch(PDO::FETCH_ASSOC);
                $current_rider_id = $temp_rider_id_row['rider_id'];
            }
        }

    } catch (PDOException $e) {
        error_log("Error fetching rider profile: " . $e->getMessage());
        $message = "Error loading profile data. Please try again later. Database Error: " . $e->getMessage();
        $message_type = 'error';
        $rider_info = [
            'name' => '', 'email' => '', 'phone_number' => '', 'profile_picture_url' => '',
            'driving_license' => '', 'vehicle_type' => '', 'vehicle_number_plate' => '', 'availability_status' => ''
        ];
    }
} else {
    $message = "User ID not available. Please log in.";
    $message_type = 'error';
    $rider_info = [
        'name' => '', 'email' => '', 'phone_number' => '', 'profile_picture_url' => '',
        'driving_license' => '', 'vehicle_type' => '', 'vehicle_number_plate' => '', 'availability_status' => ''
    ];
}

// Prepare profile picture source based on fetched data
$profile_pic_src = 'https://via.placeholder.com/100/007bff/FFFFFF?text=' .
                   (empty($rider_info['name']) ? 'U' : strtoupper(substr($rider_info['name'], 0, 1)));
// Ensure the path is not empty and the file actually exists on the server
if (!empty($rider_info['profile_picture_url']) && file_exists($rider_info['profile_picture_url'])) {
    $profile_pic_src = htmlspecialchars($rider_info['profile_picture_url']);
}

// Vehicle types for the dropdown
$vehicle_types = ['Walk', 'Motorcycle', 'Bicycle', 'Car', 'Van'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="style.css">
    <title>Rider Profile</title>
    <style>

       /* Your original CSS starts here */


        .profile-page {
            width: 100%;
            box-sizing: border-box;
        }

        .page-header {
            margin-bottom: 10px;
        }

        .page-header h1 {
            color: #333;
            font-size: 1.50rem;
            font-weight: 600;
            margin: 0;
        }

        .profile-details {
            display: flex;
            flex-direction: column;
            gap: 15px;
        }

        .detail-card {
            background-color: #fff;
            padding: 20px;
            border-radius: 8px;
            box-shadow: 0 1px 4px rgba(0, 0, 0, 0.05);
            border: 1px solid #eee;
        }


        .avatar {
            width: 80px;
            height: 80px;
            border-radius: 50%;
            background-color: #ddd;
            overflow: hidden;
            margin-right: 15px;
            display: flex;
            justify-content: center;
            align-items: center;
            font-size: 32px;
            color: #666;
            flex-shrink: 0;
            /* Added for clickable behavior */
            cursor: pointer;
            position: relative; /* Needed if you want to add an overlay icon later without modifying CSS */
        }

        .avatar img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .user-info {
            display: flex;
            flex-direction: column;
            justify-content: center;
        }

        .user-name {
            font-size: 1.5em;
            font-weight: bold;
            color: #333;
            margin-bottom: 5px;
            margin-top: 0;
        }

        .rider-tag {
            background-color: #dc3545;
            color: #fff;
            padding: 5px 10px;
            border-radius: 4px;
            font-size: 0.9em;
            display: inline-block;
        }

        .detail-card:first-child {
            display: flex;
            align-items: center;
            padding: 15px;
        }

        .detail-card .form-group {
            margin-bottom: 15px;
        }

        .detail-card .form-group:last-of-type {
            margin-bottom: 0;
        }

        .detail-card .form-group label {
            display: block;
            margin-bottom: 5px;
            font-weight: bold;
            color: #555;
            font-size: 0.95em;
        }

        .detail-card .form-group input,
        .detail-card .form-group select {
            width: calc(100% - 16px);
            padding: 8px;
            border: 1px solid #ccc;
            border-radius: 4px;
            font-size: 1em;
            box-sizing: border-box;
        }

        .detail-card .form-group input:focus,
        .detail-card .form-group select:focus {
            outline: none;
            border-color: #007bff;
            box-shadow: 0 0 0 0.2rem rgba(0, 123, 255, 0.25);
        }

        .detail-card .form-group input:read-only {
            background-color: #f7f7f7;
            cursor: not-allowed;
            border-color: #e0e0e0;
        }

        /* Update Button */
        .update-button {
            background-color: #007bff;
            color: #fff;
            border: none;
            padding: 10px 20px;
            border-radius: 4px;
            cursor: pointer;
            font-size: 1.1em;
            transition: background-color 0.3s ease;
            width: fit-content;
            margin-top: 20px;
            align-self: flex-start;
        }

        .update-button:hover {
            background-color: #0056b3;
        }
        /* Message Box styles */
        .message-box {
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
            font-size: 0.95em;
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

        /* ONLY added style to hide the file input */
        #profilePictureInput {
            display: none;
        }
        /* Your original CSS ends here */
    </style>
</head>
<body>
    <div class="main-content">
        <div class="profile-page">
            <div class="page-header">
                <h1>Profile</h1>
            </div>

            <?php if ($message): ?>
                <div class="message-box <?php echo $message_type; ?>">
                    <?php echo htmlspecialchars($message); ?>
                </div>
            <?php endif; ?>

            <form method="POST" action="<?php echo htmlspecialchars($_SERVER['PHP_SELF']); ?>" class="profile-details" enctype="multipart/form-data">
                <input type="hidden" name="update_profile" value="1">

                <div class="detail-card">
                    <div class="avatar" id="avatarContainer">
                        <img id="profileImagePreview" src="<?php echo $profile_pic_src; ?>" alt="Profile Picture">
                    </div>
                    <input type="file" id="profilePictureInput" name="profile_picture" accept="image/jpeg, image/png, image/gif">

                    <div class="user-info">
                        <h2 class="user-name"><?php echo htmlspecialchars($rider_info['name'] ?? 'Guest Rider'); ?></h2>
                        <span class="rider-tag">Rider</span>
                    </div>
                </div>

                <div class="detail-card">
                    <div class="form-group">
                        <label for="rider_id">Rider ID</label>
                        <input type="text" id="rider_id" name="rider_id" 
        value="<?php echo htmlspecialchars($current_rider_id ?? ''); ?>" 
        readonly>
                    </div>
                    <div class="form-group">
                        <label for="name">Name</label>
                        <input type="text" id="name" name="name" value="<?php echo htmlspecialchars($rider_info['name'] ?? ''); ?>" required>
                    </div>
                    <div class="form-group">
                        <label for="email">Email</label>
                        <input type="email" id="email" name="email" value="<?php echo htmlspecialchars($rider_info['email'] ?? ''); ?>" readonly>
                    </div>
                    <div class="form-group">
                        <label for="phone">Phone Number</label>
                        <input type="tel" id="phone" name="phone" value="<?php echo htmlspecialchars($rider_info['phone_number'] ?? ''); ?>" required>
                    </div>
                    <div class="form-group">
                        <label for="role">Role</label>
                        <input type="text" id="role" value="Rider" class="read-only-input" readonly>
                    </div>
                </div>

                <div class="detail-card">
                    <div class="form-group">
                        <label for="plateNumber">Plate Number</label>
                        <input type="text" id="plateNumber" name="plateNumber" value="<?php echo htmlspecialchars($rider_info['vehicle_number_plate'] ?? ''); ?>" placeholder="e.g. ABC 1234">
                    </div>
                    <div class="form-group">
                        <label for="drivingLicense">Driving License</label>
                        <input type="text" id="drivingLicense" name="drivingLicense" value="<?php echo htmlspecialchars($rider_info['driving_license'] ?? ''); ?>" placeholder="e.g. B123456789">
                    </div>
                    <div class="form-group">
                        <label for="vehicleType">Vehicle Type</label>
                        <select id="vehicleType" name="vehicleType" required>
                            <option value="">Select Vehicle Type</option>
                            <?php
                            foreach ($vehicle_types as $type) {
                                $selected = (isset($rider_info['vehicle_type']) && strtolower($rider_info['vehicle_type']) === strtolower($type)) ? 'selected' : '';
                                echo '<option value="' . htmlspecialchars($type) . '" ' . $selected . '>' . htmlspecialchars($type) . '</option>';
                            }
                            ?>
                        </select>
                    </div>
                </div>

                <button type="submit" class="update-button">Update Profile</button>
            </form>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const avatarContainer = document.getElementById('avatarContainer');
            const profilePictureInput = document.getElementById('profilePictureInput');
            const profileImagePreview = document.getElementById('profileImagePreview');

            // Trigger file input when avatar is clicked
            if (avatarContainer && profilePictureInput) {
                avatarContainer.addEventListener('click', function() {
                    profilePictureInput.click();
                });
            }

            // Handle file selection and preview, then automatically upload
            if (profilePictureInput && profileImagePreview) {
                profilePictureInput.addEventListener('change', function() {
                    const file = this.files[0];
                    if (file) {
                        const reader = new FileReader();
                        reader.onload = function(e) {
                            profileImagePreview.src = e.target.result;

                            // Automatically submit the file for upload via fetch
                            const formData = new FormData();
                            formData.append('profile_picture', file);

                            fetch(window.location.href, { // Send to the current page
                                method: 'POST',
                                body: formData
                            })
                            .then(response => response.text()) // Get response as text (for debugging)
                            .then(data => {
                                // Reload the page to reflect the new image and any success/error messages
                                console.log('Upload response:', data); // Log response for debugging
                                window.location.reload();
                            })
                            .catch(error => {
                                console.error('Error uploading profile picture:', error);
                            });
                        };
                        reader.readAsDataURL(file);
                    }
                });
            }

            // Ensure plateNumber and drivingLicense are required based on vehicleType
            const vehicleTypeSelect = document.getElementById('vehicleType');
            const plateNumberInput = document.getElementById('plateNumber');
            const drivingLicenseInput = document.getElementById('drivingLicense');

            function toggleVehicleInputs() {
                const selectedType = vehicleTypeSelect.value;
                // 'Van' is included here for requiring license/plate, mirroring PHP validation
                const requiresLicenseAndPlate = (selectedType === 'Motorcycle' || selectedType === 'Car' || selectedType === 'Van');

                plateNumberInput.required = requiresLicenseAndPlate;
                drivingLicenseInput.required = requiresLicenseAndPlate;

                // Clear values if no longer required to prevent sending old data
                if (!requiresLicenseAndPlate) {
                    plateNumberInput.value = '';
                    drivingLicenseInput.value = '';
                }
            }

            // Initial call to set correct state on page load
            if (vehicleTypeSelect) {
                toggleVehicleInputs();
                // Add event listener for changes
                vehicleTypeSelect.addEventListener('change', toggleVehicleInputs);
            }
        });
    </script>
</body>
</html>