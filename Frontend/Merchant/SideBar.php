<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Merchant Dashboard</title>
    <link rel="stylesheet" href="style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <script src="script.js"></script>
</head>
<body>

    <!-- Sidebar -->

    <div class="sidebar">
    <div class="sidebar-header">
        <!-- The utem-logo is now wrapped in an anchor tag to make it clickable -->
        <a href="../main-dashboard.html">
            <img src="UtemNightMarket.png" alt="UTeM Logo" class="utem-logo" height="50px" width="200px">
        </a>
        <div class="utem-title">Merchant Page</div>

    </div>
    <ul class="sidebar-menu">
        <li class="menu-item " data-page="profile.php">
            <a href="profile.php">
                <i class="fas fa-user"></i> Profile
            </a>
        </li>
        <li class="menu-item" data-page="order-history.php">
            <a href="order-history.php">
                <i class="fas fa-users"></i> Order History
            </a>
        </li>
        <li class="menu-item" data-page="store-profile .php">
            <a href="store-profile.php">
                <i class="fas fa-clipboard-list"></i> Store Profile
            </a>
        </li>
        <li class="menu-item" data-page="menu-items.php">
            <a href="menu-items.php">
                <i class="fas fa-wallet"></i> Menu Items
            </a>
        </li>
        <li class="menu-item" data-page="orders.php">
            <a href="orders.php">
                <i class="fas fa-comment-alt"></i> Orders
            </a>
        </li>
        <li class="menu-item" data-page="earnings.php">
            <a href="earnings.php">
                <i class="fas fa-coins"></i> Earnings
            </a>
        </li>
    </ul>
</div>
    
</body>
</html>
