<?php
// saveReturn.php - writes down what came back. What is as good as new goes into stock, not on a shelf yet.
require_once __DIR__ . '/../includes/bootstrap.php';
include '../includes/connection.php';
include '../includes/picking.php';
include '../includes/returns.php';
include '../includes/contacts.php';
include '../includes/photos.php';

if (!isset($_SESSION["userID"], $_SESSION["GroupID"])) {
    header("Location: ../logIn.php");
    exit();
}
$GroupID = (int) $_SESSION["GroupID"];
$userID  = (int) $_SESSION["userID"];
$text    = fn($key) => is_string($_POST[$key] ?? null) && mb_check_encoding($_POST[$key], 'UTF-8') ? trim($_POST[$key]) : '';
$orderID = $text('order');
$list    = fn($key) => is_array($_POST[$key] ?? null) ? $_POST[$key] : [];
$skus    = array_filter($list('sku'), 'is_string');
$back    = $orderID !== '' ? 'takeBack.php?' . http_build_query(['order' => $orderID]) : 'takeBack.php?' . http_build_query(['sku' => (string) reset($skus)]);
function backTo($page, $key, $message) {
    header("Location: ../$page" . (str_contains($page, '?') ? '&' : '?') . http_build_query([$key => $message]));
    exit();
}
$reason = $text('reason');
$note   = str_replace("\r\n", "\n", $text('note'));
$from   = contactName($text('from'));
$photos = $text('photos');
if (!$skus) backTo('returns.php', 'error', 'Choose what came back first.');
if (!in_array($reason, RETURN_REASONS, true)) backTo($back, 'error', 'Pick a reason from the list.');
if (mb_strlen($note) > 500) backTo($back, 'error', 'The note can have up to 500 characters.');
if ($from === null) backTo($back, 'error', 'A name can have up to 190 characters.');

$lines = [];
foreach ($skus as $n => $sku) {
    foreach (['good', 'damaged'] as $state) {
        $qty = $list($state)[$n] ?? '0';
        if (!is_string($qty) || !preg_match('/^\d{0,7}$/', trim($qty)) || (int) $qty > 1000000) backTo($back, 'error', 'Enter whole numbers of 0 or more.');
        if ((int) $qty) $lines[$sku][$state] = ($lines[$sku][$state] ?? 0) + (int) $qty;
    }
}
if (!$lines) backTo($back, 'error', 'Say how many came back.');
uksort($lines, fn($a, $b) => strcmp((string) $a, (string) $b));   // everyone locks items in the same order

$conn->begin_transaction();
try {
    $contactID = null;
    $limits = [];
    if ($orderID !== '') {
        $order = pickRows($conn, "SELECT Destination, ContactID FROM ExportOrders WHERE ExportOrderID = ? AND GroupID = ? FOR UPDATE", "si", $orderID, $GroupID)[0] ?? null;
        if (!$order) backTo('returns.php', 'error', 'That order is no longer in your list.');
        [$from, $contactID] = [$order['Destination'], $order['ContactID']];
        foreach (returnable($conn, $GroupID, $orderID) as $line) $limits[mb_strtolower($line['SKU'])] = $line['Sent'] - $line['Back'];
    } else {
        $contactID = contactNamed($conn, $GroupID, 'customer', $from);
    }
    $photoKey = photoBelongs($conn, $GroupID, 'return', $photos) && photosOf($conn, $GroupID, 'return', [$photos]) ? $photos : null;
    $totals = ['good' => 0, 'damaged' => 0];
    foreach ($lines as $sku => $states) {
        $sku  = (string) $sku;
        $item = pickRows($conn, "SELECT InventoryID, SKU, Name, Stock FROM Inventory WHERE SKU = ? AND GroupID = ? FOR UPDATE", "si", $sku, $GroupID)[0] ?? null;
        $name = $item['Name'] ?? $sku;
        if ($orderID !== '' && array_sum($states) > ($limits[mb_strtolower($sku)] ?? 0)) {
            $conn->rollback();
            $most = max(0, $limits[mb_strtolower($sku)] ?? 0);
            backTo($back, 'error', $most ? "Only $most more of $name can come back from this order." : "$name wasn't on this order, or all of it is back already.");
        }
        if (!$item && ($orderID === '' || isset($states['good']))) {
            $conn->rollback();
            backTo($back, 'error', "$name is no longer in your inventory. Add it first to put it back into stock.");
        }
        foreach ($states as $state => $qty) {
            $add = $conn->prepare("INSERT INTO Returns (GroupID, ExportOrderID, ContactID, SKU, Name, Quantity, State, Reason, Note, PhotoKey, UserID, CreatedAt) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())");
            $order_ = $orderID === '' ? null : $orderID;
            $add->bind_param("isississssi", $GroupID, $order_, $contactID, $sku, $name, $qty, $state, $reason, $note, $photoKey, $userID);
            $add->execute();
            $totals[$state] += $qty;
            if (!$item) continue;
            $old = (int) $item['Stock'];
            $new = $state === 'good' ? $old + $qty : $old;
            if ($new > 2147483647) throw new OverflowException();
            if ($new !== $old) {
                $conn->query("UPDATE Inventory SET Stock = $new WHERE InventoryID = " . (int) $item['InventoryID']);
                $item['Stock'] = $new;
            }
            $was = "Stock: $old";
            $now = "Stock: $new ($qty came back" . ($from !== '' ? " from $from" : '') . ($state === 'good' ? '' : ' damaged, not put into stock') . ', ' . lcfirst($reason) . ')';
            $log = $conn->prepare("INSERT INTO inventory_log (SKU, ChangeType, OldValue, NewValue, CreatedAt, User_Id) VALUES (?, 'return', ?, ?, NOW(), ?)");
            $log->bind_param("sssi", $item['SKU'], $was, $now, $userID);
            $log->execute();
        }
    }
    $all = array_sum($totals);
    note($conn, 'orders', number_format($all) . ($all === 1 ? ' unit' : ' units') . ' came back' . ($from !== '' ? " from $from" : '') . ($orderID !== '' ? " ($orderID)" : ''));
    $conn->commit();
} catch (OverflowException $e) {
    $conn->rollback();
    backTo($back, 'error', 'That is more stock than can be saved.');
} catch (mysqli_sql_exception $e) {
    $conn->rollback();
    error_log("saveReturn.php: " . $e->getMessage());
    backTo($back, 'error', 'Something went wrong. Nothing was saved.');
}
$hasMap = (bool) pickRows($conn, "SELECT 1 FROM Spots WHERE GroupID = ? LIMIT 1", "i", $GroupID);
backTo('returns.php', 'message', 'Saved. ' . ($totals['good'] ? number_format($totals['good']) . ' back in stock' . ($hasMap ? ', to put away' : '') : 'Nothing went into stock') . ($totals['damaged'] ? ', ' . number_format($totals['damaged']) . ' damaged.' : '.'));
