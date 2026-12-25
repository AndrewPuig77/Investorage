<?php
// updateOrder.php - saves the edit order page
require_once __DIR__ . '/../includes/bootstrap.php';
include '../includes/connection.php';
include '../includes/orderAccess.php';

if (!isset($_SESSION["userID"], $_SESSION["GroupID"])) {
    header("Location: ../logIn.php");
    exit();
}
// Require POST and orderID.
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_POST['orderID'])) {
    die("Invalid request.");
}
$orderID = $_POST['orderID'];
$items   = isset($_POST['items']) ? $_POST['items'] : [];

// Must be in this warehouse, and staff can only change their own
if (!findAccessibleOrder($conn, $orderID)) {
    header("Location: ../orderManagement.php?error=" . urlencode("Order not found, or you do not have permission to edit it."));
    exit();
}

$totalAmount = 0.0;

$updateLine = $conn->prepare("
    UPDATE OrderItems
    SET SKU = ?, Name = ?, Category = ?, Description = ?, SalesPrice = ?, Stock = ?, Quantity = ?, LowStockWarning = ?, Status = ?
    WHERE id = ? AND OrderID = ?
");
foreach ($items as $item) {
    $salesPrice      = floatval($item['SalesPrice']);
    // The order quantity; Confirm Delivery adds Quantity to inventory, so keep both in step
    $stock           = intval($item['Stock']);
    $lowStockWarning = intval($item['LowStockWarning']);

    $totalAmount += $salesPrice * $stock;

    $updateLine->bind_param("ssssdiiisis", $item['SKU'], $item['Name'], $item['Category'], $item['Description'], $salesPrice, $stock, $stock, $lowStockWarning, $item['Status'], $item['id'], $orderID);
    $updateLine->execute();
}
$updateLine->close();

$updateOrder = $conn->prepare("UPDATE Orders SET TotalAmount = ? WHERE OrderID = ?");
$updateOrder->bind_param("ds", $totalAmount, $orderID);
$updateOrder->execute();
$updateOrder->close();

mysqli_close($conn);
header("Location: ../orderManagement.php?message=" . urlencode("Order updated successfully."));
exit();
