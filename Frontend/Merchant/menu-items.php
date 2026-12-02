<?php
session_start(); // Start a session to manage user login state

// Ensure db_connect.php is included only once and critically for database operations.
// It's assumed db_connect.php establishes a $conn (MySQLi) connection.
require_once '../../backend/db_connect.php';

// Include your existing sidebar. Its content is not modified here.
include 'SideBar.php';

// Initialize variables to prevent undefined variable errors
$merchant_id = null; // Will store the merchant_id associated with the logged-in user
$merchant_name = "Merchant"; // Default name, updated if found
$items = []; // Array to hold fetched food items
$form_message = ""; // To display success or error messages
$message_type = ""; // 'success' or 'error'

try {
    // Explicitly check if the connection object ($conn) was created successfully by db_connect.php.
    if (!isset($conn) || $conn->connect_error) {
        throw new Exception("Database connection object (\$conn) not set or connection failed: " . ($conn->connect_error ?? 'Unknown connection error from db_connect.php'));
    }
} catch (Exception $e) {
    // Log the critical error for server-side debugging
    error_log("Critical DB Connection Error in menu-item.php: " . $e->getMessage());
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

// --- Get merchant info for the logged-in user ---
if ($stmt = $conn->prepare("SELECT m.merchant_id, u.name FROM Merchants m JOIN User u ON m.user_id = u.user_id WHERE m.user_id = ?")) {
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result->num_rows > 0) {
        $row = $result->fetch_assoc();
        $merchant_id = $row['merchant_id'];
        $merchant_name = $row['name'];
    }
    $stmt->close();
} else {
    error_log("Database query preparation failed for fetching merchant ID/Name: " . $conn->error);
    $form_message = "Error fetching merchant details.";
    $message_type = "error";
}

if (!$merchant_id) {
    echo "<p style='color: red; text-align: center;'>Error: Merchant not found or user is not linked to a merchant profile.</p>";
    $conn->close();
    exit(); // Stop execution if merchant_id cannot be determined
}

// --- Handle Delete Request ---
if (isset($_GET['delete'])) {
    $delId = (int) $_GET['delete']; // Cast to int for safety

    $conn->begin_transaction(); // Start transaction for delete operations
    $delete_success = true;

    try {
        // Delete related records from Order_Items
        if ($stmt = $conn->prepare("DELETE FROM Order_Items WHERE food_id = ?")) {
            $stmt->bind_param("i", $delId);
            if (!$stmt->execute()) {
                $delete_success = false;
                error_log("Failed to delete from order_items for food_id " . $delId . ": " . $stmt->error);
            }
            $stmt->close();
        } else {
            $delete_success = false;
            error_log("Prepare failed for deleting from order_items: " . $conn->error);
        }

        // Delete related records from Food_Item_Categories (if this table exists and is used)
        // Add similar checks as above if you use this table
        // if ($delete_success && $stmt = $conn->prepare("DELETE FROM Food_Item_Categories WHERE food_id = ?")) {
        //     $stmt->bind_param("i", $delId);
        //     if (!$stmt->execute()) {
        //         $delete_success = false;
        //         error_log("Failed to delete from food_item_categories for food_id " . $delId . ": " . $stmt->error);
        //     }
        //     $stmt->close();
        // } else if (!$stmt) {
        //     $delete_success = false;
        //     error_log("Prepare failed for deleting from food_item_categories: " . $conn->error);
        // }


        // Then delete from Food_Items table, ensuring it belongs to the logged-in merchant
        if ($delete_success) {
            if ($stmt = $conn->prepare("DELETE FROM Food_Items WHERE food_id = ? AND merchant_id = ?")) {
                $stmt->bind_param("ii", $delId, $merchant_id);
                if (!$stmt->execute()) {
                    $delete_success = false;
                    error_log("Failed to delete from Food_Items for food_id " . $delId . ": " . $stmt->error);
                } else {
                    if ($stmt->affected_rows === 0) {
                        $form_message = "Item not found or does not belong to this merchant.";
                        $message_type = "error";
                        $delete_success = false; // Mark as false if no row was affected (item not found/wrong merchant)
                    } else {
                        $form_message = "Food item deleted successfully!";
                        $message_type = "success";
                    }
                }
                $stmt->close();
            } else {
                $delete_success = false;
                error_log("Prepare failed for deleting from Food_Items: " . $conn->error);
            }
        }

        if ($delete_success) {
            $conn->commit();
        } else {
            $conn->rollback();
            if (empty($form_message)) { // Only set generic error if no specific one was set
                $form_message = "Error deleting food item.";
                $message_type = "error";
            }
        }

    } catch (Exception $e) {
        $conn->rollback();
        $form_message = "An unexpected error occurred during deletion: " . $e->getMessage();
        $message_type = "error";
        error_log("Exception during deletion: " . $e->getMessage());
    }
    
    // Redirect after deletion attempt to prevent resubmission
    header("Location: menu-items.php?status=" . $message_type . "&message=" . urlencode($form_message));
    exit;
}

