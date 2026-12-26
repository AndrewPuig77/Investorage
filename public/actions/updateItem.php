<?php
// updateItem.php - saves the edit panel on the inventory page
require_once __DIR__ . '/../includes/bootstrap.php';
include '../includes/connection.php';
include '../includes/spots.php';
include '../includes/batches.php';
include '../includes/undo.php';
include '../includes/inventoryReturn.php';
include '../includes/orderRules.php';
include '../includes/codes.php';
include '../includes/contacts.php';

if (!isset($_SESSION["userID"]) || !isset($_SESSION["GroupID"])) {
    header("Location: ../logIn.php");
    exit();
}
$User_Id     = $_SESSION["userID"];
$GroupID     = $_SESSION["GroupID"];
$returnQuery = $_POST['return'] ?? '';

function backToList($returnQuery, $key, $text, array $extra = []) {
    header("Location: " . inventoryListUrl($returnQuery, $key, $text, $extra));
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || empty($_POST['sku'])) {
    backToList($returnQuery, 'error', 'Choose an item to update.');
}

$sku             = $_POST['sku'];
$price           = trim($_POST['price'] ?? '');
$cost            = trim($_POST['cost'] ?? '');
$stock           = trim($_POST['stock'] ?? '');
$lowStockWarning = trim($_POST['lowStockWarning'] ?? '');
$status          = $_POST['status'] ?? '';
$seenStock       = $_POST['seenStock'] ?? '';   // the stock when the panel was opened
$allowedStatuses = ['In-Stock', 'Ordered', 'Backordered', 'Reserved', 'Dropped'];

if (!is_numeric($price) || $price < 0) {
    backToList($returnQuery, 'error', 'Selling price must be a number, 0 or more.');
}
if ($cost !== '' && (!is_numeric($cost) || $cost < 0)) {
    backToList($returnQuery, 'error', 'Cost must be a number, 0 or more, or left empty.');
}
if (!ctype_digit($stock)) {
    backToList($returnQuery, 'error', 'Stock must be a whole number, 0 or more.');
}
if (!ctype_digit($lowStockWarning)) {
    backToList($returnQuery, 'error', 'Warning level must be a whole number, 0 or more.');
}
if (orderLineProblem($price, $stock, $lowStockWarning) !== null || ($cost !== '' && orderLineProblem($cost, 0, 0) !== null)) {
    backToList($returnQuery, 'error', 'One of those numbers is too big.');
}
if (!in_array($status, $allowedStatuses, true)) {
    backToList($returnQuery, 'error', 'Pick a status from the list.');
}

$supplier = contactName($_POST['supplier'] ?? '');
if ($supplier === null) {
    backToList($returnQuery, 'error', "The supplier's name can have up to 190 characters.");
}

try {
    // Old values for the audit log; scoped to the warehouse so teammates' items can be edited too
    $conn->begin_transaction();
    $oldStmt = $conn->prepare("SELECT InventoryID, Name, SalesPrice, CostPrice, Stock, Status, LowStockWarning, Barcode, SupplierID FROM Inventory WHERE SKU = ? AND GroupID = ? FOR UPDATE");
    $oldStmt->bind_param("si", $sku, $GroupID);
    $oldStmt->execute();
    $old = $oldStmt->get_result()->fetch_assoc();
    $oldStmt->close();

    if (!$old) {
        backToList($returnQuery, 'error', 'That item is no longer in your warehouse.');
    }
    // Saving the number from an old page would wipe out what someone else just did
    if ($seenStock !== '' && $seenStock !== (string) $old['Stock']) {
        $conn->rollback();
        backToList($returnQuery, 'error', "Stock of {$old['Name']} changed to {$old['Stock']} while you were editing, so nothing was saved. Check it and save again.");
    }
    // Pages from before barcodes don't send one
    $barcode = is_string($_POST['barcode'] ?? null) ? trim($_POST['barcode']) : (string) $old['Barcode'];
    if ($barcode !== (string) $old['Barcode'] && ($problem = barcodeProblem($conn, $GroupID, $barcode, (int) $old['InventoryID']))) {
        $conn->rollback();
        backToList($returnQuery, 'error', $problem . ' Nothing was saved.');
    }
    $barcode = $barcode === '' ? null : $barcode;
    $before = itemState($conn, $old['InventoryID'], $GroupID);

    $stmt = $conn->prepare("UPDATE Inventory SET SalesPrice = ?, CostPrice = ?, Stock = ?, Status = ?, LowStockWarning = ?, Barcode = ?, SupplierID = ? WHERE SKU = ? AND GroupID = ?");
    $supplierID = isset($_POST['supplier']) ? contactNamed($conn, $GroupID, 'supplier', $supplier) : $old['SupplierID'];
    $priceValue = (float) $price;
    $costValue  = $cost === '' ? null : (float) $cost;
    $stockValue = (int) $stock;
    $lowValue   = (int) $lowStockWarning;
    $stmt->bind_param("ddisisisi", $priceValue, $costValue, $stockValue, $status, $lowValue, $barcode, $supplierID, $sku, $GroupID);
    $stmt->execute();
    $stmt->close();
    trimSpots($conn, $old['InventoryID'], $stockValue);
    takeBatches($conn, $old['InventoryID'], (int) $old['Stock'], $stockValue);

    $oldValue   = "Price={$old['SalesPrice']}; Cost=" . ($old['CostPrice'] ?? 'none') . "; Stock={$old['Stock']}; Status={$old['Status']}; LowWarn={$old['LowStockWarning']}";
    $newValue   = "Price=$priceValue; Cost=" . ($costValue ?? 'none') . "; Stock=$stockValue; Status=$status; LowWarn=$lowValue" . ($barcode === $old['Barcode'] ? '' : '; Barcode=' . ($barcode ?? 'none')) . ((int) $supplierID === (int) $old['SupplierID'] ? '' : '; Supplier=' . ($supplier === '' ? 'none' : $supplier));
    $changeType = "updateInventory";
    $logStmt = $conn->prepare("INSERT INTO inventory_log (SKU, ChangeType, OldValue, NewValue, CreatedAt, User_Id) VALUES (?, ?, ?, ?, NOW(), ?)");
    $logStmt->bind_param("ssssi", $sku, $changeType, $oldValue, $newValue, $User_Id);
    $logStmt->execute();
    $logStmt->close();
    $after = itemState($conn, $old['InventoryID'], $GroupID);
    $conn->commit();
} catch (mysqli_sql_exception $e) {
    $conn->rollback();
    error_log("updateItem.php: " . $e->getMessage());
    backToList($returnQuery, 'error', 'Something went wrong saving that item. Please try again.');
}

$conn->close();
backToList($returnQuery, 'message', "Saved changes to {$old['Name']}.", $before === $after ? [] : ['undo' => rememberUndo($GroupID, [compact('before', 'after')])]);
