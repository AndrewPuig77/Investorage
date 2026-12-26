<?php
// finishCount.php - puts what was counted into stock, or cancels the count
require_once __DIR__ . '/../includes/bootstrap.php';
include '../includes/connection.php';
include '../includes/spots.php';
include '../includes/batches.php';
include '../includes/undo.php';

if (!isset($_SESSION["userID"], $_SESSION["GroupID"])) {
    header("Location: ../logIn.php");
    exit();
}
set_time_limit(120);
$User_Id = (int) $_SESSION["userID"];
$GroupID = (int) $_SESSION["GroupID"];
$countID = is_string($_POST['count'] ?? null) ? (int) $_POST['count'] : 0;

function go($page, array $query) {
    header("Location: ../$page?" . http_build_query($query));
    exit();
}
if (!can('approve')) {
    go('stockCount.php', ['id' => $countID, 'error' => 'Only admins and managers can finish or cancel a count.']);
}

$run = function ($sql, $types, ...$values) use ($conn) {
    $stmt = $conn->prepare($sql);
    $stmt->bind_param($types, ...$values);
    $stmt->execute();
    return $stmt;
};
$drop = function () use ($run, $countID) {
    $run("DELETE FROM CountLines WHERE CountID = ?", "i", $countID);
    $run("DELETE FROM StockCounts WHERE CountID = ?", "i", $countID);
};

$conn->begin_transaction();
$count = $run("SELECT Name FROM StockCounts WHERE CountID = ? AND GroupID = ? FOR UPDATE", "ii", $countID, $GroupID)->get_result()->fetch_assoc();
if (!$count) {
    $conn->rollback();
    go('stockCounts.php', ['error' => 'That count was already finished or cancelled.']);
}
if (isset($_POST['cancel'])) {
    $drop();
    $conn->commit();
    go('stockCounts.php', ['message' => "Cancelled the count of {$count['Name']}. Your stock hasn't changed."]);
}

// Every counted line, item by item in the order everyone locks them
$lines = $run("SELECT l.InventoryID, l.SpotID, l.Expected, l.Counted, s.SpotID AS OnMap FROM CountLines l INNER JOIN Inventory i ON i.InventoryID = l.InventoryID LEFT JOIN Spots s ON s.SpotID = l.SpotID
    WHERE l.CountID = ? AND l.Counted IS NOT NULL ORDER BY i.SKU, l.InventoryID, l.SpotID DESC", "i", $countID)->get_result()->fetch_all(MYSQLI_ASSOC);
if (!$lines) {
    $conn->rollback();
    go('stockCount.php', ['id' => $countID, 'error' => 'Nothing has been counted yet.']);
}
$items = [];
foreach ($lines as $line) {
    $difference = (int) $line['Counted'] - (int) $line['Expected'];
    $spotID = $line['OnMap'] === null ? 0 : (int) $line['SpotID'];
    $items[(int) $line['InventoryID']][$spotID] = ($items[(int) $line['InventoryID']][$spotID] ?? 0) + $difference;
}
$undo = [];
$changed = 0;
foreach ($items as $id => $places) {
    if (!array_filter($places)) continue;
    // What moved since the counting stays moved: only the difference is put in
    $item = $run("SELECT SKU, Name, Stock FROM Inventory WHERE InventoryID = ? AND GroupID = ? FOR UPDATE", "ii", $id, $GroupID)->get_result()->fetch_assoc();
    if (!$item) continue;
    if (count($undo) < 100) $before = itemState($conn, $id, $GroupID);
    $old = (int) $item['Stock'];
    $new = $old;
    foreach ($places as $spotID => $difference) {
        $there = $spotID ? spotQuantity($conn, $spotID, $id) : $new - placedQuantity($conn, $id);
        $step  = max(-$there, $difference);
        $step  = min($step, 2147483647 - $new);
        if ($spotID && $step) changeSpot($conn, $spotID, $id, $step);
        $new += $step;
    }
    if ($new === $old && !array_filter($places)) continue;
    $run("UPDATE Inventory SET Stock = ? WHERE InventoryID = ?", "ii", $new, $id);
    trimSpots($conn, $id, $new);
    takeBatches($conn, $id, $old, $new);
    $run("INSERT INTO inventory_log (SKU, ChangeType, OldValue, NewValue, CreatedAt, User_Id) VALUES (?, 'count', ?, ?, NOW(), ?)", "sssi", $item['SKU'], "Stock: $old", "Stock: $new (counted)", $User_Id);
    if (count($undo) < 100) $undo[] = ['before' => $before, 'after' => itemState($conn, $id, $GroupID)];
    $changed++;
}
// Counted in every place it is on this count
$run("UPDATE Inventory i INNER JOIN (SELECT InventoryID FROM CountLines WHERE CountID = ? GROUP BY InventoryID HAVING COUNT(*) = COUNT(Counted)) l ON l.InventoryID = i.InventoryID SET i.CountedAt = NOW()", "i", $countID);
$drop();
$conn->commit();
// CountedAt is part of an item's state, so read it again for Undo
foreach ($undo as $n => $one) $undo[$n]['after'] = itemState($conn, $one['before']['row']['InventoryID'], $GroupID);
$text = 'Counted ' . number_format(count($items)) . (count($items) === 1 ? ' item. ' : ' items. ') . ($changed ? number_format($changed) . ($changed === 1 ? ' was different and is' : ' were different and are') . ' updated.' : 'Everything was right.');
go('stockCounts.php', ['message' => $text] + ($undo && $changed === count($undo) ? ['undo' => rememberUndo($_SESSION["GroupID"], $undo)] : []));
