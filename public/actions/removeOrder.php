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

$stmt = $conn->prepare("DELETE FROM OrderItems WHERE OrderID = ?");
$stmt->bind_param("s", $orderID);
$stmt->execute();
$stmt->close();

$stmt = $conn->prepare("DELETE FROM Orders WHERE OrderID = ?");
$stmt->bind_param("s", $orderID);
$stmt->execute();
$stmt->close();

mysqli_close($conn);
header("Location: ../orderManagement.php?message=" . urlencode("Order removed successfully."));
exit();
