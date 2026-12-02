<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard</title>
    <link rel="stylesheet" href="style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <script src="script.js"></script>
</head>
<body>

    <!-- Sidebar -->

    <div class="sidebar">
    <div class="sidebar-header">
        <a>
           <a href="../main-dashboard.html" style="display: flex; align-items: center; text-decoration: none;">
        <img src="NightMarketLogo.png" alt="UTeM Logo" class="utem-logo">

    </a>
        </a>
        
        <div class="utem-title">Admin Page</div>
        
    </div>
    <ul class="sidebar-menu">
        <li class="menu-item " data-page="dashboard.php">
            <a href="dashboard.php">
                <i class="fas fa-th-large"></i> Dashboard
            </a>
        </li>
        <li class="menu-item" data-page="user-management.php">
            <a href="usermanagement.php">
                <i class="fas fa-users"></i> User Management
            </a>
        </li>
        <li class="menu-item" data-page="order-overview.php">
            <a href="Orderoverview.php">
                <i class="fas fa-clipboard-list"></i> Order Overview
            </a>
        </li>
       
       
    </ul>
</div>

   
</body>
</html>