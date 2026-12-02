<!DOCTYPE html>
<html lang="en">
<head>
     <title>Admin Page</title>
    <link rel="stylesheet" href="style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
   
</head>
<body>
    <?php include 'SideBar.php';  ?>
     <?php include 'dbConnect.php'; ?>
    <div class="content-wrapper">
    <div class="header-section">
        <h1>Dashboard</h1>
        <div class="sub-header">
            <p>UTeM Night Market</p>
        </div>
 

       
        <?php
// Count Customers
$customerResult = mysqli_query($conn, "SELECT COUNT(*) AS total FROM Customer");
$customerCount = mysqli_fetch_assoc($customerResult)['total'];

// Count Vendors
$vendorResult = mysqli_query($conn, "SELECT COUNT(*) AS total FROM Merchants");
$vendorCount = mysqli_fetch_assoc($vendorResult)['total'];

// Count Riders
$riderResult = mysqli_query($conn, "SELECT COUNT(*) AS total FROM Riders");
$riderCount = mysqli_fetch_assoc($riderResult)['total'];

// Count Admins
$adminResult = mysqli_query($conn, "SELECT COUNT(*) AS total FROM User WHERE role = 'admin'");
$adminCount = mysqli_fetch_assoc($adminResult)['total'];
?>


    <div class="dashboard-total-users">
    <h2>Total User's</h2>
    <div class="users-grid">
        <div class="user-card customer-card">
            <div class="card-label">Customers</div>
            <div class="card-value"><?php echo $customerCount;?></div>
        </div>
        <div class="user-card vendor-card">
            <div class="card-label">Vendors</div>
            <div class="card-value"><?php echo $vendorCount;?></div>
        </div>
        <div class="user-card rider-card">
            <div class="card-label">Riders</div>
            <div class="card-value"><?php echo $riderCount;?></div>
        </div>
         <div class="user-card rider-card">
            <div class="card-label">Admin</div>
            <div class="card-value"><?php echo $adminCount;?></div>
        </div>

    </div>
</div>
<?php
include 'dbConnect.php';

// 1. Delete old settlements (optional, for clean re-generation)
mysqli_query($conn, "TRUNCATE TABLE settlements");

// 2. Get all delivered orders, grouped by merchant and month
$sql = "
    SELECT 
        merchant_id,
        YEAR(order_date) AS year,
        MONTH(order_date) AS month,
        SUM(total_price) AS gross_amount
    FROM orders
    WHERE order_status = 'Delivered'
    GROUP BY merchant_id, YEAR(order_date), MONTH(order_date)
";
$result = mysqli_query($conn, $sql);

$commission_rate = 0.10; // 10%

while ($row = mysqli_fetch_assoc($result)) {
    $merchant_id = $row['merchant_id'];
    $gross_amount = $row['gross_amount'];
    $platform_fee = $gross_amount * $commission_rate;
    $net_amount = $gross_amount - $platform_fee;
    $settlement_date = "{$row['year']}-{$row['month']}-01";

    // Insert into settlements
    $insert = "
        INSERT INTO settlements (merchant_id, gross_amount, platform_fee, net_amount, monthly_settlement)
        VALUES ($merchant_id, $gross_amount, $platform_fee, $net_amount, '$settlement_date')
    ";
    mysqli_query($conn, $insert);
}

// 3. Prepare data for dashboard tables

// Revenue and commission by month/year
$revenueData = array_fill_keys(range(1, 12), ['2024' => 0, '2025' => 0]);
$commissionData = array_fill_keys(range(1, 12), ['2024' => 0, '2025' => 0]);

$sql = "
    SELECT 
        YEAR(monthly_settlement) AS year,
        MONTH(monthly_settlement) AS month,
        SUM(net_amount) AS total_revenue,
        SUM(platform_fee) AS total_commission
    FROM settlements
    GROUP BY YEAR(monthly_settlement), MONTH(monthly_settlement)
";
$res = mysqli_query($conn, $sql);
while ($row = mysqli_fetch_assoc($res)) {
    $year = $row['year'];
    $month = $row['month'];
    if (isset($revenueData[$month][$year])) {
        $revenueData[$month][$year] = $row['total_revenue'];
        $commissionData[$month][$year] = $row['total_commission'];
    }
}

// Revenue by vendor
$sqlVendor = "
    SELECT m.store_name, SUM(s.net_amount) AS total_revenue
    FROM settlements s
    JOIN merchants m ON s.merchant_id = m.merchant_id
    GROUP BY s.merchant_id
";
$resultVendor = mysqli_query($conn, $sqlVendor);
?>
<div class="dashboard-revenue">
    <h2>Total Revenue & Commission by Month (2025)</h2>
    <table class="revenue-table">
        <thead>
            <tr>
                <th>Bulan</th>
                <th>Revenue 2025</th>
                <th>Commission 2025</th>
            </tr>
        </thead>
        <tbody>
            <?php
                $months = ["Jan", "Feb", "Mar", "Apr", "May", "Jun", "Jul", "Aug", "Sep", "Oct", "Nov", "Dec"];
                for ($i = 1; $i <= 12; $i++) {
                    echo "<tr>";
                    echo "<td>{$months[$i - 1]}</td>";
                    echo "<td>RM" . number_format($revenueData[$i]['2025'], 2) . "</td>";
                    echo "<td>RM" . number_format($commissionData[$i]['2025'], 2) . "</td>";
                    echo "</tr>";
                }
            ?>
        </tbody>
    </table>

    <h2>Total Revenue & Commission by Merchant (2025)</h2>
    <table class="revenue-table">
        <thead>
            <tr>
                <th>Merchant</th>
                <th>Total Revenue 2025</th>
                <th>Total Commission 2025</th>
            </tr>
        </thead>
        <tbody>
            <?php
            // Query for each merchant's revenue and commission in 2025
            $sqlMerchant = "
                SELECT m.store_name, 
                       SUM(s.net_amount) AS total_revenue, 
                       SUM(s.platform_fee) AS total_commission
                FROM settlements s
                JOIN merchants m ON s.merchant_id = m.merchant_id
                WHERE YEAR(s.monthly_settlement) = 2025
                GROUP BY s.merchant_id
            ";
            $resultMerchant = mysqli_query($conn, $sqlMerchant);
            while ($row = mysqli_fetch_assoc($resultMerchant)) {
                echo "<tr>";
                echo "<td>" . htmlspecialchars($row['store_name']) . "</td>";
                echo "<td>RM" . number_format($row['total_revenue'], 2) . "</td>";
                echo "<td>RM" . number_format($row['total_commission'], 2) . "</td>";
                echo "</tr>";
            }
            ?>
        </tbody>
    </table>


</body>
</html>