<?php
// backend/process_order.php
session_start(); // Start the session to access session variables (e.g., customer_id)

// Set headers for JSON response and allow cross-origin requests
header('Content-Type: application/json');
// IMPORTANT: In production, replace '*' with your specific frontend domain(s)
// For example: header('Access-Control-Allow-Origin: https://yourfrontend.com');
header('Access-Control-Allow-Origin: *'); // REMEMBER TO CHANGE FOR PRODUCTION!
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization'); // Added Authorization header as a good practice

// Handle OPTIONS preflight request (for CORS)
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

// Include database connection
require_once 'db_connect.php'; // Ensure this file properly handles connection and error reporting

// Get the POST data
$input = file_get_contents('php://input');
$data = json_decode($input, true);

// Validate incoming data
if (empty($data)) {
    echo json_encode(['success' => false, 'message' => 'No data received.']);
    http_response_code(400); // Bad Request
    exit();
}

// --- IMPORTANT: Get customer_id securely from session or authentication token ---
// For this example, we'll assume it's set in the session after login.
// If using JWT, you would parse and validate the token here to get the customer_id.
$customer_id = $_SESSION['customer_id'] ?? null; // Get customer_id from session

// For now, if no session, fall back to frontend provided ID, BUT THIS IS NOT SECURE FOR PRODUCTION.
// You MUST implement proper authentication where customer_id comes from a trusted source.
if ($customer_id === null) {
    $customer_id = isset($data['customer_id']) ? (int)$data['customer_id'] : 0;
    error_log("Warning: Customer ID obtained from frontend. Implement session/token based authentication for security.");
}


$merchant_id = isset($data['stall_id']) ? (int)$data['stall_id'] : 0; // Renamed from stall_id to merchant_id for consistency
$delivery_address = isset($data['deliveryAddress']) ? trim($data['deliveryAddress']) : '';
$order_notes = isset($data['orderNotes']) ? trim($data['orderNotes']) : '';
$items_from_frontend = isset($data['items']) ? $data['items'] : []; // Renamed to differentiate from validated items
$payment_method = isset($data['paymentMethod']) ? trim($data['paymentMethod']) : 'Cash on Delivery'; // Default to COD

// Initial validation
if ($customer_id <= 0) { // Check for valid customer ID
    echo json_encode(['success' => false, 'message' => 'Invalid customer ID. Please log in.']);
    http_response_code(400);
    exit();
}
if ($merchant_id <= 0) {
    echo json_encode(['success' => false, 'message' => 'Missing or invalid merchant ID.']);
    http_response_code(400);
    exit();
}
if (empty($delivery_address) || strlen($delivery_address) > 255) { // Add length check
    echo json_encode(['success' => false, 'message' => 'Delivery address is required and must be within 255 characters.']);
    http_response_code(400);
    exit();
}
if (empty($items_from_frontend) || !is_array($items_from_frontend)) {
    echo json_encode(['success' => false, 'message' => 'No items received or invalid item format.']);
    http_response_code(400);
    exit();
}
if (strlen($order_notes) > 500) { // Max length for notes
    echo json_encode(['success' => false, 'message' => 'Order notes exceed maximum length (500 characters).']);
    http_response_code(400);
    exit();
}

$conn->begin_transaction(); // Start a transaction for atomicity

