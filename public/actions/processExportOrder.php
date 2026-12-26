<?php
// processExportOrder.php - what was chosen on Send stock: out of stock now, or first on a pick list (how=pick)
require_once __DIR__ . '/../includes/bootstrap.php';
include '../includes/connection.php';
include '../includes/spots.php';
include '../includes/batches.php';
include '../includes/sending.php';
include '../includes/contacts.php';
include '../includes/picking.php';
include '../includes/repeat.php';

if (!isset($_SESSION["userID"], $_SESSION["GroupID"], $_POST["selectedItems"], $_POST["location"])) {
    header("Location: ../warehouseExport.php?error=" . urlencode("Invalid request or session."));
    exit();
}
$User_Id = $_SESSION["userID"];
$GroupID = $_SESSION["GroupID"];
$selectedItems = $_POST["selectedItems"];
$location      = contactName($_POST["location"]);
$quantities    = $_POST["quantity"] ?? [];

function backToExportForm($text) {
    header("Location: ../warehouseExport.php?error=" . urlencode($text));
    exit();
}

// Reject bad input before touching the database
if ($location === '') {
    backToExportForm("Enter where the export is going.");
}
if ($location === null) {
    backToExportForm("Where it's going can have up to 190 characters.");
}
if (!is_array($selectedItems) || empty($selectedItems)
    || count(array_filter($selectedItems, 'is_string')) !== count($selectedItems)) {
    backToExportForm("Enter a quantity for at least one item.");
}
if (count($selectedItems) !== count(array_unique($selectedItems))) {
    backToExportForm("An item was listed more than once.");
}
// The page numbers its rows, so any SKU works: selectedItems[7] goes with quantity[7]
$wanted = [];
foreach ($selectedItems as $row => $sku) {
    $qty = is_array($quantities) ? $quantities[$row] ?? '' : '';
    if (!is_string($qty) || !ctype_digit($qty) || (int) $qty < 1) {
        backToExportForm("Enter a quantity of 1 or more for $sku.");
    }
    $wanted[$sku] = (int) $qty;
}

try {
    $conn->begin_transaction();
    $items = lockToSend($conn, $GroupID, $wanted);
    $contactID = contactNamed($conn, $GroupID, 'customer', $location);
    if (($_POST['how'] ?? '') === 'pick') {
        $add = $conn->prepare("INSERT INTO PickLists (GroupID, Destination, UserID, ContactID) VALUES (?, ?, ?, ?)");
        $add->bind_param("isii", $GroupID, $location, $User_Id, $contactID);
        $add->execute();
        $pickID = $add->insert_id;
        $line = $conn->prepare("INSERT INTO PickItems (PickID, InventoryID, SKU, Name, Quantity) VALUES (?, ?, ?, ?, ?)");
        foreach ($items as $item) {
            $line->bind_param("iissi", $pickID, $item['InventoryID'], $item['SKU'], $item['Name'], $item['qty']);
            $line->execute();
        }
        if (is_string($_POST['regular'] ?? null)) regularDone($conn, (int) $GroupID, $_POST['regular']);
        $conn->commit();
        header("Location: ../pickList.php?id=$pickID");
        exit();
    }
    sendStock($conn, $GroupID, $User_Id, $_SESSION["userName"] ?? "Unknown", $location, $items, [], $contactID);
    if (is_string($_POST['regular'] ?? null)) regularDone($conn, (int) $GroupID, $_POST['regular']);
    $conn->commit();
} catch (SendProblem $e) {
    $conn->rollback();
    backToExportForm($e->getMessage());
} catch (Throwable $e) {
    $conn->rollback();
    error_log("processExportOrder.php: " . $e->getMessage());
    backToExportForm("Something went wrong saving the export. Nothing was changed.");
}

$conn->close();
header("Location: ../exportWarehouseView.php?message=" . urlencode("Sent to $location. Stock is updated."));
exit();
