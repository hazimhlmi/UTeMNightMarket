<!DOCTYPE html>
<html lang="en">
<head>
     <title>Admin Page</P></title>
    <link rel="stylesheet" href="style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <link rel="stylesheet" href="https://cdn.datatables.net/1.13.4/css/jquery.dataTables.min.css">
    <script src="https://cdn.datatables.net/1.13.4/js/jquery.dataTables.min.js"></script>
</head>
<body>
    <?php 
    include 'SideBar.php'; 
   include 'dbConnect.php';?>

 <div class="content-wrapper">
        <div class="header-section">
            <h1>User Management</h1>
            <p class="sub-header">UTeM Night Market</p>
        </div>
        
        <div class="userr-section">
            <h2>Vendor</h2>
        
            <div class="table-container" id ="vendorTableContainer">
                <table id ="vendorTable">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>NAME</th>
                            <th>E-MAIL</th>
                            <th>STALL NAME</th>
                            <th>PHONE</th>
                            <th>ACTION</th>
                        </tr>
                    </thead>

                    <!-- Vendor Section -->
                    <tbody>
                        <?php
                                $query = "SELECT * FROM Merchants 
                                JOIN User ON Merchants.user_id = User.user_id";
                                $result = mysqli_query($conn, $query);

                                while ($row = mysqli_fetch_assoc($result)) {
                                    echo "<tr>";
                                    echo "<td>V" . $row['merchant_id'] . "</td>";
                                    echo "<td class='name-cell'>";
                                    $profilePic = $row['profile_picture_url'];
                                    $name = $row['name'];
                                    $firstLetter = !empty($name) ? strtoupper(substr($name, 0, 1)) : 'U';
                                    if (!empty($profilePic)) {
                                        echo "<img src='" . htmlspecialchars($profilePic) . "' class='profile-pic' alt='Profile Picture' 
                                            onerror=\"this.onerror=null;this.src='https://placehold.co/40x40/dc3545/FFFFFF?text=$firstLetter';\">";
                                    } else {
                                        echo "<img src='https://placehold.co/40x40/dc3545/FFFFFF?text=$firstLetter' class='profile-pic' alt='Profile Picture'>";
                                    }
                                    echo "<span class='name-text'>" . nl2br(htmlspecialchars($name)) . "</span>
                                        </td>";
                                    echo "<td>" . $row['email'] . "</td>";
                                    echo "<td>" . nl2br($row['store_name']) . "</td>";
                                    echo "<td>" . $row['phone_number'] . "</td>";
                                    
                            
                                    
                                    echo "<td class='action-links'>
                                        <a href='editUser.php?type=vendor&id=" . $row['merchant_id'] . "'>Edit</a> / 
                                        <a href='deleteUser.php?type=vendor&id=" . $row['merchant_id'] . "' onclick='return confirm(\"Are you sure you want to delete this vendor?\")'>Delete</a>
                                        </td>";

                                    echo "</tr>";
                                        }
                         ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Rider Section --> 
        <div class="userr-section">
            <h2>Rider</h2>
            
            <div class="table-Rider" id="riderTableContainer">
                <table id="riderTable">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>NAME</th>
                            <th>E-MAIL</th>
                            <th>VEHICLE</th>
                            <th>PHONE</th>
                            <th>TOTAL DELIVERY CHARGES (RM)</th>
                            <th>ACTION</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        $query = "SELECT Riders.*, User.*, 
                                    (SELECT SUM(delivery_charge) 
                                     FROM Orders 
                                     WHERE Orders.rider_id = Riders.rider_id) AS total_delivery_charge
                                  FROM Riders 
                                  JOIN User ON Riders.user_id = User.user_id";
                        $result = mysqli_query($conn, $query);

                        while ($row = mysqli_fetch_assoc($result)) {
                            echo "<tr>";
                            echo "<td>R" . $row['rider_id'] . "</td>";
                            echo "<td class='name-cell'>";
                            $profilePic = $row['profile_picture_url'];
                            $name = $row['name'];
                            $firstLetter = !empty($name) ? strtoupper(substr($name, 0, 1)) : 'U';
                            if (!empty($profilePic)) {
                                echo "<img src='" . htmlspecialchars($profilePic) . "' class='profile-pic' alt='Profile Picture' 
                                    onerror=\"this.onerror=null;this.src='https://placehold.co/40x40/dc3545/FFFFFF?text=$firstLetter';\">";
                            } else {
                                echo "<img src='https://placehold.co/40x40/dc3545/FFFFFF?text=$firstLetter' class='profile-pic' alt='Profile Picture'>";
                            }
                            echo "<span class='name-text'>" . nl2br(htmlspecialchars($name)) . "</span>
                                </td>";
                            echo "<td>" . $row['email'] . "</td>";
                            echo "<td>" . $row['vehicle_type'] . "<br>" . $row['driving_license'] . "</td>";
                            echo "<td>" . $row['phone_number'] . "</td>";
                            echo "<td>" . number_format($row['total_delivery_charge'] ?? 0, 2) . "</td>";
                            echo "<td class='action-links'>
                                    <a href='editUser.php?type=rider&id=" . $row['rider_id'] . "'>Edit</a> / 
                                    <a href='deleteUser.php?type=rider&id=" . $row['rider_id'] . "' onclick='return confirm(\"Are you sure you want to delete this rider?\")'>Delete</a>
                                    </td>";
                            echo "</tr>";
                        }
                        ?>
                    </tbody>
                </table>   
            </div>
        </div>

        <!-- Customer Section -->

        <div class="userr-section">
            <h2>Customer</h2>
            
            <div class="table-Customer" id="customerTableContainer">
                <table id="customerTable" class="display">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>NAME</th>
                            <th>E-MAIL</th>
                            <th>PHONE</th>
                            <th>ADDRESS</th>
                            <th>TOTAL SPEND (RM)</th>
                            <th>TOTAL ORDERS</th>
                            <th>ACTION</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        $query = "SELECT Customer.*, User.*, Address.*, 
                                        (SELECT SUM(total_price) FROM Orders WHERE Orders.customer_id = Customer.customer_id AND Orders.order_status = 'Delivered') AS total_spend,
                                        (SELECT COUNT(*) FROM Orders WHERE Orders.customer_id = Customer.customer_id) AS total_orders
                                  FROM Customer 
                                  JOIN User ON Customer.user_id = User.user_id
                                  LEFT JOIN Address ON Customer.address_id = Address.address_id";
                        $result = mysqli_query($conn, $query);

                        while ($row = mysqli_fetch_assoc($result)) {
                            echo "<tr>";
                            echo "<td>C" . $row['customer_id'] . "</td>";
                            echo "<td class='name-cell'>";
                            $profilePic = $row['profile_picture_url'];
                            $name = $row['name'];
                            $firstLetter = !empty($name) ? strtoupper(substr($name, 0, 1)) : 'U';
                            if (!empty($profilePic)) {
                                echo "<img src='" . htmlspecialchars($profilePic) . "' class='profile-pic' alt='Profile Picture' 
                                    onerror=\"this.onerror=null;this.src='https://placehold.co/40x40/dc3545/FFFFFF?text=$firstLetter';\">";
                            } else {
                                echo "<img src='https://placehold.co/40x40/dc3545/FFFFFF?text=$firstLetter' class='profile-pic' alt='Profile Picture'>";
                            }
                            echo "<span class='name-text'>" . nl2br(htmlspecialchars($name)) . "</span>
                                  </td>";
                            echo "<td>" . $row['email'] . "</td>";
                            echo "<td>" . $row['phone_number'] . "</td>";
                            echo "<td>" . nl2br($row['address_line'] . ", " . $row['city'] . ", " . $row['state'] . ", " . $row['postal_code']) . "</td>";
                            echo "<td>" . number_format($row['total_spend'] ?? 0, 2) . "</td>";
                            echo "<td>" . ($row['total_orders'] ?? 0) . "</td>";
                            echo "<td class='action-links'>
                                <a href='editUser.php?type=customer&id=" . $row['customer_id'] . "'>Edit</a> / 
                                <a href='deleteUser.php?type=customer&id=" . $row['customer_id'] . "' onclick='return confirm(\"Are you sure you want to delete this customer?\")'>Delete</a>
                                </td>";
                            echo "</tr>";
                        }
                        ?>
                    </tbody>
                </table>
            </div>
        </div>
</body>



<!-- Java Scripts -->
<script>
// seraching untuk Customer Table
    $(document).ready(function () {
    $('#customerTable').DataTable({
        "pageLength": 5,
        "lengthMenu": [5, 10, 25, 50],
        "ordering": true
    });
});
//searching untuk Vendor Table
$(document).ready(function () {
    $('#vendorTable').DataTable({
        "pageLength": 5,
        "lengthMenu": [5, 10, 25, 50],
        "ordering": true
    });
});
//searching untuk Rider Table
$(document).ready(function () {
    $('#riderTable').DataTable({
        "pageLength": 5,
        "lengthMenu": [5, 10, 25, 50],
        "ordering": true
    });
});


</script>

    </html>