// --- Handle Save (Insert/Update) Request ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = htmlspecialchars($_POST['itemName'] ?? '');
    $desc = htmlspecialchars($_POST['itemDescription'] ?? '');
    $price = filter_var($_POST['itemPrice'] ?? 0.00, FILTER_VALIDATE_FLOAT); // Ensure price is a float
    $itemId = filter_var($_POST['editItemId'] ?? '', FILTER_VALIDATE_INT); // Validate as int for update, null if new

    if ($price === false) { // Handle invalid price input
        $form_message = "Invalid price format.";
        $message_type = "error";
        // Do not proceed with DB operation, go to display section
    } else {
        $image_url_db = null; // Initialize image URL to store in DB

        // If it's an update, fetch current image_url to retain if no new image is uploaded
        if ($itemId) {
            $stmt_fetch_img = $conn->prepare("SELECT image_url FROM Food_Items WHERE food_id = ? AND merchant_id = ?");
            if ($stmt_fetch_img) {
                $stmt_fetch_img->bind_param("ii", $itemId, $merchant_id);
                $stmt_fetch_img->execute();
                $result_fetch_img = $stmt_fetch_img->get_result();
                if ($row = $result_fetch_img->fetch_assoc()) {
                    $image_url_db = $row['image_url']; // Retain current image URL
                }
                $stmt_fetch_img->close();
            } else {
                error_log("Failed to prepare statement for fetching existing image URL: " . $conn->error);
            }
        }

        // --- Image Upload Handling ---
        if (isset($_FILES['itemImage']) && $_FILES['itemImage']['error'] === UPLOAD_ERR_OK) {
            $file_tmp_name = $_FILES['itemImage']['tmp_name'];
            $file_name = $_FILES['itemImage']['name'];
            $file_size = $_FILES['itemImage']['size'];
            $file_ext = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));

            // Define allowed file extensions and max size
            $allowed_extensions = ['jpg', 'jpeg', 'png', 'gif'];
            $max_file_size = 20 * 1024 * 1024; // 5 MB

            if (in_array($file_ext, $allowed_extensions) && $file_size <= $max_file_size) {
                // Define upload directory relative to the web root
                $upload_dir = '../../Assets/uploads/food_items/'; // Consistent path
                // Ensure the directory exists
                if (!is_dir($upload_dir)) {
                    mkdir($upload_dir, 0777, true); // Create recursively with full permissions
                }

                // Generate a unique filename
                $unique_file_name = uniqid('food_item_', true) . '.' . $file_ext;
                $destination_path = $upload_dir . $unique_file_name;
                
                if (move_uploaded_file($file_tmp_name, $destination_path)) {
                    // Path to be stored in the database (relative to Assets folder)
                    $image_url_db = 'uploads/food_items/' . $unique_file_name;
                    $form_message = "Image uploaded successfully. "; // Add to existing message
                    $message_type = "success";
                } else {
                    $form_message = "Failed to upload image.";
                    $message_type = "error";
                    error_log("Error moving uploaded image file for user_id: " . $user_id);
                }
            } else {
                $form_message = "Invalid image file type or size. Allowed: JPG, PNG, GIF (max 5MB).";
                $message_type = "error";
                error_log("Invalid file upload for user_id: " . $user_id . " - Type: " . $file_type . ", Size: " . $file_size);
            }
        }
        // End of Image Upload Handling

        // --- Database Insert/Update Operation ---
        $conn->begin_transaction(); // Start transaction for save operation
        $db_op_success = true;

        try {
            if ($itemId) { // Update existing item
                $sql = "UPDATE Food_Items SET food_name=?, description=?, price=?";
                if ($image_url_db !== null) { // Only update image_url if a new one was uploaded or previously existed
                    $sql .= ", image_url=?";
                }
                $sql .= " WHERE food_id=? AND merchant_id=?";

                if ($stmt = $conn->prepare($sql)) {
                    if ($image_url_db !== null) {
                        $stmt->bind_param("ssdssi", $name, $desc, $price, $image_url_db, $itemId, $merchant_id);
                    } else {
                        // Corrected bind_param for update without image
                        $stmt->bind_param("sdsii", $name, $desc, $price, $itemId, $merchant_id); // 'd' for price, 'i' for itemId, 'i' for merchant_id
                    }
                    if (!$stmt->execute()) {
                        $db_op_success = false;
                        error_log("Food item update failed: " . $stmt->error);
                    }
                    $stmt->close();
                } else {
                    $db_op_success = false;
                    error_log("Food item update prepare failed: " . $conn->error);
                }
            } else { // Insert new item
                if ($stmt = $conn->prepare("INSERT INTO Food_Items (merchant_id, food_name, description, price, image_url) VALUES (?, ?, ?, ?, ?)")) {
                    $stmt->bind_param("issds", $merchant_id, $name, $desc, $price, $image_url_db);
                    if (!$stmt->execute()) {
                        $db_op_success = false;
                        error_log("Food item insert failed: " . $stmt->error);
                    }
                    $stmt->close();
                } else {
                    $db_op_success = false;
                    error_log("Food item insert prepare failed: " . $conn->error);
                }
            }

            if ($db_op_success) {
                $conn->commit();
                $form_message = "Food item saved successfully!";
                $message_type = "success";
            } else {
                $conn->rollback();
                if (empty($form_message) || $message_type !== "error") { // Don't overwrite existing specific error
                    $form_message = "Error saving food item.";
                    $message_type = "error";
                }
            }

        } catch (Exception $e) {
            $conn->rollback();
            $form_message = "An unexpected error occurred during save: " . $e->getMessage();
            $message_type = "error";
            error_log("Exception during save: " . $e->getMessage());
        }
    }
    
    // Redirect after save attempt to prevent resubmission
    header("Location: menu-items.php?status=" . $message_type . "&message=" . urlencode($form_message));
    exit;
}

