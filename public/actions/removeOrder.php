<?php
// removeOrder.php - deletes an incoming order and its items
require_once __DIR__ . '/../includes/bootstrap.php';
include '../includes/connection.php';
include '../includes/orderAccess.php';

if (!isset($_SESSION["userID"], $_SESSION["GroupID"])) {
    header("Location: ../logIn.php");
    exit();
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_POST['orderID'])) {
    die("Invalid request.");
}
$orderID = $_POST['orderID'];

// Must be in this warehouse, and staff can only delete their own
if (!findAccessibleOrder($conn, $orderID)) {
    header("Location: ../orderManagement.php?error=" . urlencode("Order not found, or you do not have permission to delete it."));
    exit();
}

// Both or neither; the order first, so someone checking it in right now finishes or finds it gone
try {
    $conn->begin_transaction();
    foreach (['Orders', 'OrderItems'] as $table) {
        $stmt = $conn->prepare("DELETE FROM $table WHERE OrderID = ?");
        $stmt->bind_param("s", $orderID);
        $stmt->execute();
        $stmt->close();
    }
    note($conn, 'orders', "Deleted order $orderID");
    $conn->commit();
} catch (mysqli_sql_exception $e) {
    $conn->rollback();
    error_log("removeOrder.php: " . $e->getMessage());
    header("Location: ../orderManagement.php?error=" . urlencode("Something went wrong. The order was not deleted."));
    exit();
}

mysqli_close($conn);
header("Location: ../orderManagement.php?message=" . urlencode("Deleted order $orderID."));
exit();
