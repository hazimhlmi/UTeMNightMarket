<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>UTeM Night Market Rider Dashboard</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <link rel="stylesheet" href="style.css">

    <style>
        
        .sidebar-nav a.active-link {
            background-color: #e0e7ff; 
            color: #4f46e5; 
            font-weight: 600; 
            border-left: 4px solid #4f46e5;
            box-shadow: 0 1px 3px 0 rgba(0, 0, 0, 0.1), 0 1px 2px 0 rgba(0, 0, 0, 0.06); 
            position: relative;
        }

        .logo{
            
            width: 200px;
            height: 40px;
            margin-bottom: 10px;
            object-fit: contain; 
        }

       
        .sidebar-nav a.active-link i {
            color: #4f46e5; 
        }

       
        .sidebar-nav a {
            transition-property: background-color, color, box-shadow, border-color;
            transition-duration: 0.3s; 
        }
    </style>
</head>

<body class="flex-body">

    <?php
    $current_page = basename($_SERVER['PHP_SELF']);
    $logo_path = 'NightMarketLogo.png'; 
    $logo_src = file_exists($logo_path) ? $logo_path : 'https://placehold.co/200x40/cccccc/333333?text=Logo'; 
    ?>

    <aside class="sidebar">
        <div class="sidebar-header">
            <div class="logo-container">
                <!-- Corrected href to navigate from current PHP file's directory up one level, then into Frontend/Customer/ -->
                <a href="../main-dashboard.html">
                    <img src="<?php echo htmlspecialchars($logo_src); ?>" alt="UTeM Night Market Logo" class="logo">
                </a>
            </div>
            <div class="rider-page-title-wrapper">
                <p class="rider-page-text">Rider Page</p>
            </div>
        </div>

        <nav class="sidebar-nav">
            <ul>
                <li>
                    <a href="index.php" class="<?php echo ($current_page == 'index.php') ? 'active-link' : ''; ?>">
                        <i class="fas fa-chart-line"></i>
                        Rider Dashboard
                    </a>
                </li>
                <li>
                    <a href="./availabledeliveries.php" class="<?php echo ($current_page == 'availabledeliveries.php') ? 'active-link' : ''; ?>">
                        <i class="fas fa-boxes"></i>
                        Available Deliveries
                    </a>
                </li>
                <li>
                    <a href="./deliveryhistory.php" class="<?php echo ($current_page == 'deliveryhistory.php') ? 'active-link' : ''; ?>">
                        <i class="fas fa-history"></i>
                        Delivery History
                    </a>
                </li>
                <li>
                    <a href="riderprofile.php" class="<?php echo ($current_page == 'riderprofile.php') ? 'active-link' : ''; ?>">
                        <i class="fas fa-user-circle"></i>
                        Profile
                    </a>
                </li>
            </ul>
        </nav>
    </aside>
    <script src="js/script.js"></script> 
</body>
</html>
