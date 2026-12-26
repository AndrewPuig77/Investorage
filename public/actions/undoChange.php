<?php
// undoChange.php - the Undo button after an adjustment, edit or removal on the inventory page
require_once __DIR__ . '/../includes/bootstrap.php';
include '../includes/connection.php';
include '../includes/spots.php';
include '../includes/batches.php';
include '../includes/undo.php';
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

$token = is_string($_POST['undo'] ?? null) ? $_POST['undo'] : '';
$undo  = $_SESSION['undo'][$token] ?? null;
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$undo || $undo['group'] !== $GroupID) {
    backToList($returnQuery, 'error', 'There is nothing to undo there any more.');
}

$run = function ($query, array $values) use ($conn) {
    $stmt = $conn->prepare($query);
    $stmt->bind_param(str_repeat('s', count($values)), ...$values);
    $stmt->execute();
    return $stmt;
};
$refuse = function ($text) use ($conn, $token, $returnQuery) {
    $conn->rollback();
    unset($_SESSION['undo'][$token]);
    backToList($returnQuery, 'error', $text);
};

$unplaced = 0;   // units whose spot has gone from the map since
try {
    $conn->begin_transaction();
    foreach ($undo['items'] as ['before' => $before, 'after' => $after]) {
        $row  = $before['row'];
        $name = $row['Name'];

        if ($after === null) {
            $same = $run("SELECT 1 FROM Inventory WHERE SKU = ? AND GroupID = ? FOR UPDATE", [$row['SKU'], $GroupID])->get_result()->num_rows;
            if ($same) {
                $refuse("{$row['SKU']} has been added again since, so nothing was brought back.");
            }
            // The same number as before, so pick lists still know it
            if ($run("SELECT 1 FROM Inventory WHERE InventoryID = ?", [$row['InventoryID']])->get_result()->num_rows) {
                unset($row['InventoryID']);
            }
            $columns = implode(', ', array_keys($row));
            $inventoryID = $run("INSERT INTO Inventory ($columns) VALUES (" . implode(', ', array_fill(0, count($row), '?')) . ")", array_values($row))->insert_id;
            $oldValue = 'Removed';
            $newValue = "Brought back: $name, stock={$row['Stock']}";
        } else {
            $inventoryID = $row['InventoryID'];
            if (itemState($conn, $inventoryID, $GroupID) !== $after) {
                $refuse("$name has changed since then, so that can't be undone.");
            }
            $changed = array_filter($row, fn($value, $column) => $value !== $after['row'][$column], ARRAY_FILTER_USE_BOTH);
            if ($changed) {
                $run("UPDATE Inventory SET " . implode(' = ?, ', array_keys($changed)) . " = ? WHERE InventoryID = ?", [...array_values($changed), $inventoryID]);
            }
            $labels = ['SalesPrice' => 'Price', 'CostPrice' => 'Cost', 'LowStockWarning' => 'LowWarn', 'SupplierID' => 'Supplier number'];
            $describe = fn($from) => implode('; ', array_map(fn($column) => ($labels[$column] ?? $column) . ': ' . ($from[$column] ?? 'none'), array_keys($changed)));
            $oldValue = $describe($after['row']);
            $newValue = $describe($row) . ' (undone)';
        }

        if (($before['batches'] ?? []) !== ($after['batches'] ?? [])) {
            replaceBatches($conn, $GroupID, $inventoryID, $before['batches'] ?? []);
        }

        // Every spot holds what it did before
        foreach ($before['spots'] + array_fill_keys(array_keys($after['spots'] ?? []), 0) as $spotID => $quantity) {
            $change = $quantity - ($after['spots'][$spotID] ?? 0);
            if ($change === 0) {
                continue;
            }
            if (lockSpot($conn, $spotID, $GroupID)) {
                changeSpot($conn, $spotID, $inventoryID, $change);
            } else {
                $unplaced += $change;
            }
        }
        $run("INSERT INTO inventory_log (SKU, ChangeType, OldValue, NewValue, CreatedAt, User_Id) VALUES (?, 'undo', ?, ?, NOW(), ?)", [$row['SKU'], $oldValue, $newValue, $User_Id]);
    }
    $conn->commit();
} catch (mysqli_sql_exception $e) {
    $conn->rollback();
    error_log("undoChange.php: " . $e->getMessage());
    backToList($returnQuery, 'error', 'Something went wrong. Nothing was undone.');
}

unset($_SESSION['undo'][$token]);
$conn->close();

$count = count($undo['items']);
if ($after === null) {
    $text = $count === 1 ? "Brought back $name." : "Brought back $count items.";
} elseif (isset($changed['Stock'])) {
    $text = "Undone. $name is back to {$row['Stock']}.";
} else {
    $text = "Undone. $name is as it was.";
}
backToList($returnQuery, 'message', $text . ($unplaced ? " $unplaced units need a new spot, because theirs is gone from the map." : ''));
