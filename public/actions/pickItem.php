<?php
// pickItem.php - one stop of a pick list: how many were taken there, or put back again.
// Finishing or cancelling the whole list is finishPick.php.
require_once __DIR__ . '/../includes/bootstrap.php';
include '../includes/connection.php';

if (!isset($_SESSION["userID"], $_SESSION["GroupID"])) {
    header("Location: ../logIn.php");
    exit();
}
$GroupID = (int) $_SESSION["GroupID"];
$number  = fn($key) => is_string($_POST[$key] ?? null) && ctype_digit($_POST[$key]) && strlen($_POST[$key]) < 10 ? (int) $_POST[$key] : null;
$pickID  = $number('pick') ?? 0;
$itemID  = $number('item');
$spotID  = $number('spot');
$got     = $number('got');

function backToPick($pickID, $error = '') {
    header("Location: ../pickList.php?" . http_build_query(['id' => $pickID] + array_filter(['error' => $error])));
    exit();
}
if ($itemID === null || $spotID === null) {
    backToPick($pickID, 'That stop is not on the list.');
}

$conn->begin_transaction();
$lock = $conn->prepare("
    SELECT i.Name, i.Quantity, (SELECT COALESCE(SUM(t.Quantity), 0) FROM PickTakes t WHERE t.PickID = i.PickID AND t.InventoryID = i.InventoryID) AS Taken
    FROM PickLists p INNER JOIN PickItems i ON i.PickID = p.PickID WHERE p.PickID = ? AND p.GroupID = ? AND i.InventoryID = ? FOR UPDATE");
$lock->bind_param("iii", $pickID, $GroupID, $itemID);
$lock->execute();
$item = $lock->get_result()->fetch_assoc();
$lock->close();
if (!$item) {
    $conn->rollback();
    backToPick($pickID, 'That item is not on the list.');
}

if (isset($_POST['back'])) {
    $undo = $conn->prepare("DELETE FROM PickTakes WHERE PickID = ? AND InventoryID = ? AND SpotID = ?");
    $undo->bind_param("iii", $pickID, $itemID, $spotID);
    $undo->execute();
    $conn->commit();
    backToPick($pickID);
}

$left = (int) $item['Quantity'] - (int) $item['Taken'];
if ($got === null || $got > $left) {
    $conn->rollback();
    backToPick($pickID, $got === null ? 'Enter how many you took, 0 or more.' : ($left > 0 ? "Take $left of {$item['Name']}, no more." : "{$item['Name']} was already collected."));
}
if ($spotID) {
    $check = $conn->prepare("SELECT 1 FROM Spots WHERE SpotID = ? AND GroupID = ?");
    $check->bind_param("ii", $spotID, $GroupID);
    $check->execute();
    if (!$check->get_result()->num_rows) {
        $conn->rollback();
        backToPick($pickID, 'That spot is no longer on the map.');
    }
    $check->close();
}
// Sent twice, or by two people at once: the first one counts
$take = $conn->prepare("INSERT IGNORE INTO PickTakes (PickID, InventoryID, SpotID, Quantity, TakenAt) VALUES (?, ?, ?, ?, NOW(3))");
$take->bind_param("iiii", $pickID, $itemID, $spotID, $got);
$take->execute();
$conn->commit();
backToPick($pickID);
