<?php
// backend/rider_info.php

// Ensure no output buffering issues by starting clean if possible
// ob_clean(); // This might be too aggressive depending on server setup, usually not needed if files are clean

// Set headers for JSON response and allow cross-origin requests
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *'); // Adjust for production: specify your frontend domain
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

// Handle OPTIONS preflight request (for CORS)
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

// Include database connection file
require_once 'db_connect.php'; // Ensure this file has no output (e.g., spaces, newlines) outside <?php tags

// Get POST data (from FormData, so use $_POST)
$userId = isset($_POST['userId']) ? (int)$_POST['userId'] : 0;
$ownerName = isset($_POST['ownerName']) ? trim($_POST['ownerName']) : '';
$phoneNumber = isset($_POST['phoneNumber']) ? trim($_POST['phoneNumber']) : '';
$vehicleType = isset($_POST['vehicleType']) ? trim($_POST['vehicleType']) : '';
$drivingLicense = isset($_POST['drivingLicense']) ? trim($_POST['drivingLicense']) : NULL; // Nullable
$numberPlate = isset($_POST['numberPlate']) ? trim($_POST['numberPlate']) : NULL; // Nullable

// --- Server-side Validation ---
if (empty($userId) || empty($ownerName) || empty($phoneNumber) || empty($vehicleType)) {
    echo json_encode(['success' => false, 'message' => 'All required fields (Name, Phone, Vehicle Type) are missing.']);
    http_response_code(400);
    exit();
}

// Basic phone number format validation
// Updated regex to allow formats like 0123456789 or 012-3456789 by allowing optional hyphens and matching length
if (!preg_match('/^[0-9]{3}-?[0-9]{7,8}$/', $phoneNumber)) { // Match 10 or 11 digits, optionally with a hyphen after 3 digits
    echo json_encode(['success' => false, 'message' => 'Invalid phone number format. Please enter 10 or 11 digits (e.g., 0123456789 or 012-3456789).']);
    http_response_code(400);
    exit();
}


// Conditional validation for driving license and number plate
if ($vehicleType === 'motorcycle' || $vehicleType === 'car') {
    if (empty($drivingLicense)) {
        echo json_encode(['success' => false, 'message' => 'Driving License is required for ' . $vehicleType . '.']);
        http_response_code(400);
        exit();
    }
    if (empty($numberPlate)) {
        echo json_encode(['success' => false, 'message' => 'Vehicle Number Plate is required for ' . $vehicleType . '.']);
        http_response_code(400);
        exit();
    }
} else {
    // If vehicle type is 'walk', ensure these are null or empty
    $drivingLicense = NULL;
    $numberPlate = NULL;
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

    $stmt = $conn->prepare("UPDATE User SET name = ?, phone_number = ? WHERE user_id = ?");
    $stmt->bind_param("ssi", $ownerName, $phoneNumber, $userId);
    if (!$stmt->execute()) {
        throw new Exception("Error updating user (rider) information: " . $stmt->error);
    }
    $stmt->close();

    // 2. Insert into Location table for the rider's current location
    // Using dummy lat/long for now. In a real app, you'd use geocoding API or GPS.
    $latitude = 2.3040; // Example UTeM coordinates
    $longitude = 102.3275; // Example UTeM coordinates

    $stmt = $conn->prepare("INSERT INTO Location (current_latitude, current_longitude) VALUES (?, ?)");
    $stmt->bind_param("dd", $latitude, $longitude);
    if (!$stmt->execute()) {
        throw new Exception("Error inserting new location: " . $stmt->error);
    }
    $locationId = $conn->insert_id;
    $stmt->close();


    // 3. Update Riders table with all new details and linking location
    $stmt = $conn->prepare("
        UPDATE Riders
        SET
            driving_license = ?,
            vehicle_type = ?,
            availability_status = ?, -- Set a default status, can be changed later
            location_id = ?,
            vehicle_number_plate = ? -- Added vehicle_number_plate column
        WHERE user_id = ?
    ");
    
    $default_availability = 'Offline'; // Riders typically start as offline

    $stmt->bind_param("sssssi", // sssi for drivingLicense, vehicleType, availability, locationId, userId. Added an extra 's' for numberPlate.
        $drivingLicense, 
        $vehicleType, 
        $default_availability, 
        $locationId, 
        $numberPlate, // New parameter for number plate
        $userId
    );

    if (!$stmt->execute()) {
        throw new Exception("Error updating rider information: " . $stmt->error);
    }
    $stmt->close();

    // Commit transaction
    $conn->commit();

    // Send success response
    echo json_encode([
        'success' => true,
        'message' => 'Rider profile updated successfully! You can now access your dashboard.'
    ]);
    http_response_code(200); // OK

} catch (Exception $e) {
    // If any error occurred, rollback the transaction
    $conn->rollback();
    error_log("Rider Info Save Error: " . $e->getMessage()); // Log error for debugging
    echo json_encode(['success' => false, 'message' => 'An error occurred while saving your rider information: ' . $e->getMessage()]);
    http_response_code(500); // Internal Server Error
} finally {
    // Close the database connection
    if ($conn) { // Ensure connection exists before trying to close
        $conn->close();
    }
}
?>
