<?php
session_start();
header('Content-Type: application/json');
include './db_connect.php';

$response = ['success' => false, 'message' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['rider_id']) || !isset($_POST['status'])) {
        echo json_encode(['success' => false, 'message' => 'Missing parameters']);
        exit;
    }

    $rider_id = intval($_POST['rider_id']);
    $status = ($_POST['status'] === 'Online') ? 'Online' : 'Offline';

    try {
        $stmt = $pdo->prepare("UPDATE Riders SET availability_status = :status WHERE rider_id = :rider_id");
        $stmt->execute(['status' => $status, 'rider_id' => $rider_id]);

        if ($stmt->rowCount() > 0) {
            $response['success'] = true;
            $response['message'] = 'Rider status updated successfully.';
        } else {
            $response['message'] = 'Rider not found or status already the same.';
        }
    } catch (PDOException $e) {
        error_log("Database error updating rider status: " . $e->getMessage());
        $response['message'] = 'Database error: ' . $e->getMessage();
    }
} else {
    $response['message'] = 'Invalid request method.';
}

echo json_encode($response);
?>
