<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>UTeM Night Market Customer Dashboard</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        /* --- General Body and Layout (Common to all pages including this navigation) --- */
        body {
            font-family: 'Inter', sans-serif; /* Ensures Inter font is applied globally */
            margin: 0;
            background-color: #f0f2f5; /* Light grey background for the entire page */
            display: flex; /* Enables flexbox for the body to arrange sidebar and main content */
            min-height: 100vh; /* Ensures body takes full viewport height */
        }

        /* --- Sidebar Styles --- */
        .sidebar {
            width: 250px; /* Fixed width for the sidebar */
            background-color: #ffffff; /* White background for sidebar */
            box-shadow: 2px 0 5px rgba(0, 0, 0, 0.1); /* Subtle shadow to the right */
            padding: 20px 0;
            display: flex;
            flex-direction: column;
            align-items: center;
            flex-shrink: 0; /* Prevents sidebar from shrinking when main content grows */
        }

        .sidebar-header {
            width: 100%;
            text-align: center;
            margin-bottom: 20px;
            padding: 0 20px;
        }

        .logo-container {
            padding: 10px 0;
        }

        /* Added style for the link around the logo */
        .logo-container a {
            display: block; /* Make the link a block element to contain the image */
            text-decoration: none; /* Remove underline from the link */
        }

        .logo {
            width: 200px; /* Specific width for the logo image */
            height: 40px; /* Specific height for the logo image */
            object-fit: contain; /* Ensures the logo fits within its dimensions */
        }

        .sidebar-nav {
            width: 100%; /* Ensures navigation takes full width of sidebar */
        }

        .sidebar-nav ul {
            list-style: none; /* Removes bullet points from list items */
            padding: 0;
            margin: 0;
            width: 100%;
        }

        .sidebar-nav li {
            width: 100%;
        }

        .sidebar-nav a {
            display: flex; /* Aligns icon and text horizontally */
            align-items: center;
            padding: 12px 20px;
            color: #4a5568; /* Greyish text color for links */
            text-decoration: none; /* Removes underline from links */
            font-size: 1.05em;
            font-weight: 500;
            margin-bottom: 5px;
            border-left: 4px solid transparent; /* Creates space for active link indicator */
            border-radius: 0 8px 8px 0; /* Rounded corners on the right side of the link item */
            transition: all 0.2s ease-in-out; /* Smooth transition for hover effects */
        }

        .sidebar-nav a:hover {
            background-color: #edf2f7; /* Lighter grey background on hover */
            color: #2d3748; /* Darker text on hover */
        }

        .sidebar-nav a i {
            margin-right: 15px; /* Space between icon and text */
            font-size: 1.2em;
            color: #718096; /* Icon color */
        }

        /* Active Link Styles */
        .sidebar-nav a.active-link {
            background-color: #e0e7ff; /* Light blue background for active link */
            color: #4f46e5; /* Blue text for active link */
            font-weight: 600;
            border-left: 4px solid #4f46e5; /* Strong blue border for active link */
            box-shadow: 0 1px 3px 0 rgba(0, 0, 0, 0.1), 0 1px 2px 0 rgba(0, 0, 0, 0.06); /* Subtle shadow */
            position: relative; /* Needed for box-shadow to apply correctly */
        }

        .sidebar-nav a.active-link i {
            color: #4f46e5; /* Blue icon for active link */
        }

        /* --- Main Content Area (Common to pages using this navigation) --- */
        .main-content {
            flex-grow: 1; /* Allows main content to fill remaining space */
            padding: 20px;
            box-sizing: border-box; /* Include padding in width/height */
            overflow-y: auto; /* Enable scrolling for content if it overflows */
            display: flex; /* Use flexbox to center content vertically/horizontally */
            justify-content: center; /* Center horizontally */
        }

        /* Container for page specific content to keep it centered and clean */
        .container {
            width: 100%;
            margin: 0; /* No automatic margin if flex-box parent handles centering */
            padding: 20px; /* Padding inside the container */
            background-color: #ffffff; /* White background for page content */
            border-radius: 8px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.05); /* Subtle shadow for the container */
            box-sizing: border-box; /* Include padding and border in the element's total width and height */
        }

        /* Responsive adjustments for overall layout */
        @media (max-width: 768px) {
            body {
                flex-direction: column; /* Stack sidebar and main content on small screens */
            }

            .sidebar {
                width: 100%;
                height: auto;
                padding: 10px 0;
                box-shadow: 0 2px 5px rgba(0, 0, 0, 0.1);
            }

            .sidebar-nav ul {
                display: flex;
                justify-content: space-around;
                flex-wrap: wrap; /* Allow nav items to wrap */
            }

            .sidebar-nav li {
                width: auto; /* Allow items to size naturally */
                flex-grow: 1; /* Distribute space evenly */
                text-align: center;
            }

            .sidebar-nav a {
                justify-content: center; /* Center content in nav item */
                border-left: none; /* Remove left border */
                border-bottom: 4px solid transparent; /* Add bottom border for active indicator */
                border-radius: 0;
            }

            .sidebar-nav a i {
                margin-right: 5px; /* Less space for icons */
            }

            .sidebar-nav a.active-link {
                border-left: none;
                border-bottom: 4px solid #4f46e5; /* Active indicator at bottom */
            }

            .main-content {
                padding: 15px;
            }

            .container {
                padding: 15px;
            }
        }

        @media (max-width: 480px) {
            .sidebar-nav a {
                font-size: 0.9em;
                padding: 10px 5px;
            }

            .sidebar-nav a i {
                font-size: 1em;
                margin-right: 5px;
            }
        }
    </style>
</head>

<body>
    <?php
    // Get the current page filename to apply the 'active-link' class
    $current_page = basename($_SERVER['PHP_SELF']);

    // Path to your logo; fallback to a placeholder if not found
    $logo_path = '../../Assets/icons/Logo.svg'; // Adjust the path as necessary
    $logo_src = 'https://placehold.co/200x40/cccccc/333333?text=Logo'; // Fallback placeholder
    if (file_exists($logo_path)) {
        $logo_src = $logo_path;
    }
    ?>

    <aside class="sidebar">
        <div class="sidebar-header">
            <div class="logo-container">
                <!-- FIX: Added <a> tag around the logo image to make it clickable and link to main-dashboard.php -->
                <a href="../main-dashboard.html">
                    <img src="<?php echo htmlspecialchars($logo_src); ?>" alt="UTeM Night Market Logo" class="logo" onerror="this.onerror=null;this.src='https://placehold.co/200x40/cccccc/333333?text=Logo';">
                </a>
            </div>
        </div>

        <nav class="sidebar-nav">
            <ul>
                <li>
                    <a href="customerprofile.php" class="<?php echo ($current_page == 'customerprofile.php') ? 'active-link' : ''; ?>">
                        <i class="fas fa-user-circle"></i> Profile
                    </a>
                </li>
                <li>
                    <a href="customerorderhistory.php" class="<?php echo ($current_page == 'customerorderhistory.php') ? 'active-link' : ''; ?>">
                        <i class="fas fa-history"></i> Order History
                    </a>
                </li>
            </ul>
        </nav>
    </aside>
    <!-- The script.js might be for other functionalities, keep it if needed -->
    <!-- <script src="js/script.js"></script> -->
</body>
</html>
