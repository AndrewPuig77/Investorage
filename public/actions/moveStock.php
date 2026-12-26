<?php
// moveStock.php - puts stock in a spot, or moves it between spots. The total never changes.
require_once __DIR__ . '/../includes/bootstrap.php';
include '../includes/connection.php';
include '../includes/spots.php';

if (!isset($_SESSION["userID"]) || !isset($_SESSION["GroupID"])) {
    header("Location: ../logIn.php");
    exit();
}
$User_Id = $_SESSION["userID"];
$GroupID = $_SESSION["GroupID"];
$sku     = is_string($_POST['sku'] ?? null) ? trim($_POST['sku']) : '';
$from    = $_POST['from'] ?? '';  // a SpotID, or empty for "not placed"
$to      = $_POST['to'] ?? '';    // the same
$toName  = is_string($_POST['toName'] ?? null) ? trim($_POST['toName']) : '';  // or the spot's name, typed or scanned
$amount  = $_POST['amount'] ?? '';

function backToMap($key, $text, $sku = '') {
    if (($_POST['back'] ?? '') === 'away') {
        header("Location: ../putAway.php?" . http_build_query([$key => $text]));
        exit();
    }
    if (($_POST['back'] ?? '') === 'item' && $sku !== '') {
        header("Location: ../item.php?" . http_build_query(['sku' => $sku, $key => $text] + ($key === 'error' ? ['do' => 'move'] : [])));
        exit();
    }
    header("Location: ../warehouseMap.php?" . http_build_query(array_filter(['item' => $sku]) + [$key => $text]));
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || $sku === '') {
    backToMap('error', 'Choose an item to move.');
}
if (isset($_POST['toName']) && !isset($_POST['off'])) {
    if ($toName === '') {
        backToMap('error', 'Type or scan the spot it goes to.', $sku);
    }
    $named = findSpots($conn, $GroupID, $toName);
    if (!$named) {
        backToMap('error', "There is no spot called $toName.", $sku);
    }
    if (count($named) > 1) {
        $prefix = buildingPrefixes($conn, $GroupID)[$named[0]['BuildingID']];
        backToMap('error', "More than one building has a $toName. Add the building in front, like $prefix{$named[0]['Code']}.", $sku);
    }
    $to = (string) $named[0]['SpotID'];
}
foreach ([$from, $to] as $spotID) {
    if (!is_string($spotID) || ($spotID !== '' && !ctype_digit($spotID))) {
        backToMap('error', 'Pick a spot from the list.', $sku);
    }
}
if ($from === $to) {
    backToMap('error', 'Pick a different spot to move it to.', $sku);
}
if (!is_string($amount) || !ctype_digit($amount) || (int) $amount < 1) {
    backToMap('error', 'Enter how many units, 1 or more.', $sku);
}
$amount = (int) $amount;

try {
    $conn->begin_transaction();
    $find = $conn->prepare("SELECT InventoryID, SKU, Name, Stock FROM Inventory WHERE SKU = ? AND GroupID = ? FOR UPDATE");
    $find->bind_param("si", $sku, $GroupID);
    $find->execute();
    $item = $find->get_result()->fetch_assoc();
    $find->close();
    if (!$item) {
        $conn->rollback();
        backToMap('error', "No item in your warehouse has the SKU $sku.");
    }

    // Lock the lower spot first, so two moves in opposite directions can't block each other
    $spots = [];
    $wanted = array_filter([$from, $to], 'strlen');
    sort($wanted, SORT_NUMERIC);
    foreach ($wanted as $spotID) {
        $spots[$spotID] = lockSpot($conn, (int) $spotID, $GroupID);
        if (!$spots[$spotID]) {
            $conn->rollback();
            backToMap('error', 'That spot is no longer on the map.', $sku);
        }
    }

    $fromName  = $from === '' ? 'not placed' : $spots[$from]['Code'];
    $toName    = $to === '' ? 'not placed' : $spots[$to]['Code'];
    $available = $from === ''
        ? (int) $item['Stock'] - placedQuantity($conn, $item['InventoryID'])
        : spotQuantity($conn, (int) $from, $item['InventoryID']);
    if ($amount > $available) {
        $conn->rollback();
        backToMap('error', $from === ''
            ? "Only $available of {$item['Name']} " . ($available === 1 ? 'is' : 'are') . ' waiting to be put away.'
            : "Only $available of {$item['Name']} in $fromName.", $sku);
    }

    if ($from !== '') changeSpot($conn, (int) $from, $item['InventoryID'], -$amount);
    if ($to !== '')   changeSpot($conn, (int) $to, $item['InventoryID'], $amount);

    $oldValue = ucfirst($fromName);
    $newValue = ucfirst($toName) . " ($amount moved)";
    $log = $conn->prepare("INSERT INTO inventory_log (SKU, ChangeType, OldValue, NewValue, CreatedAt, User_Id) VALUES (?, 'move', ?, ?, NOW(), ?)");
    $log->bind_param("sssi", $item['SKU'], $oldValue, $newValue, $User_Id);
    $log->execute();
    $log->close();
    $conn->commit();
} catch (mysqli_sql_exception $e) {
    $conn->rollback();
    error_log("moveStock.php: " . $e->getMessage());
    backToMap('error', 'Something went wrong. Nothing was moved.', $sku);
}
$conn->close();
backToMap('message', "Moved $amount of {$item['Name']} " . ($to === '' ? "out of $fromName." : "to $toName."), $item['SKU']);
