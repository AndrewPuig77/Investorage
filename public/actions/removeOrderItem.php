<?php
// removeOrderItem.php - removes one line from an incoming order
require_once __DIR__ . '/../includes/bootstrap.php';
include '../includes/connection.php';
include '../includes/orderAccess.php';

if (!isset($_SESSION["userID"], $_SESSION["GroupID"])) {
    header("Location: ../logIn.php");
    exit();
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_POST['itemID']) || !isset($_POST['orderID'])) {
    die("Invalid request.");
}
$itemID  = $_POST['itemID'];
$orderID = $_POST['orderID'];

// Must be in this warehouse, and staff can only change their own
if (!findAccessibleOrder($conn, $orderID)) {
    header("Location: ../orderManagement.php?error=" . urlencode("Order not found, or you do not have permission to edit it."));
    exit();
}

// OrderID is text: binding it as a number would match other orders
$stmt = $conn->prepare("DELETE FROM OrderItems WHERE id = ? AND OrderID = ?");
$stmt->bind_param("is", $itemID, $orderID);
$stmt->execute();
if ($stmt->affected_rows) note($conn, 'orders', "Took an item off order $orderID");
$stmt->close();

mysqli_close($conn);
header("Location: ../editOrder.php?orderID=" . urlencode($orderID) . "&message=" . urlencode("Order item removed."));
exit();
