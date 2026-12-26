<?php
// What happened to stock, in plain words

const CHANGE_NAMES = ['add' => 'Added', 'updateInventory' => 'Edited', 'removeAll' => 'Removed', 'removeSelected' => 'Removed', 'import' => 'Received', 'confirmImport' => 'Received', 'export' => 'Sent out', 'move' => 'Moved',
    'adjust' => 'Adjusted', 'stockImport' => 'Imported', 'undo' => 'Undone', 'count' => 'Counted', 'batch' => 'Batches changed', 'restore' => 'Backup put back', 'return' => 'Returned', 'bulk' => 'Edited'];
// The filters on an item's page
const CHANGE_KINDS = [
    'in'    => ['Received', ['import', 'confirmImport', 'return']],
    'out'   => ['Sent out', ['export']],
    'moves' => ['Moved', ['move']],
    'stock' => ['Counted and adjusted', ['adjust', 'count', 'undo']],
    'edits' => ['Edited', ['add', 'updateInventory', 'bulk', 'stockImport', 'batch', 'removeAll', 'removeSelected', 'restore']],
];

// One line of the log without the item's name: "30 Desk Lamp" for a new item, else what is new
function changeText($type, $new) {
    return preg_replace('/^Added item: (.*), stock=(\d+)$/s', '$2 $1', (string) $new);
}

// The history of one item, the newest first, before LogID $before. Reads one more than $most, to tell if there is more.
function itemHistory($conn, $GroupID, $sku, $kind = '', $before = 0, $most = 25) {
    $types = isset(CHANGE_KINDS[$kind]) ? " AND l.ChangeType IN ('" . implode("', '", CHANGE_KINDS[$kind][1]) . "')" : '';
    $stmt  = $conn->prepare("SELECT l.LogID, l.ChangeType, l.OldValue, l.NewValue, l.CreatedAt, r.userName FROM inventory_log l INNER JOIN RoleAccess r ON r.UserID = l.User_Id
        WHERE l.SKU = ? AND r.GroupID = ?$types" . ($before > 0 ? " AND l.LogID < " . (int) $before : '') . " ORDER BY l.LogID DESC LIMIT " . ((int) $most + 1));
    $stmt->bind_param("si", $sku, $GroupID);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $rows;
}
