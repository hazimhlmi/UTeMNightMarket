<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Page</title>
    
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
</head>
<body>




<?php
include 'SideBar.php';
include 'dbConnect.php';

$type = $_GET['type'];
$id = $_GET['id'];

// Determine table
switch ($type) {
    case 'vendor':
        $query = "SELECT * FROM Merchants 
                  JOIN User ON Merchants.user_id = User.user_id
                  WHERE merchant_id = ?";
        break;
    case 'rider':
        $query = "SELECT * FROM Riders 
                  JOIN User ON Riders.user_id = User.user_id
                  WHERE rider_id = ?";
        break;
    case 'customer':
        $query = "SELECT * FROM Customer 
                  JOIN User ON Customer.user_id = User.user_id
                  WHERE customer_id = ?";
        break;
    default:
        die("Invalid type.");
}

$stmt = $conn->prepare($query);
$stmt->bind_param("i", $id);
$stmt->execute();
$result = $stmt->get_result();
$data = $result->fetch_assoc();

if (!$data) {
    die("User not found.");
}
?>

<div class="edit-user-container">
    <h2>Edit <?= ucfirst($type) ?>: <?= htmlspecialchars($data['name']) ?></h2>
    <form method="POST" action="updateUser.php" class="edit-form">
        <input type="hidden" name="type" value="<?= $type ?>">
        <input type="hidden" name="id" value="<?= $id ?>">

        <label>Name:</label>
        <input type="text" name="name" value="<?= htmlspecialchars($data['name']) ?>" required>

        <label>Email:</label>
        <input type="email" name="email" value="<?= $data['email'] ?>" required>

        <label>Phone:</label>
        <input type="text" name="phone" value="<?= $data['phone_number'] ?>" required>

        <button type="submit" class="save-btn">Save Changes</button>
    </form>
</div>
</body>

<style>
    .edit-user-container {
    max-width: 600px;
    margin: 20px auto;
    padding: 20px;
    border: 1px solid #ccc;
    border-radius: 8px;
    background-color:rgb(255, 162, 205);
}
    .edit-form {
        display: flex;
        flex-direction: column;
    }

    .edit-form label {
        margin-bottom: 8px;
        font-weight: bold;
    }

    .edit-form input {
        margin-bottom: 16px;
        padding: 10px;
        border: 1px solid #ccc;
        border-radius: 4px;
    }

    .save-btn {
        padding: 10px;
        background-color:rgb(255, 118, 193);
        color: white;
        border: none;
        border-radius: 4px;
        cursor: pointer;
    }

    .save-btn:hover {
        background-color:rgb(231, 70, 151);
    }

    
    </style>
</html>