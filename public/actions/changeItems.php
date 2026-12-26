<?php
// changeItems.php - changes many items at once: the ticked ones, or all that match the list's filters (all=1).
// Fields left empty stay as they are.
require_once __DIR__ . '/../includes/bootstrap.php';
include '../includes/connection.php';
include '../includes/spots.php';
include '../includes/codes.php';
include '../includes/batches.php';
include '../includes/undo.php';
include '../includes/contacts.php';
include '../includes/inventoryReturn.php';
include '../includes/inventoryFilter.php';

if (!isset($_SESSION["userID"], $_SESSION["GroupID"])) {
    header("Location: ../logIn.php");
    exit();
}
const CHANGE_MOST = 5000;
const UNDO_MOST   = 500;   // more than this is too much to remember
$userID  = (int) $_SESSION["userID"];
$GroupID = (int) $_SESSION["GroupID"];
$text    = fn($key) => is_string($_POST[$key] ?? null) && mb_check_encoding($_POST[$key], 'UTF-8') ? trim($_POST[$key]) : '';
$back    = function ($key, $message, array $extra = []) {
    header("Location: " . inventoryListUrl(is_string($_POST['return'] ?? null) ? $_POST['return'] : '', $key, $message, $extra));
    exit();
};
$money = fn($value) => preg_match('/^\d{1,8}(\.\d{1,2})?$/', $value);

$category = $text('category');
$supplier = contactName($text('supplier'));
$status   = $text('status');
$low      = $text('low');
$price    = $text('price');
$how      = $text('how');   // set, up or down (in percent)
$problem  = match (true) {
    mb_strlen($category) > 100 => 'A category can have up to 100 characters.',
    $supplier === null => "The supplier's name can have up to 190 characters.",
    $status !== '' && !in_array($status, ['In-Stock', 'Ordered', 'Backordered', 'Reserved', 'Dropped'], true) => 'Pick a status from the list.',
    $low !== '' && (!ctype_digit($low) || (int) $low > 1000000) => 'The warning level can be 0 to 1,000,000.',
    $price !== '' && !in_array($how, ['set', 'up', 'down'], true) => 'Choose what to do with the price.',
    $price !== '' && $how === 'set' && !$money($price) => 'Enter a price of 0 or more.',
    $price !== '' && $how !== 'set' && (!preg_match('/^\d{1,3}(\.\d{1,2})?$/', $price) || (float) $price <= 0 || $how === 'down' && (float) $price > 100) => 'Enter a percentage above 0' . ($how === 'down' ? ', up to 100.' : ', below 1,000.'),
    $category . $supplier . $status . $low . $price === '' => 'Fill in what should change.',
    default => null,
};
if ($problem) {
    $back('error', "$problem Nothing was changed.");
}

if ($text('all') === '1') {
    parse_str($text('return'), $query);
    [$where, $types, $values] = inventoryFilter($conn, $GroupID, array_filter($query, 'is_string'));
} else {
    $skus = array_values(array_unique(array_filter((array) ($_POST['selected'] ?? []), 'is_string')));
    if (!$skus) $back('error', 'Tick the items to change first.');
    $where  = 'GroupID = ? AND SKU IN (' . implode(',', array_fill(0, count($skus), '?')) . ')';
    [$types, $values] = ['i' . str_repeat('s', count($skus)), [$GroupID, ...$skus]];
}
$conn->begin_transaction();
try {
    $stmt = $conn->prepare("SELECT InventoryID, SKU, Name, Category, SalesPrice, LowStockWarning, Status, SupplierID FROM Inventory WHERE $where ORDER BY SKU LIMIT " . (CHANGE_MOST + 1) . " FOR UPDATE");
    $stmt->bind_param($types, ...$values);
    $stmt->execute();
    $items = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    if (!$items) {
        $conn->rollback();
        $back('error', 'Those items are no longer in your warehouse.');
    }
    if (count($items) > CHANGE_MOST) {
        $conn->rollback();
        $back('error', 'That is more than ' . number_format(CHANGE_MOST) . ' items. Narrow the list down and change a part at a time.');
    }
    $canUndo    = count($items) <= UNDO_MOST;
    $supplierID = $supplier === '' ? null : contactNamed($conn, $GroupID, 'supplier', $supplier);
    $save = $conn->prepare("UPDATE Inventory SET Category = ?, SalesPrice = ?, LowStockWarning = ?, Status = ?, SupplierID = ? WHERE InventoryID = ?");
    $log  = $conn->prepare("INSERT INTO inventory_log (SKU, ChangeType, OldValue, NewValue, CreatedAt, User_Id) VALUES (?, 'bulk', ?, ?, NOW(), ?)");
    $undo = [];
    $changed = 0;
    foreach ($items as $item) {
        $new = [
            'Category'        => $category !== '' ? $category : $item['Category'],
            'SalesPrice'      => $price === '' ? $item['SalesPrice'] : number_format(match ($how) { 'set' => (float) $price, 'up' => $item['SalesPrice'] * (1 + $price / 100), 'down' => $item['SalesPrice'] * (1 - $price / 100) }, 2, '.', ''),
            'LowStockWarning' => $low !== '' ? (int) $low : (int) $item['LowStockWarning'],
            'Status'          => $status !== '' ? $status : $item['Status'],
            'SupplierID'      => $supplierID ?? $item['SupplierID'],
        ];
        if ((float) $new['SalesPrice'] > 9999999999.99) {
            $conn->rollback();
            $back('error', "The price of {$item['Name']} would be too big. Nothing was changed.");
        }
        $was = $now = [];
        foreach (['Category' => 'Category', 'SalesPrice' => 'Price', 'LowStockWarning' => 'Warns at', 'Status' => 'Status', 'SupplierID' => 'Supplier'] as $column => $label) {
            if ((string) $new[$column] === (string) $item[$column]) continue;
            if ($column !== 'SupplierID') $was[] = "$label: " . ($item[$column] ?? 'none');
            $now[] = "$label: " . ($column === 'SupplierID' ? $supplier : $new[$column]);
        }
        if (!$now) continue;
        $before = $canUndo ? itemState($conn, $item['InventoryID'], $GroupID) : null;
        $save->bind_param("ssisii", $new['Category'], $new['SalesPrice'], $new['LowStockWarning'], $new['Status'], $new['SupplierID'], $item['InventoryID']);
        $save->execute();
        [$was, $now] = [implode('; ', $was), implode('; ', $now)];
        $log->bind_param("sssi", $item['SKU'], $was, $now, $userID);
        $log->execute();
        if ($canUndo) $undo[] = ['before' => $before, 'after' => itemState($conn, $item['InventoryID'], $GroupID)];
        $changed++;
    }
    $conn->commit();
} catch (mysqli_sql_exception $e) {
    $conn->rollback();
    error_log("changeItems.php: " . $e->getMessage());
    $back('error', 'Something went wrong. Nothing was changed.');
}
if (!$changed) {
    $back('message', 'They were like that already.');
}
$back('message', 'Changed ' . number_format($changed) . ($changed === 1 ? ' item.' : ' items.'), $canUndo ? ['undo' => rememberUndo($GroupID, $undo)] : []);
