<?php
// updateOrder.php - saves the edit order page
require_once __DIR__ . '/../includes/bootstrap.php';
include '../includes/connection.php';
include '../includes/orderAccess.php';
include '../includes/orderRules.php';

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

function backToEdit($orderID, $text) {
    header("Location: ../editOrder.php?" . http_build_query(['orderID' => $orderID, 'error' => $text]));
    exit();
}

// Check every line before saving any of them
if (!is_array($items)) {
    backToEdit($orderID, "Those changes could not be read. Nothing was saved.");
}
foreach ($items as $item) {
    foreach (['SKU', 'Name', 'Category', 'Description', 'Status', 'id'] as $key) {
        if (!is_array($item) || !is_string($item[$key] ?? null)) {
            backToEdit($orderID, "Those changes could not be read. Nothing was saved.");
        }
    }
    $problem = orderLineProblem($item['SalesPrice'] ?? '', $item['Stock'] ?? '', $item['LowStockWarning'] ?? '');
    if ($problem !== null) {
        backToEdit($orderID, "{$item['Name']}: $problem. Nothing was saved.");
    }
}

try {
    $conn->begin_transaction();
    $updateLine = $conn->prepare("
        UPDATE OrderItems
        SET SKU = ?, Name = ?, Category = ?, Description = ?, SalesPrice = ?, Stock = ?, Quantity = ?, LowStockWarning = ?, Status = ?
        WHERE id = ? AND OrderID = ?
    ");
    foreach ($items as $item) {
        $salesPrice      = round((float) $item['SalesPrice'], 2);
        // The order quantity; Confirm Delivery adds Quantity to inventory, so keep both in step
        $stock           = (int) trim($item['Stock']);
        $lowStockWarning = (int) trim($item['LowStockWarning']);

        $updateLine->bind_param("ssssdiiisis", $item['SKU'], $item['Name'], $item['Category'], $item['Description'], $salesPrice, $stock, $stock, $lowStockWarning, $item['Status'], $item['id'], $orderID);
        $updateLine->execute();
    }
    $updateLine->close();

    // From the saved lines, so the total is right whichever of them were sent
    $updateOrder = $conn->prepare("UPDATE Orders SET TotalAmount = (SELECT COALESCE(SUM(SalesPrice * Quantity), 0) FROM OrderItems WHERE OrderID = ?) WHERE OrderID = ?");
    $updateOrder->bind_param("ss", $orderID, $orderID);
    $updateOrder->execute();
    $updateOrder->close();
    $conn->commit();
} catch (mysqli_sql_exception $e) {
    $conn->rollback();
    error_log("updateOrder.php: " . $e->getMessage());
    backToEdit($orderID, "Something went wrong saving the order. Nothing was saved.");
}

mysqli_close($conn);
header("Location: ../orderManagement.php?message=" . urlencode("Saved the changes to $orderID."));
exit();