// --- Fetch Food Items for Display (always runs) ---
// This query fetches all food items belonging to the logged-in merchant
$sql_fetch_items = "SELECT food_id, food_name, description, price, image_url FROM Food_Items WHERE merchant_id = ? ORDER BY food_id DESC";
if ($stmt = $conn->prepare($sql_fetch_items)) {
    $stmt->bind_param("i", $merchant_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $items = $result->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
} else {
    error_log("Database query preparation failed for fetching food items: " . $conn->error);
    $form_message = "Error fetching menu items.";
    $message_type = "error";
}

$conn->close(); // Close the database connection

// Retrieve message from GET parameters if redirected
if (isset($_GET['status']) && isset($_GET['message'])) {
    $form_message = htmlspecialchars(urldecode($_GET['message']));
    $message_type = htmlspecialchars($_GET['status']);
}
?>


<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Merchant Menu Management</title>
    <link rel="stylesheet" href="style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        /* General table styling */
        .table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 20px;
            background-color: #ffffff;
            box-shadow: 0 2px 8px rgba(0,0,0,0.05);
            border-radius: 8px; /* Slightly rounded corners for the table */
            overflow: hidden; /* Ensures border-radius applies to children */
        }

        .table th, .table td {
            padding: 12px 15px;
            text-align: left;
            border-bottom: 1px solid #e0e0e0;
        }

        .table th {
            background-color: #f5f5f5;
            color: #333;
            font-weight: 600;
            text-transform: uppercase;
            font-size: 0.9em;
        }

        .table tbody tr:nth-child(even) {
            background-color: #f9f9f9; /* Zebra striping for readability */
        }

        .table tbody tr:hover {
            background-color: #f0f0f0; /* Highlight row on hover */
        }

        /* Image styling in table */
        .table td img {
            width: 50px; /* Fixed width */
            height: 50px; /* Fixed height to make it square */
            object-fit: cover; /* Ensures image covers the area without distortion */
            border-radius: 4px; /* Small border-radius for images */
            border: 1px solid #ddd; /* Subtle border */
        }

        /* Action buttons in table */
        .table td .edit-btn,
        .table td .delete-btn {
            padding: 8px 12px;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            font-size: 0.9em;
            transition: background-color 0.2s ease, transform 0.2s ease;
            margin-right: 5px; /* Space between buttons */
            display: inline-flex; /* Align icon and text vertically */
            align-items: center;
            gap: 5px; /* Space between icon and text */
            text-decoration: none; /* Remove underline for anchor tag */
            color: white; /* Default text color for buttons */
        }

        .table td .edit-btn {
            background-color: #007bff; /* Blue for edit */
        }

        .table td .edit-btn:hover {
            background-color: #0056b3;
            transform: translateY(-1px);
        }

        .table td .delete-btn {
            background-color: #dc3545; /* Red for delete */
        }

        .table td .delete-btn:hover {
            background-color: #c82333;
            transform: translateY(-1px);
        }

        /* Save Item button styling */
        .submit-btn {
            background-color: #28a745; /* Green for save */
            color: white;
            padding: 12px 25px;
            border: none;
            border-radius: 8px; /* More rounded corners */
            cursor: pointer;
            font-size: 1.1em;
            font-weight: 600;
            transition: background-color 0.2s ease, transform 0.2s ease, box-shadow 0.2s ease;
            box-shadow: 0 4px 8px rgba(40, 167, 69, 0.2); /* Subtle shadow */
        }

        .submit-btn:hover {
            background-color: #218838; /* Darker green on hover */
            transform: translateY(-2px); /* Slight lift */
            box-shadow: 0 6px 12px rgba(40, 167, 69, 0.3); /* Enhanced shadow on hover */
        }

        .submit-btn:active {
            transform: translateY(0); /* Press effect */
            box-shadow: 0 2px 4px rgba(40, 167, 69, 0.2);
        }

        /* Clear Form Button (existing styles, adding a hover) */
        .clear-form-btn:hover {
            background-color: #e02d3c !important; /* Darker red */
            transform: translateY(-1px);
        }

        /* Message box styling */
        .message {
            padding: 10px 20px;
            margin-bottom: 20px;
            border-radius: 5px;
            font-weight: bold;
            text-align: center;
        }

        .message.success {
            background-color: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }

        .message.error {
            background-color: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }

        /* Responsive adjustments */
        @media (max-width: 768px) {
            .table {
                font-size: 0.9em;
            }
            .table th, .table td {
                padding: 8px 10px;
            }
            .table td img {
                width: 40px;
                height: 40px;
            }
            .table td .edit-btn,
            .table td .delete-btn {
                padding: 6px 8px;
                font-size: 0.8em;
                margin-right: 3px;
            }
            .submit-btn {
                padding: 10px 20px;
                font-size: 1em;
            }
            .clear-form-btn {
                padding: 10px 15px !important;
                font-size: 0.9em !important;
            }
        }

        @media (max-width: 480px) {
            .table thead {
                display: none; /* Hide table headers on very small screens */
            }
            .table, .table tbody, .table tr, .table td {
                display: block; /* Make table elements behave like block elements */
                width: 100%;
            }
            .table tr {
                margin-bottom: 15px;
                border: 1px solid #e0e0e0;
                border-radius: 8px;
                box-shadow: 0 2px 5px rgba(0,0,0,0.05);
            }
            .table td {
                text-align: right;
                position: relative;
                padding-left: 50%; /* Make room for the pseudo-element label */
            }
            .table td::before {
                content: attr(data-label); /* Use data-label for the pseudo-element */
                position: absolute;
                left: 10px;
                width: calc(50% - 20px);
                padding-right: 10px;
                white-space: nowrap;
                text-align: left;
                font-weight: bold;
                color: #555;
            }
            /* Add data-label to relevant <td> elements in PHP loop */
            .td-name::before { content: "Name:"; }
            .td-price::before { content: "Price:"; }
            .td-desc::before { content: "Description:"; }
            .table td:nth-child(5)::before { content: "Image:"; } /* For image column */
            .table td:nth-child(6)::before { content: "Action:"; } /* For action column */

            .table td:first-child { /* Hide the "No" column on mobile */
                display: none;
            }
            .table td:nth-child(6) { /* Center action buttons */
                text-align: center;
                display: flex;
                flex-wrap: wrap;
                justify-content: center;
                gap: 5px;
            }
            .table td:nth-child(6) a, .table td:nth-child(6) button {
                flex-grow: 1;
                max-width: 48%; /* Allow buttons to wrap */
            }
        }
    </style>
