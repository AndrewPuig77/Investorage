<?php
// adjustStock.php - takes units out of an item's stock, or puts some in
require_once __DIR__ . '/../includes/bootstrap.php';
include '../includes/connection.php';
include '../includes/spots.php';
include '../includes/batches.php';
include '../includes/undo.php';
include '../includes/counting.php';
include '../includes/inventoryReturn.php';

if (!isset($_SESSION["userID"]) || !isset($_SESSION["GroupID"])) {
    header("Location: ../logIn.php");
    exit();
}
$User_Id     = $_SESSION["userID"];
$GroupID     = $_SESSION["GroupID"];
$returnQuery = $_POST['return'] ?? '';

function backToList($returnQuery, $key, $text, array $extra = []) {
    header("Location: " . inventoryListUrl($returnQuery, $key, $text, $extra));
    exit();
}

$sku       = $_POST['sku'] ?? '';
$direction = $_POST['direction'] ?? '';
$amount    = $_POST['amount'] ?? '';
$reason    = $_POST['reason'] ?? '';
$spotID    = $_POST['spot'] ?? '';  // empty: not from a particular spot
$batchID   = $_POST['batch'] ?? ''; // empty: whichever should be used first
$reasons   = ['Used or sold', 'Damaged or lost', 'Expired', 'Returned', 'Count correction'];

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !is_string($sku) || $sku === '') {
    backToList($returnQuery, 'error', 'Choose an item to adjust.');
}
// "set" says how many are there now; the difference is worked out below
$counted = $direction === 'set';
if (!in_array($direction, ['out', 'in', 'set'], true)) {
    backToList($returnQuery, 'error', 'Choose whether you took stock out or put it in.');
}
if (!is_string($amount) || !ctype_digit($amount) || (int) $amount < ($counted ? 0 : 1) || (int) $amount > 1000000) {
    backToList($returnQuery, 'error', 'Enter how many units, from ' . ($counted ? 0 : 1) . ' to 1,000,000.');
}
if (!in_array($reason, $reasons, true)) {
    backToList($returnQuery, 'error', 'Pick a reason from the list.');
}
if (!is_string($spotID) || ($spotID !== '' && !ctype_digit($spotID))) {
    backToList($returnQuery, 'error', 'Pick a spot from the list.');
}
if (!is_string($batchID) || ($batchID !== '' && !ctype_digit($batchID))) {
    backToList($returnQuery, 'error', 'Pick a batch from the list.');
}
$amount = (int) $amount;

try {
    // Lock the row, so two people adjusting the same item both count
    $conn->begin_transaction();
    $find = $conn->prepare("SELECT InventoryID, Name, Stock FROM Inventory WHERE SKU = ? AND GroupID = ? FOR UPDATE");
    $find->bind_param("si", $sku, $GroupID);
    $find->execute();
    $item = $find->get_result()->fetch_assoc();
    $find->close();

    if (!$item) {
        $conn->rollback();
        backToList($returnQuery, 'error', 'That item is no longer in your warehouse.');
    }
    $before = itemState($conn, $item['InventoryID'], $GroupID);
    $oldStock = (int) $item['Stock'];
    if ($counted) {
        $there     = expectedThere($conn, $item['InventoryID'], (int) $spotID);
        $change    = $amount - $there;
        $direction = $change < 0 ? 'out' : 'in';
        $amount    = abs($change);
        // Counted all of it when it is all in one place
        $onePlace  = $conn->query("SELECT COUNT(*) FROM SpotStock WHERE InventoryID = " . (int) $item['InventoryID'])->fetch_row()[0] + ($oldStock > placedQuantity($conn, $item['InventoryID']) ? 1 : 0) <= 1;
        if ($onePlace) {
            $conn->query("UPDATE Inventory SET CountedAt = NOW() WHERE InventoryID = " . (int) $item['InventoryID']);
        }
        if (!$change) {
            $conn->commit();
            backToList($returnQuery, 'message', "{$item['Name']}: $there, just as it should be.");
        }
    }
    $newStock = $direction === 'out' ? $oldStock - $amount : $oldStock + $amount;
    if ($newStock < 0) {
        $conn->rollback();
        backToList($returnQuery, 'error', "Only $oldStock of {$item['Name']} in stock, so $amount can't be taken out.");
    }

    if ($newStock > 2147483647) {
        $conn->rollback();
        backToList($returnQuery, 'error', 'That is more stock than can be saved.');
    }

    // The chosen spot changes by the same amount
    $spotNote = '';
    if ($spotID !== '') {
        $spot = lockSpot($conn, (int) $spotID, $GroupID);
        if (!$spot) {
            $conn->rollback();
            backToList($returnQuery, 'error', 'That spot is no longer on the map.');
        }
        $inSpot = spotQuantity($conn, $spot['SpotID'], $item['InventoryID']);
        if ($direction === 'out' && $amount > $inSpot) {
            $conn->rollback();
            backToList($returnQuery, 'error', "Only $inSpot of {$item['Name']} in {$spot['Code']}, so $amount can't be taken out.");
        }
        changeSpot($conn, $spot['SpotID'], $item['InventoryID'], $direction === 'out' ? -$amount : $amount);
        $spotNote = ", {$spot['Code']}";
    }

    if ($batchID !== '') {
        $batch = array_column(itemBatches($conn, $item['InventoryID']), null, 'BatchID')[(int) $batchID] ?? null;
        if (!$batch || ($direction === 'out' && $amount > (int) $batch['Quantity'])) {
            $conn->rollback();
            backToList($returnQuery, 'error', $batch ? "Only {$batch['Quantity']} of {$item['Name']} in " . lcfirst(batchName($batch)) . ", so $amount can't be taken out." : 'That batch is no longer there. Please try again.');
        }
        setBatch($conn, $batch['BatchID'], $batch['Quantity'] + ($direction === 'out' ? -$amount : $amount));
        $spotNote .= ', ' . lcfirst(batchName($batch));
    } else {
        takeBatches($conn, $item['InventoryID'], $oldStock, $newStock, $reason === 'Expired');
    }

    $update = $conn->prepare("UPDATE Inventory SET Stock = ? WHERE SKU = ? AND GroupID = ?");
    $update->bind_param("isi", $newStock, $sku, $GroupID);
    $update->execute();
    $update->close();
    trimSpots($conn, $item['InventoryID'], $newStock);

    $oldValue = "Stock: $oldStock";
    $newValue = "Stock: $newStock (" . ($direction === 'out' ? 'took out' : 'put in') . " $amount, " . strtolower($reason) . "$spotNote)";
    $log = $conn->prepare("INSERT INTO inventory_log (SKU, ChangeType, OldValue, NewValue, CreatedAt, User_Id) VALUES (?, 'adjust', ?, ?, NOW(), ?)");
    $log->bind_param("sssi", $sku, $oldValue, $newValue, $User_Id);
    $log->execute();
    $log->close();
    $after = itemState($conn, $item['InventoryID'], $GroupID);
    $conn->commit();
} catch (mysqli_sql_exception $e) {
    $conn->rollback();
    error_log("adjustStock.php: " . $e->getMessage());
    backToList($returnQuery, 'error', 'Something went wrong saving that. Stock was not changed.');
}

$conn->close();
backToList($returnQuery, 'message', "{$item['Name']}: $oldStock → $newStock.", ['undo' => rememberUndo($GroupID, [compact('before', 'after')])]);
