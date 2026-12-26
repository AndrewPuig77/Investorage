<?php
require_once __DIR__ . '/../includes/bootstrap.php';
include '../includes/connection.php';
include '../includes/spots.php';

if (!isset($_SESSION["userID"], $_SESSION["GroupID"], $_POST["selectedItems"], $_POST["location"])) {
    header("Location: ../warehouseExport.php?error=" . urlencode("Invalid request or session."));
    exit();
}

$User_Id    = $_SESSION["userID"];
$GroupID    = $_SESSION["GroupID"];
$Role       = $_SESSION["Role"] ?? '';
if ($Role === 'Staff') {
    header("Location: ../exportWarehouseView.php?error=" . urlencode("Only admins can create exports."));
    exit();
}

$selectedItems = $_POST["selectedItems"];
$location      = trim($_POST["location"]);
$quantities    = $_POST["quantity"] ?? [];
$exportedBy    = $_SESSION["userName"] ?? "Unknown";

$exportOrderID = 'EXP_' . randomCode();
$totalItems    = 0;
$totalValue    = 0.0;

function backToExportForm($text) {
    header("Location: ../warehouseExport.php?error=" . urlencode($text));
    exit();
}

// Reject bad input before touching the database
if ($location === '') {
    backToExportForm("Enter where the export is going.");
}
if (!is_array($selectedItems) || empty($selectedItems)
    || count(array_filter($selectedItems, 'is_string')) !== count($selectedItems)) {
    backToExportForm("Enter a quantity for at least one item.");
}
if (count($selectedItems) !== count(array_unique($selectedItems))) {
    backToExportForm("An item was listed more than once.");
}
// The page numbers its rows, so any SKU works: selectedItems[7] goes with quantity[7]
$quantities = is_array($quantities) ? array_combine($selectedItems, array_map(fn($row) => $quantities[$row] ?? '', array_keys($selectedItems))) : [];
foreach ($selectedItems as $sku) {
    $qty = $quantities[$sku] ?? '';
    if (!is_string($qty) || !ctype_digit($qty) || (int) $qty < 1) {
        backToExportForm("Enter a quantity of 1 or more for $sku.");
    }
}
sort($selectedItems, SORT_STRING); // every export locks items in the same order

try {
    $conn->begin_transaction();

    // Lock each stock row, so another export can't take the same stock before this one is saved
    $lock = $conn->prepare("SELECT InventoryID, Name, Category, Stock, SalesPrice FROM Inventory WHERE SKU = ? AND GroupID = ? FOR UPDATE");
    $lines = [];
    foreach ($selectedItems as $sku) {
        $lock->bind_param("si", $sku, $GroupID);
        $lock->execute();
        $item = $lock->get_result()->fetch_assoc();
        $qty  = (int) $quantities[$sku];
        if (!$item) {
            $conn->rollback();
            backToExportForm("One of the selected items is no longer in your warehouse.");
        }
        if ($qty > (int) $item['Stock']) {
            $conn->rollback();
            backToExportForm("Only {$item['Stock']} of {$item['Name']} in stock.");
        }
        $lines[] = ['sku' => $sku, 'qty' => $qty, 'item' => $item];
        $totalItems += $qty;
        $totalValue += $qty * (float) $item['SalesPrice'];
    }

    $order = $conn->prepare("INSERT INTO ExportOrders (ExportOrderID, ExportDate, Destination, ExportedBy, UserID, GroupID, TotalItems, TotalValue) VALUES (?, NOW(), ?, ?, ?, ?, ?, ?)");
    $order->bind_param("sssiiid", $exportOrderID, $location, $exportedBy, $User_Id, $GroupID, $totalItems, $totalValue);
    $order->execute();

    $addLine  = $conn->prepare("INSERT INTO ExportOrderItems (ExportOrderID, SKU, Category, QuantityExported) VALUES (?, ?, ?, ?)");
    $setStock = $conn->prepare("UPDATE Inventory SET Stock = ? WHERE SKU = ? AND GroupID = ?");
    $addLog   = $conn->prepare("INSERT INTO inventory_log (SKU, ChangeType, OldValue, NewValue, CreatedAt, User_Id) VALUES (?, 'export', ?, ?, NOW(), ?)");

    foreach ($lines as $line) {
        $sku      = $line['sku'];
        $qty      = $line['qty'];
        $category = $line['item']['Category'];
        $oldStock = (int) $line['item']['Stock'];
        $newStock = $oldStock - $qty;

        $addLine->bind_param("sssi", $exportOrderID, $sku, $category, $qty);
        $addLine->execute();

        $setStock->bind_param("isi", $newStock, $sku, $GroupID);
        $setStock->execute();
        trimSpots($conn, $line['item']['InventoryID'], $newStock);

        $oldVal = "Stock: $oldStock";
        $newVal = "Stock: $newStock (exported $qty)";
        $addLog->bind_param("sssi", $sku, $oldVal, $newVal, $User_Id);
        $addLog->execute();
    }

    $conn->commit();
} catch (Throwable $e) {
    $conn->rollback();
    error_log("processExportOrder.php: " . $e->getMessage());
    backToExportForm("Something went wrong saving the export. Nothing was changed.");
}

$conn->close();
header("Location: ../exportWarehouseView.php?message=" . urlencode("Sent to $location. Stock is updated."));
exit();
