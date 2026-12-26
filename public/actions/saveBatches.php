<?php
// saveBatches.php - saves the batches of one item from its batches page. The stock itself stays the same.
require_once __DIR__ . '/../includes/bootstrap.php';
include '../includes/connection.php';
include '../includes/batches.php';

if (!isset($_SESSION["userID"], $_SESSION["GroupID"])) {
    header("Location: ../logIn.php");
    exit();
}
$GroupID = (int) $_SESSION["GroupID"];
$itemID  = is_string($_POST['item'] ?? null) ? (int) $_POST['item'] : 0;
function back($itemID, $key, $text) {
    header("Location: ../batches.php?" . http_build_query(($itemID ? ['item' => $itemID] : []) + [$key => $text]));
    exit();
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    back(0, 'error', 'Choose an item first.');
}
try {
    $conn->begin_transaction();
    $stmt = $conn->prepare("SELECT SKU, Name, Stock FROM Inventory WHERE InventoryID = ? AND GroupID = ? FOR UPDATE");
    $stmt->bind_param("ii", $itemID, $GroupID);
    $stmt->execute();
    $item = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$item) {
        $conn->rollback();
        back(0, 'error', 'That item is no longer in your warehouse.');
    }
    $old = itemBatches($conn, $itemID);
    if (($_POST['seen'] ?? '') !== md5(json_encode([$item['Stock'], $old]))) {
        $conn->rollback();
        back($itemID, 'error', "Stock of {$item['Name']} changed after you opened this page, so nothing was saved. Please check it again.");
    }
    $batches = readBatches($_POST['batch'] ?? [], (int) $item['Stock']);
    if (is_string($batches)) {
        $conn->rollback();
        back($itemID, 'error', ucfirst($batches) . '. Nothing was saved.');
    }
    replaceBatches($conn, $GroupID, $itemID, $batches);
    $list = fn($rows) => implode('; ', array_map(fn($b) => "{$b['Quantity']} " . lcfirst(batchName($b)), $rows)) ?: 'No batches';
    $from = $list($old);
    $to   = $list(itemBatches($conn, $itemID));
    if ($from !== $to) {
        $log = $conn->prepare("INSERT INTO inventory_log (SKU, ChangeType, OldValue, NewValue, CreatedAt, User_Id) VALUES (?, 'batch', ?, ?, NOW(), ?)");
        $log->bind_param("sssi", $item['SKU'], $from, $to, $_SESSION["userID"]);
        $log->execute();
    }
    $conn->commit();
} catch (mysqli_sql_exception $e) {
    $conn->rollback();
    error_log("saveBatches.php: " . $e->getMessage());
    back($itemID, 'error', 'Something went wrong. Nothing was saved.');
}
back($itemID, 'message', "Saved the batches of {$item['Name']}.");