</head>
<body>
    <?php // The SideBar.php content would be rendered here ?>
    <div class="content-wrapper">
        <div class="main-content-card">
            <div class="header-section">
                <div class="header-top-row">
                    <h1>Merchant Menu Management</h1>
                </div>
                <div><p class="section-subtitle">UTeM Night Market</p></div>
                <h2>Merchant: <?= htmlspecialchars($merchant_name) ?></h2>
            

            <?php if (!empty($form_message)): ?>
                <div class="message <?php echo $message_type; ?>">
                    <?php echo $form_message; ?>
                </div>
            <?php endif; ?>

            <!-- Form -->
            <div class="section-card">
                <h3>Add / Edit Item</h3>
                <form method="POST" action="menu-items.php" enctype="multipart/form-data" id="menuForm">
                    <input type="hidden" name="editItemId" id="editItemId">
                    <div class="form-row">
                        <label for="itemName">Item Name</label>
                        <input type="text" name="itemName" id="itemName" class="input-text" required>
                    </div>
                    <div class="form-row">
                        <label for="itemDescription">Description</label>
                        <textarea name="itemDescription" id="itemDescription"></textarea>
                    </div>
                    <div class="form-row">
                        <label for="itemPrice">Price (RM)</label>
                        <input type="number" name="itemPrice" id="itemPrice" step="0.01" class="input-text" required>
                    </div>
                    <div class="form-row">
                        <label for="itemImage">Image (optional)</label>
                        <input type="file" name="itemImage" id="itemImage" accept="image/jpeg, image/png, image/gif">
                        <!-- Display current image if editing -->
                        <div id="currentImagePreview" style="margin-top: 10px;">
                            <?php if (!empty($items) && isset($_GET['edit']) && ($edit_item = array_filter($items, function($i) { return $i['food_id'] == $_GET['edit']; }))): ?>
                                <?php $item_to_edit = reset($edit_item); ?>
                                <img src="<?php echo htmlspecialchars('../../Assets/' . $item_to_edit['image_url']); ?>" alt="Current Item Image" style="max-width: 100px; height: auto; border-radius: 5px; border: 1px solid #ddd;">
                                <p style="font-size: 0.8em; color: #777;">Current Image</p>
                            <?php endif; ?>
                        </div>
                    </div>
                    <button type="submit" class="submit-btn">Save Item</button>
                    <button type="button" class="clear-form-btn" style="margin-left: 10px; background-color: #f44336; color: white; border: none; padding: 10px 15px; border-radius: 5px; cursor: pointer;">Clear Form</button>
                </form>
            </div>

            <!-- Menu Table -->
            <div class="section-card">
                <h3>Current Menu</h3>
                <table class="table">
                    <thead>
                        <tr><th>No</th><th>Name</th><th>Price</th><th>Description</th><th>Image</th><th>Action</th></tr>
                    </thead>
                    <tbody>
                        <?php if (empty($items)): ?>
                        <tr><td colspan="6" style="text-align: center;">No menu items found. Add some!</td></tr>
                        <?php else: ?>
                            <?php foreach ($items as $idx => $i): ?>
                            <tr data-id="<?= htmlspecialchars($i['food_id']) ?>"
                                data-name="<?= htmlspecialchars($i['food_name']) ?>"
                                data-price="<?= htmlspecialchars(number_format($i['price'], 2, '.', '')) ?>"
                                data-description="<?= htmlspecialchars($i['description']) ?>"
                                data-image="<?= htmlspecialchars($i['image_url'] ?? '') ?>">
                                <td><?= $idx + 1 ?></td>
                                <td class="td-name" data-label="Name:"><?= htmlspecialchars($i['food_name']) ?></td>
                                <td class="td-price" data-label="Price:"><?= number_format($i['price'], 2) ?></td>
                                <td class="td-desc" data-label="Description:"><?= htmlspecialchars($i['description']) ?></td>
                                <td data-label="Image:">
                                    <?php
                                    $img_src = !empty($i['image_url']) ? '../../Assets/' . htmlspecialchars($i['image_url']) : 'https://placehold.co/50x50?text=No+Image';
                                    ?>
                                    <img src="<?= $img_src ?>" width="50" height="50" alt="Food Image" onerror="this.onerror=null;this.src='https://placehold.co/50x50?text=No+Image';">
                                </td>
                                <td data-label="Action:">
                                    <button class="edit-btn">✏ Edit</button>
                                    <a href="menu-items.php?delete=<?= htmlspecialchars($i['food_id']) ?>" onclick="return confirm('Are you sure you want to delete this item? This action cannot be undone.')" class="delete-btn">🗑 Delete</a>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    </div>
    
