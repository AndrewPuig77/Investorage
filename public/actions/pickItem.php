<?php
// pickItem.php - one stop of a pick list: how many were taken there, or put back again.
// Finishing or cancelling the whole list is finishPick.php.
require_once __DIR__ . '/../includes/bootstrap.php';
include '../includes/connection.php';
include '../includes/picking.php';

if (!isset($_SESSION["userID"], $_SESSION["GroupID"])) {
    header("Location: ../logIn.php");
    exit();
}
$GroupID = (int) $_SESSION["GroupID"];
$number  = fn($key) => is_string($_POST[$key] ?? null) && ctype_digit($_POST[$key]) && strlen($_POST[$key]) < 10 ? (int) $_POST[$key] : null;
$pickIDs = pickIDs($_POST['pick'] ?? '');   // more than one when they are collected in one walk
$itemID  = $number('item');
$spotID  = $number('spot');
$got     = $number('got');

function backToPick($pickIDs, $error = '') {
    header("Location: ../pickList.php?" . http_build_query(['id' => implode(',', $pickIDs)] + array_filter(['error' => $error])));
    exit();
}
if (!$pickIDs || $itemID === null || $spotID === null) {
    backToPick($pickIDs, 'That stop is not on the list.');
}

$conn->begin_transaction();
$lock = $conn->prepare("
    SELECT i.PickID, i.Name, i.Quantity, (SELECT COALESCE(SUM(t.Quantity), 0) FROM PickTakes t WHERE t.PickID = i.PickID AND t.InventoryID = i.InventoryID) AS Taken
    FROM PickLists p INNER JOIN PickItems i ON i.PickID = p.PickID WHERE p.PickID IN (" . implode(',', $pickIDs) . ") AND p.GroupID = ? AND i.InventoryID = ? ORDER BY i.PickID FOR UPDATE");
$lock->bind_param("ii", $GroupID, $itemID);
$lock->execute();
$found = array_column($lock->get_result()->fetch_all(MYSQLI_ASSOC), null, 'PickID');
$lock->close();
// In the order of the walk, which is also who gets theirs first when there isn't enough
$lists = array_filter(array_map(fn($id) => $found[$id] ?? null, $pickIDs));
if (!$lists) {
    $conn->rollback();
    backToPick($pickIDs, 'That item is not on the list.');
}

if (isset($_POST['back'])) {
    $undo = $conn->prepare("DELETE FROM PickTakes WHERE PickID IN (" . implode(',', array_keys($found)) . ") AND InventoryID = ? AND SpotID = ?");
    $undo->bind_param("ii", $itemID, $spotID);
    $undo->execute();
    $conn->query("UPDATE PickItems SET Packed = 0 WHERE PickID IN (" . implode(',', array_keys($found)) . ") AND InventoryID = $itemID");
    $conn->commit();
    backToPick($pickIDs);
}

$name = reset($lists)['Name'];
$left = array_sum(array_map(fn($item) => max(0, $item['Quantity'] - $item['Taken']), $lists));
if ($got === null || $got > $left) {
    $conn->rollback();
    backToPick($pickIDs, $got === null ? 'Enter how many you took, 0 or more.' : ($left > 0 ? "Take $left of $name, no more." : "$name was already collected."));
}
if ($spotID) {
    $check = $conn->prepare("SELECT 1 FROM Spots WHERE SpotID = ? AND GroupID = ?");
    $check->bind_param("ii", $spotID, $GroupID);
    $check->execute();
    if (!$check->get_result()->num_rows) {
        $conn->rollback();
        backToPick($pickIDs, 'That spot is no longer on the map.');
    }
    $check->close();
}
// Sent twice, or by two people at once: the first one counts
$take = $conn->prepare("INSERT IGNORE INTO PickTakes (PickID, InventoryID, SpotID, Quantity, TakenAt) VALUES (?, ?, ?, ?, NOW(3))");
// The first list that needs it gets it first. A list that gets none here still notes that this spot was looked at.
foreach ($lists as $item) {
    $needs = max(0, $item['Quantity'] - $item['Taken']);
    if (!$needs) continue;
    $share = min($got, $needs);
    $take->bind_param("iiii", $item['PickID'], $itemID, $spotID, $share);
    $take->execute();
    $got -= $take->affected_rows > 0 ? $share : 0;
}
$conn->commit();
backToPick($pickIDs);
