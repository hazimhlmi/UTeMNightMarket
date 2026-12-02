<?php
// backend/merchant_info.php

// Set headers for JSON response and allow cross-origin requests
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *'); // Adjust for production: specify your frontend domain
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization'); // Authorization might be needed for file uploads in some setups

// Handle OPTIONS preflight request (for CORS)
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

// Include database connection file
require_once 'db_connect.php';

// Define upload directory relative to your project root, accessible by the web server.
// Assuming your project root is the level above 'backend' and 'Assets'.
// So, from 'backend/', we need to go up one level (..) to 'ProjectRoot/', then into 'Assets/uploads/profile_pictures/'.
// Define upload directories relative to your project root
$profileUploadDir = '../../Assets/uploads/profile_pictures/';
$merchantLogoUploadDir = '../../Assets/uploads/merchant_logos/'; 

// Create the directory if it doesn't exist
// Ensure the web server has write permissions to this directory
if (!is_dir($profileUploadDir)) {
    mkdir($profileUploadDir, 0777, true);
}

// Get POST data
// For multipart/form-data (file uploads), data comes in $_POST and $_FILES
$userId = isset($_POST['userId']) ? (int)$_POST['userId'] : 0;
$ownerName = isset($_POST['ownerName']) ? trim($_POST['ownerName']) : '';
$phoneNumber = isset($_POST['phoneNumber']) ? trim($_POST['phoneNumber']) : '';
$storeName = isset($_POST['storeName']) ? trim($_POST['storeName']) : '';
$description = isset($_POST['description']) ? trim($_POST['description']) : '';
$openingTime = isset($_POST['openingTime']) ? trim($_POST['openingTime']) : '';
$closingTime = isset($_POST['closingTime']) ? trim($_POST['closingTime']) : '';
$dayOfWeek = isset($_POST['dayOfWeek']) ? trim($_POST['dayOfWeek']) : '';
$streetAddress = isset($_POST['streetAddress']) ? trim($_POST['streetAddress']) : '';
$city = isset($_POST['city']) ? trim($_POST['city']) : '';
$state = isset($_POST['state']) ? trim($_POST['state']) : '';
$postalCode = isset($_POST['postalCode']) ? trim($_POST['postalCode']) : '';

// Handle file upload
$profilePictureUrl = NULL; // This will store the path relative to the Assets folder for the database
if (isset($_FILES['profilePhoto']) && $_FILES['profilePhoto']['error'] === UPLOAD_ERR_OK) {
    $fileTmpPath = $_FILES['profilePhoto']['tmp_name'];
    $fileName = $_FILES['profilePhoto']['name'];
    $fileSize = $_FILES['profilePhoto']['size'];
    $fileType = $_FILES['profilePhoto']['type'];
    $fileNameCmps = explode(".", $fileName);
    $fileExtension = strtolower(end($fileNameCmps));

    // Sanitize file name and create a unique name to prevent collisions
    $newFileName = md5(time() . $fileName) . '.' . $fileExtension;
    $fullDestPath = $profileUploadDir . $newFileName; // Full server path for moving the file

    // Path to store in database (relative to Assets/)
    $dbPath = 'uploads/profile_pictures/' . $newFileName;

    // Allowed file extensions
    $allowedfileExtensions = array('jpg', 'gif', 'png', 'jpeg');

    if (in_array($fileExtension, $allowedfileExtensions)) {
        if ($fileSize < 10000000) { // Max file size 5MB (adjust as needed)
            if (move_uploaded_file($fileTmpPath, $fullDestPath)) {
                $profilePictureUrl = $dbPath; // Store this path in the database
            } else {
                echo json_encode(['success' => false, 'message' => 'Error moving uploaded file. Check directory permissions.']);
                http_response_code(500);
                exit();
            }
        } else {
            echo json_encode(['success' => false, 'message' => 'File size exceeds limit (5MB).']);
            http_response_code(400);
            exit();
        }
    } else {
        echo json_encode(['success' => false, 'message' => 'Invalid file type. Only JPG, JPEG, PNG, GIF allowed.']);
        http_response_code(400);
        exit();
    }
} else {
    // If no file was uploaded but it's required (as per frontend),
    // or if there was an upload error other than UPLOAD_ERR_NO_FILE
    if (!isset($_FILES['profilePhoto']) || $_FILES['profilePhoto']['error'] !== UPLOAD_ERR_NO_FILE) {
         echo json_encode(['success' => false, 'message' => 'Profile photo is required and must be a valid upload.']);
         http_response_code(400);
         exit();
    }
}


// --- Server-side Validation ---
if (empty($userId) || empty($ownerName) || empty($phoneNumber) || empty($storeName) || empty($description) ||
    empty($openingTime) || empty($closingTime) || empty($dayOfWeek) || empty($streetAddress) ||
    empty($city) || empty($state) || empty($postalCode)) {
    echo json_encode(['success' => false, 'message' => 'All fields are required.']);
    http_response_code(400);
    exit();
}