<script>
document.addEventListener('DOMContentLoaded', function() {
    const menuForm = document.getElementById('menuForm');
    const editItemId = document.getElementById('editItemId');
    const itemName = document.getElementById('itemName');
    const itemPrice = document.getElementById('itemPrice');
    const itemDescription = document.getElementById('itemDescription');
    const itemImage = document.getElementById('itemImage');
    const currentImagePreview = document.getElementById('currentImagePreview');
    const clearFormBtn = document.querySelector('.clear-form-btn');

    document.querySelectorAll('.edit-btn').forEach(btn => {
        btn.addEventListener('click', e => {
            const tr = e.target.closest('tr');
            editItemId.value = tr.dataset.id;
            itemName.value = tr.dataset.name;
            itemPrice.value = parseFloat(tr.dataset.price).toFixed(2); // Ensure correct number format
            itemDescription.value = tr.dataset.description;

            // Display current image for editing
            currentImagePreview.innerHTML = ''; // Clear previous preview
            const currentImageDbPath = tr.dataset.image;
 if (currentImageDbPath) {
    const img = document.createElement('img');
    img.src = '../../Assets/' + currentImageDbPath; // <-- FIXED HERE
    img.alt = "Current Item Image";
    img.style.maxWidth = '100px';
    img.style.height = 'auto';
    img.style.borderRadius = '5px';
    img.style.border = '1px solid #ddd';
    const p = document.createElement('p');
    p.style.fontSize = '0.8em';
    p.style.color = '#777';
    p.textContent = 'Current Image';
    currentImagePreview.appendChild(img);
    currentImagePreview.appendChild(p);
}
            
            window.scrollTo({ top: 0, behavior: 'smooth' });
        });
    });

    // Clear form button functionality
    if (clearFormBtn) {
        clearFormBtn.addEventListener('click', () => {
            editItemId.value = '';
            itemName.value = '';
            itemPrice.value = '';
            itemDescription.value = '';
            itemImage.value = ''; // Clear selected file
            currentImagePreview.innerHTML = ''; // Clear image preview
            menuForm.reset(); // Reset the form completely
            console.log("Form cleared.");
        });
    }

    // Display messages after redirection
    const urlParams = new URLSearchParams(window.location.search);
    const status = urlParams.get('status');
    const message = urlParams.get('message');

    if (status && message) {
        const messageDiv = document.createElement('div');
        messageDiv.classList.add('message', status);
        messageDiv.textContent = message;
        document.querySelector('.header-section').insertAdjacentElement('afterend', messageDiv);

        // Remove the parameters from the URL to prevent message persistence on refresh
        window.history.replaceState({}, document.title, window.location.pathname);
    }
});
</script>
</body>
</html>