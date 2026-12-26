<?php
// Taking back a change to inventory. The action notes how each item was before and after;
// undoChange.php puts "before" back, but only if the item is still as "after" left it.
// Needs spots.php and batches.php. Call itemState() inside a transaction.

// An item's row and what is in each of its spots and batches, locked, or null when it isn't there
function itemState($conn, $inventoryID, $GroupID) {
    $stmt = $conn->prepare("SELECT * FROM Inventory WHERE InventoryID = ? AND GroupID = ? FOR UPDATE");
    $stmt->bind_param("ii", $inventoryID, $GroupID);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$row) {
        return null;
    }
    $stmt = $conn->prepare("SELECT SpotID, Quantity FROM SpotStock WHERE InventoryID = ? ORDER BY SpotID FOR UPDATE");
    $stmt->bind_param("i", $inventoryID);
    $stmt->execute();
    $spots = array_column($stmt->get_result()->fetch_all(MYSQLI_ASSOC), 'Quantity', 'SpotID');
    $stmt->close();
    $batches = array_map(fn($b) => [
        'Code' => $b['Code'], 'Expires' => $b['Expires'], 'Quantity' => (int) $b['Quantity']], itemBatches($conn, $inventoryID));
    return ['row' => $row, 'spots' => $spots, 'batches' => $batches];
}

// $items: a list of ['before' => itemState, 'after' => itemState, or null if it was removed].
// Kept in the session, so only the person who made the change can take it back.
function rememberUndo($GroupID, array $items) {
    $token = randomCode();
    $_SESSION['undo'][$token] = ['group' => $GroupID, 'items' => $items];
    $_SESSION['undo'] = array_slice($_SESSION['undo'], -5, null, true);
    return $token;
}