// Basic phone number format validation
if (!preg_match('/^[0-9]{10,11}$/', $phoneNumber)) { // Match 10 or 11 digits without hyphens
    echo json_encode(['success' => false, 'message' => 'Invalid phone number format. Please enter 10 or 11 digits (e.g., 0123456789).']);
    http_response_code(400);
    exit();
}

// Basic postal code format validation
if (!preg_match('/^[0-9]{5}$/', $postalCode)) {
    echo json_encode(['success' => false, 'message' => 'Invalid postal code format. Must be 5 digits.']);
    http_response_code(400);
    exit();
}

// --- Specific Validation for Opening Day and Times ---
if ($dayOfWeek !== 'Wednesday') {
    echo json_encode(['success' => false, 'message' => 'The store can only be opened on Wednesday.']);
    http_response_code(400);
    exit();
}

// Validate opening and closing times
if ($openingTime >= $closingTime) {
    echo json_encode(['success' => false, 'message' => 'Closing time cannot be before or the same as opening time.']);
    http_response_code(400);
    exit();
}


try {
    // Start a database transaction for atomicity
    $conn->begin_transaction();

    // 1. Update User table with ownerName and phoneNumber
    // Check if phone number is already taken by another user (excluding current user)
    $stmt = $conn->prepare("SELECT user_id FROM User WHERE phone_number = ? AND user_id != ?");
    $stmt->bind_param("si", $phoneNumber, $userId);
    $stmt->execute();
    $stmt->store_result();
    if ($stmt->num_rows > 0) {
        $stmt->close();
        throw new Exception("Phone number already taken by another user.");
    }
    $stmt->close();

    $stmt = $conn->prepare("UPDATE User SET name = ?, phone_number = ?, profile_picture_url = ? WHERE user_id = ?");
    $stmt->bind_param("sssi", $ownerName, $phoneNumber, $profilePictureUrl, $userId);
    if (!$stmt->execute()) {
        throw new Exception("Error updating user (owner) information: " . $stmt->error);
    }
    $stmt->close();

    // 2. Insert into Location table for the merchant's store location
    // Using dummy lat/long for now. In a real app, use geocoding API.
    $latitude = 2.3040; // Example UTeM coordinates
    $longitude = 102.3275; // Example UTeM coordinates

    $stmt = $conn->prepare("INSERT INTO Location (current_latitude, current_longitude) VALUES (?, ?)");
    $stmt->bind_param("dd", $latitude, $longitude);
    if (!$stmt->execute()) {
        throw new Exception("Error inserting new location: " . $stmt->error);
    }
    $locationId = $conn->insert_id;
    $stmt->close();

    // 3. Insert into Address table for the merchant's store address
    $stmt = $conn->prepare("INSERT INTO Address (address_line, city, state, postal_code, location_id) VALUES (?, ?, ?, ?, ?)");
    $stmt->bind_param("ssssi", $streetAddress, $city, $state, $postalCode, $locationId);
    if (!$stmt->execute()) {
        throw new Exception("Error inserting new address: " . $stmt->error);
    }
    $addressId = $conn->insert_id;
    $stmt->close();

    // 4. Update Merchants table with all new details and linking address/location
    $stmt = $conn->prepare("
        UPDATE Merchants
        SET
            store_name = ?,
            address_id = ?,
            description = ?,
            opening_time = ?,
            closing_time = ?,
            day_of_week = ?,
            image_url = ?, -- This image_url is for the merchant's store, often a logo or banner
            location_id = ?
        WHERE user_id = ?
    ");
    // For merchant's store image_url, we'll use the profilePhoto for now,
    // or you could introduce a separate input for a store banner image.
    // For simplicity, reusing profilePhoto as the image_url for the merchant's store initially.
    $store_image_url = $profilePictureUrl; 

    $stmt->bind_param("sisssssii", 
        $storeName, 
        $addressId, 
        $description, 
        $openingTime, 
        $closingTime, 
        $dayOfWeek, 
        $store_image_url, // Use the path from the uploaded photo as the store image
        $locationId, 
        $userId
    );

    if (!$stmt->execute()) {
        throw new Exception("Error updating merchant information: " . $stmt->error);
    }
    $stmt->close();

    // If all updates/inserts are successful, commit the transaction
    $conn->commit();

    // Send success response
    echo json_encode([
        'success' => true,
        'message' => 'Merchant profile updated successfully! You can now access your dashboard.'
    ]);
    http_response_code(200); // OK

} catch (Exception $e) {
    // If any error occurred, rollback the transaction
    $conn->rollback();
    error_log("Merchant Info Save Error: " . $e->getMessage()); // Log error for debugging
    // You might want to delete the uploaded file if the database transaction fails
    // if (isset($fullDestPath) && file_exists($fullDestPath)) {
    //     unlink($fullDestPath);
    // }
    echo json_encode(['success' => false, 'message' => 'An error occurred while saving your merchant information: ' . $e->getMessage()]);
    http_response_code(500); // Internal Server Error
} finally {
    // Close the database connection
    $conn->close();
}
?>
