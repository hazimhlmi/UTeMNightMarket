<?php
session_start(); // Start session to access user_id

include 'db_connect.php'; // Include your database connection file
include 'navbar.php';     // Include the navigation bar

// --- User ID Handling ---
// Get user_id from session (preferred) or GET parameter (for direct testing/admin use)
$current_user_id = isset($_SESSION['user_id']) ? intval($_SESSION['user_id']) : (isset($_GET['user_id']) ? intval($_GET['user_id']) : null);

$rider_info = null;
$error_message = '';
$success_message = '';

// Redirect if no user_id is available
if (!$current_user_id) {
    // In a real application, you might redirect to a login page or an error page.
    // For now, setting an error message and preventing further execution.
    $error_message = "User ID not provided. Please log in or access this page correctly.";
} else {
    // --- Handle Form Submission for Profile Update ---
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $ownerName = filter_input(INPUT_POST, 'ownerName', FILTER_SANITIZE_STRING);
        $phoneNumber = filter_input(INPUT_POST, 'phoneNumber', FILTER_SANITIZE_STRING);
        $vehicleType = filter_input(INPUT_POST, 'vehicleType', FILTER_SANITIZE_STRING);
        $drivingLicense = filter_input(INPUT_POST, 'drivingLicense', FILTER_SANITIZE_STRING);
        $numberPlate = filter_input(INPUT_POST, 'numberPlate', FILTER_SANITIZE_STRING);

        // Server-side validation
        if (empty($ownerName) || empty($phoneNumber) || empty($vehicleType)) {
            $error_message = 'Please fill in all required fields.';
        } elseif (!preg_match('/^[0-9]{10,11}$/', $phoneNumber)) {
            $error_message = 'Invalid phone number format. Please enter 10 or 11 digits.';
        } elseif (($vehicleType === 'motorcycle' || $vehicleType === 'car') && (empty($drivingLicense) || empty($numberPlate))) {
            $error_message = 'Driving License and Vehicle Number Plate are required for ' . $vehicleType . '.';
        } else {
            try {
                $pdo->beginTransaction();

                // Update User table
                $stmtUser = $pdo->prepare("UPDATE User SET name = :name, phone_number = :phone_number WHERE user_id = :user_id AND role = 'rider'");
                $stmtUser->execute([
                    'name' => $ownerName,
                    'phone_number' => $phoneNumber,
                    'user_id' => $current_user_id
                ]);

                // Update Riders table
                // Set driving_license and vehicle_number_plate to NULL if vehicleType is 'walk'
                $finalDrivingLicense = ($vehicleType === 'walk') ? NULL : $drivingLicense;
                $finalNumberPlate = ($vehicleType === 'walk') ? NULL : $numberPlate;

                $stmtRider = $pdo->prepare("
                    UPDATE Riders 
                    SET 
                        vehicle_type = :vehicle_type, 
                        driving_license = :driving_license, 
                        vehicle_number_plate = :vehicle_number_plate
                    WHERE user_id = :user_id
                ");
                $stmtRider->execute([
                    'vehicle_type' => $vehicleType,
                    'driving_license' => $finalDrivingLicense,
                    'vehicle_number_plate' => $finalNumberPlate,
                    'user_id' => $current_user_id
                ]);

                $pdo->commit();
                $success_message = 'Profile updated successfully!';
                // After successful update, re-fetch data to display the latest info
                // This ensures the form fields show the updated data
                $_SESSION['profile_update_success'] = $success_message;
                header('Location: rider_profile.php'); // Redirect back to profile page
                exit();

            } catch (PDOException $e) {
                $pdo->rollBack();
                error_log("Error updating rider profile: " . $e->getMessage());
                $error_message = "A database error occurred during update: " . $e->getMessage();
            }
        }
    }

    // --- Fetch Current Rider Info for Form Pre-filling ---
    // This runs on initial page load AND after a failed POST request
    try {
        $stmt = $pdo->prepare("
            SELECT
                U.name,
                U.email,
                U.phone_number,
                R.vehicle_type,
                R.driving_license,
                R.vehicle_number_plate
            FROM User U
            JOIN Riders R ON U.user_id = R.user_id
            WHERE U.user_id = :user_id AND U.role = 'rider'
        ");
        $stmt->execute(['user_id' => $current_user_id]);
        $rider_info = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$rider_info) {
            $error_message = "Rider profile not found for this user.";
        }

    } catch (PDOException $e) {
        error_log("Error fetching rider profile for edit: " . $e->getMessage());
        $error_message = "A database error occurred while loading profile data.";
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Rider Profile</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <link rel="stylesheet" href="style.css"> <!-- Reusing the general style.css -->
    <style>
        /* Reusing and adapting styles from rider-info.html and profile.css */
        .wrapper {
            background-color: #ffffff;
            border-radius: 12px;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06);
            padding: 30px;
            max-width: 700px;
            margin: 30px auto;
            display: flex;
            flex-direction: column;
            gap: 15px;
            color: #333; /* Ensure text is readable */
        }

        .wrapper h2 {
            font-size: 2em;
            color: #2c3e50;
            margin-bottom: 20px;
            text-align: center;
        }

        .input-field {
            position: relative;
            margin-bottom: 25px; /* More space between fields */
        }

        .input-field label {
            position: absolute;
            top: -12px; /* Always float labels for pre-filled forms */
            left: 0;
            font-size: 0.9em;
            color: #666;
            background-color: #ffffff; /* Background for the label when floated */
            padding: 0 5px;
            pointer-events: none;
            transition: all 0.2s ease;
            transform: translateY(0); /* Remove transform from rider-info.html */
            z-index: 1; /* Ensure label is above input */
        }

        .input-field input,
        .input-field select {
            width: 100%;
            padding: 10px 10px;
            border: 1px solid #ccc;
            border-radius: 6px;
            font-size: 1em;
            color: #333;
            background-color: #f9f9f9;
            outline: none;
            transition: border-color 0.2s ease, box-shadow 0.2s ease;
            -webkit-appearance: none; /* For select consistency */
            -moz-appearance: none;
            appearance: none;
        }

        .input-field input:focus,
        .input-field select:focus {
            border-color: #3498db;
            box-shadow: 0 0 0 2px rgba(52, 152, 219, 0.2);
        }

        /* Style for select dropdown arrow */
        .input-field.select-field::after {
            content: "\f078"; /* Font Awesome chevron-down icon */
            font-family: 'Font Awesome 6 Free';
            font-weight: 900; /* For solid icon */
            position: absolute;
            right: 15px;
            top: 50%;
            transform: translateY(-50%);
            color: #888;
            pointer-events: none;
            z-index: 2; /* Ensure arrow is above input but below label */
            font-size: 0.8em;
        }

        .conditional-field {
            display: none; /* Hidden by default */
        }

        .profile-actions-buttons {
            display: flex;
            justify-content: flex-end; /* Align buttons to the right */
            gap: 10px;
            margin-top: 20px;
        }

        .profile-actions-buttons button,
        .profile-actions-buttons a {
            padding: 10px 20px;
            border-radius: 8px;
            font-weight: 500;
            text-decoration: none;
            cursor: pointer;
            transition: background-color 0.2s ease, border-color 0.2s ease, color 0.2s ease;
            font-size: 1em;
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }

        .profile-actions-buttons .save-btn {
            background-color: #28a745; /* Green */
            color: white;
            border: 1px solid #28a745;
        }

        .profile-actions-buttons .save-btn:hover {
            background-color: #218838;
            border-color: #1e7e34;
        }

        .profile-actions-buttons .cancel-btn {
            background-color: #f0f2f5;
            color: #333;
            border: 1px solid #ddd;
        }

        .profile-actions-buttons .cancel-btn:hover {
            background-color: #e2e6ea;
            border-color: #d1d5db;
        }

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
    </style>
</head>
<body class="flex-body">
    <main class="main-content">
        <header class="header">
            <div class="header-left">
                <h2 class="header-title">Edit Rider Profile</h2>
            </div>
        </header>

        <section class="wrapper">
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

            <?php if ($rider_info): ?>
                <form id="editRiderProfileForm" method="POST">
                    <h2>Edit Your Details</h2>

                    <div class="input-field">
                        <input type="text" id="riderOwnerName" name="ownerName" required value="<?php echo htmlspecialchars($rider_info['name']); ?>">
                        <label for="riderOwnerName">Your Full Name</label>
                    </div>

                    <div class="input-field">
                        <input type="email" id="riderEmail" name="email" value="<?php echo htmlspecialchars($rider_info['email']); ?>" readonly>
                        <label for="riderEmail">Email (Cannot be changed)</label>
                    </div>

                    <div class="input-field">
                        <input type="tel" id="riderPhoneNumber" name="phoneNumber" pattern="[0-9]{10,11}" required value="<?php echo htmlspecialchars($rider_info['phone_number'] ?? ''); ?>">
                        <label for="riderPhoneNumber">Phone Number (e.g., 0123456789)</label>
                    </div>

                    <div class="input-field select-field">
                        <select id="vehicleType" name="vehicleType" required>
                            <option value="walk" <?php echo (isset($rider_info['vehicle_type']) && $rider_info['vehicle_type'] === 'walk') ? 'selected' : ''; ?>>Walk</option>
                            <option value="motorcycle" <?php echo (isset($rider_info['vehicle_type']) && $rider_info['vehicle_type'] === 'motorcycle') ? 'selected' : ''; ?>>Motorcycle</option>
                            <option value="car" <?php echo (isset($rider_info['vehicle_type']) && $rider_info['vehicle_type'] === 'car') ? 'selected' : ''; ?>>Car</option>
                        </select>
                        <label for="vehicleType">Vehicle Type</label>
                    </div>

                    <div class="input-field conditional-field" id="drivingLicenseField">
                        <input type="text" id="drivingLicense" name="drivingLicense" value="<?php echo htmlspecialchars($rider_info['driving_license'] ?? ''); ?>">
                        <label for="drivingLicense">Driving License Number</label>
                    </div>

                    <div class="input-field conditional-field" id="numberPlateField">
                        <input type="text" id="numberPlate" name="numberPlate" value="<?php echo htmlspecialchars($rider_info['vehicle_number_plate'] ?? ''); ?>">
                        <label for="numberPlate">Vehicle Number Plate</label>
                    </div>

                    <div class="profile-actions-buttons">
                        <a href="rider_profile.php" class="cancel-btn">
                            <i class="fas fa-times-circle"></i> Cancel
                        </a>
                        <button type="submit" class="save-btn">
                            <i class="fas fa-save"></i> Save Changes
                        </button>
                    </div>
                </form>
            <?php else: ?>
                <div class="message-box error">
                    Could not load profile data for editing.
                </div>
            <?php endif; ?>
        </section>
    </main>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const vehicleTypeSelect = document.getElementById('vehicleType');
            const drivingLicenseField = document.getElementById('drivingLicenseField');
            const drivingLicenseInput = document.getElementById('drivingLicense');
            const numberPlateField = document.getElementById('numberPlateField');
            const numberPlateInput = document.getElementById('numberPlate');

            function toggleVehicleFields() {
                const selectedValue = vehicleTypeSelect.value;
                const isVehicle = (selectedValue === 'motorcycle' || selectedValue === 'car');

                drivingLicenseField.style.display = isVehicle ? 'block' : 'none';
                drivingLicenseInput.required = isVehicle;
                if (!isVehicle) drivingLicenseInput.value = ''; // Clear if not needed

                numberPlateField.style.display = isVehicle ? 'block' : 'none';
                numberPlateInput.required = isVehicle;
                if (!isVehicle) numberPlateInput.value = ''; // Clear if not needed

                // Manually trigger input events to update floating labels if fields are cleared/hidden
                // This is important for consistency in appearance
                drivingLicenseInput.dispatchEvent(new Event('input', { bubbles: true }));
                numberPlateInput.dispatchEvent(new Event('input', { bubbles: true }));
            }

            // Initial call to set correct state based on pre-filled data
            toggleVehicleFields();

            // Listen for changes on the vehicle type select
            vehicleTypeSelect.addEventListener('change', toggleVehicleFields);

            // Universal floating label logic for all inputs
            document.querySelectorAll('.input-field input, .input-field select').forEach(input => {
                const label = input.nextElementSibling;
                // Initially float labels if input has a value
                if (input.value !== '') {
                     label.style.top = '-12px';
                     label.style.fontSize = '0.9em';
                     label.style.backgroundColor = '#ffffff'; // Match background
                     label.style.padding = '0 5px';
                }

                input.addEventListener('focus', function() {
                    label.style.top = '-12px';
                    label.style.fontSize = '0.9em';
                    label.style.backgroundColor = '#ffffff';
                    label.style.padding = '0 5px';
                });

                input.addEventListener('blur', function() {
                    if (this.value === '') {
                        // For blur, only reset if value is empty
                        label.style.top = '50%';
                        label.style.fontSize = '1em';
                        label.style.backgroundColor = 'transparent';
                        label.style.padding = '0';
                    }
                });
            });
        });
    </script>
</body>
</html>
