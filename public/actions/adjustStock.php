<?php
// adjustStock.php - takes units out of an item's stock, or puts some in
require_once __DIR__ . '/../includes/bootstrap.php';
include '../includes/connection.php';
include '../includes/inventoryReturn.php';

if (!isset($_SESSION["userID"]) || !isset($_SESSION["GroupID"])) {
    header("Location: ../logIn.php");
    exit();
}
$User_Id     = $_SESSION["userID"];
$GroupID     = $_SESSION["GroupID"];
$returnQuery = $_POST['return'] ?? '';

function backToList($returnQuery, $key, $text) {
    header("Location: " . inventoryListUrl($returnQuery, $key, $text));
    exit();
}

$sku       = $_POST['sku'] ?? '';
$direction = $_POST['direction'] ?? '';
$amount    = $_POST['amount'] ?? '';
$reason    = $_POST['reason'] ?? '';
$reasons   = ['Used or sold', 'Damaged or lost', 'Returned', 'Count correction'];

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !is_string($sku) || $sku === '') {
    backToList($returnQuery, 'error', 'Choose an item to adjust.');
}
if (!in_array($direction, ['out', 'in'], true)) {
    backToList($returnQuery, 'error', 'Choose whether you took stock out or put it in.');
}
if (!is_string($amount) || !ctype_digit($amount) || (int) $amount < 1 || (int) $amount > 1000000) {
    backToList($returnQuery, 'error', 'Enter how many units, from 1 to 1,000,000.');
}
if (!in_array($reason, $reasons, true)) {
    backToList($returnQuery, 'error', 'Pick a reason from the list.');
}
$amount = (int) $amount;

try {
    // Lock the row, so two people adjusting the same item both count
    $conn->begin_transaction();
    $find = $conn->prepare("SELECT Name, Stock FROM Inventory WHERE SKU = ? AND GroupID = ? FOR UPDATE");
    $find->bind_param("si", $sku, $GroupID);
    $find->execute();
    $item = $find->get_result()->fetch_assoc();
    $find->close();

    if (!$item) {
        $conn->rollback();
        backToList($returnQuery, 'error', 'That item is no longer in your warehouse.');
    }
    $oldStock = (int) $item['Stock'];
    $newStock = $direction === 'out' ? $oldStock - $amount : $oldStock + $amount;
    if ($newStock < 0) {
        $conn->rollback();
        backToList($returnQuery, 'error', "Only $oldStock of {$item['Name']} in stock, so $amount can't be taken out.");
    }

    $update = $conn->prepare("UPDATE Inventory SET Stock = ? WHERE SKU = ? AND GroupID = ?");
    $update->bind_param("isi", $newStock, $sku, $GroupID);
    $update->execute();
    $update->close();

    $oldValue = "Stock: $oldStock";
    $newValue = "Stock: $newStock (" . ($direction === 'out' ? 'took out' : 'put in') . " $amount, " . strtolower($reason) . ")";
    $log = $conn->prepare("INSERT INTO inventory_log (SKU, ChangeType, OldValue, NewValue, CreatedAt, User_Id) VALUES (?, 'adjust', ?, ?, NOW(), ?)");
    $log->bind_param("sssi", $sku, $oldValue, $newValue, $User_Id);
    $log->execute();
    $log->close();
    $conn->commit();
} catch (mysqli_sql_exception $e) {
    $conn->rollback();
    error_log("adjustStock.php: " . $e->getMessage());
    backToList($returnQuery, 'error', 'Something went wrong saving that. Stock was not changed.');
}

$conn->close();
backToList($returnQuery, 'message', "{$item['Name']}: $oldStock → $newStock.");