try {
    $delivery_charge = 2.00; // Fixed delivery charge as per your frontend logic
    $calculated_sub_total_price = 0.00;
    $validated_items = []; // Store items with prices verified from the database

    // 1. Validate each item and calculate subtotal on the backend
    foreach ($items_from_frontend as $item) {
        $food_id = isset($item['id']) ? (int)$item['id'] : 0;
        $quantity = isset($item['quantity']) ? (int)$item['quantity'] : 0;

        if ($food_id <= 0 || $quantity <= 0) {
            // Log the error and skip this invalid item, or throw an exception to fail the whole order
            error_log("Invalid item data received: food_id=$food_id, quantity=$quantity. Skipping item.");
            continue; // Skip to the next item
        }

        // Fetch the actual price of the food item from the database
        $stmt_food_price = $conn->prepare("SELECT price FROM food_items WHERE food_id = ? AND merchant_id = ?");
        if (!$stmt_food_price) {
            throw new Exception("Failed to prepare food price statement: " . $conn->error);
        }
        $stmt_food_price->bind_param("ii", $food_id, $merchant_id); // Ensure food belongs to the correct merchant
        $stmt_food_price->execute();
        $result_food_price = $stmt_food_price->get_result();

        if ($result_food_price->num_rows === 0) {
            throw new Exception("Food item with ID $food_id not found or does not belong to merchant $merchant_id.");
        }
        $food_data = $result_food_price->fetch_assoc();
        $actual_price_per_item = (float)$food_data['price'];
        $stmt_food_price->close();

        $item_subtotal = $quantity * $actual_price_per_item;
        $calculated_sub_total_price += $item_subtotal;

        $validated_items[] = [
            'food_id' => $food_id,
            'quantity' => $quantity,
            'price_per_item' => $actual_price_per_item,
            'subtotal' => $item_subtotal
        ];
    }

    if (empty($validated_items)) {
        throw new Exception("No valid items found in the order after validation.");
    }

    // Calculate the final total price (subtotal + delivery charge)
    $final_calculated_total_price = $calculated_sub_total_price + $delivery_charge;

    // Optional: Compare frontend total with backend calculated total (for warning/audit)
    $frontend_total_price = isset($data['totalPrice']) ? (float)$data['totalPrice'] : 0.00;
    if (abs($final_calculated_total_price - $frontend_total_price) > 0.01) { // Allow small float deviation
        error_log("Price mismatch warning: Frontend total (RM" . number_format($frontend_total_price, 2) . ") " .
                  "vs Backend calculated total (RM" . number_format($final_calculated_total_price, 2) . ")");
        // You might decide to return an error here instead of just logging
        // echo json_encode(['success' => false, 'message' => 'Price mismatch detected. Please refresh your cart.']);
        // http_response_code(400);
        // exit();
    }

    // 2. Insert into Orders table
    $stmt = $conn->prepare("
        INSERT INTO Orders (
            customer_id,
            merchant_id,
            rider_id,             
            delivery_address,
            order_notes,    
            total_price,
            delivery_charge,
            payment_method,
            order_status
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");

    if (!$stmt) {
        throw new Exception("Failed to prepare order statement: " . $conn->error);
    }

    $order_status = 'Pending'; // Initial status for new orders
// --- START: Logic to dynamically select an online rider ---
$rider_id = null; // Initialize rider_id as null

try {
    // Query to find all rider_id's that are 'Online'
    $onlineRidersSql = "SELECT rider_id FROM `riders` WHERE availability_status = 'Online'";
    $onlineRidersStmt = $conn->prepare($onlineRidersSql);
    if (!$onlineRidersStmt) {
        throw new Exception("SQL prepare failed for online riders: " . $conn->error);
    }
    $onlineRidersStmt->execute();
    $onlineRidersResult = $onlineRidersStmt->get_result();

    $availableRiders = [];
    while ($row = $onlineRidersResult->fetch_assoc()) {
        $availableRiders[] = $row['rider_id'];
    }
    $onlineRidersStmt->close(); // Close the statement for fetching riders

    if (!empty($availableRiders)) {
        // Randomly choose one rider_id from the available online riders
        $randomIndex = array_rand($availableRiders);
        $rider_id = $availableRiders[$randomIndex];
    } else {
        // If no online riders, assign rider_id as null.
        // The orders table allows rider_id to be NULL.
        error_log("No online riders available for assignment.");
        // The order will be created without a rider initially.
    }
} catch (Exception $e) {
    error_log("Error selecting online rider: " . $e->getMessage());
    // Continue with rider_id as null if an error occurs during rider selection
    $rider_id = null;





    // --- END: Logic to dynamically select an online rider ---

}
    $stmt->bind_param(
        "iiisddsss", // i: int, s: string, d: double
        $customer_id,
        $merchant_id,
        $rider_id,
        $delivery_address,
        $order_notes,
        $final_calculated_total_price, // Use backend calculated total
        $delivery_charge,
        $payment_method,
        $order_status
    );

    if (!$stmt->execute()) {
        throw new Exception("Error inserting order: " . $stmt->error);
    }
    $order_id = $conn->insert_id; // Get the ID of the newly inserted order
    $stmt->close();

    // 3. Insert into Order_Items table for each validated item
    $stmt_items = $conn->prepare("
        INSERT INTO Order_Items (
            order_id,
            food_id,
            quantity,
            price_per_item,
            subtotal
        ) VALUES (?, ?, ?, ?, ?)
    ");

    if (!$stmt_items) {
        throw new Exception("Failed to prepare order items statement: " . $conn->error);
    }

    foreach ($validated_items as $item) {
        $stmt_items->bind_param(
            "iiidd", // i: int, d: double
            $order_id,
            $item['food_id'],
            $item['quantity'],
            $item['price_per_item'],
            $item['subtotal']
        );

        if (!$stmt_items->execute()) {
            throw new Exception("Error inserting order item (food_id: " . $item['food_id'] . "): " . $stmt_items->error);
        }
    }
    $stmt_items->close();

    $conn->commit(); // Commit the transaction if all inserts were successful

    echo json_encode([
        'success' => true,
        'message' => 'Order placed successfully!',
        'orderId' => $order_id,
        'totalPrice' => $final_calculated_total_price // Return the backend calculated total for confirmation
    ]);
    http_response_code(200); // OK

} catch (Exception $e) {
    $conn->rollback(); // Rollback the transaction on error
    error_log("Transaction failed: " . $e->getMessage()); // Log the specific error
    echo json_encode(['success' => false, 'message' => 'An error occurred while placing your order: ' . $e->getMessage()]); // Return more specific message for debugging, but be cautious in production
    // In production, for generic user message:
    // echo json_encode(['success' => false, 'message' => 'An error occurred while placing your order. Please try again later.']);
    http_response_code(500); // Internal Server Error
} finally {
    // Close database connection
    if ($conn) { // Ensure connection exists before trying to close
        $conn->close();
    }
}