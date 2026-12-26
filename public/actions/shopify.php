<?php
// shopify.php - turns Shopify's orders file into pick lists, or fills our stock into its inventory file
require_once __DIR__ . '/../includes/bootstrap.php';
include '../includes/connection.php';
include '../includes/spots.php';
include '../includes/batches.php';
include '../includes/sending.php';
include '../includes/csv.php';

if (!isset($_SESSION["userID"], $_SESSION["GroupID"])) {
    header("Location: ../logIn.php");
    exit();
}
$GroupID = (int) $_SESSION["GroupID"];
$userID  = (int) $_SESSION["userID"];
function back($text = null) {
    header("Location: ../connections.php" . ($text === null ? '' : '?' . http_build_query(['error' => $text])));
    exit();
}
$do   = $_SERVER['REQUEST_METHOD'] === 'POST' ? $_POST['do'] ?? '' : '';
$path = uploadedFile('file');
if ($do !== 'orders' && $do !== 'stock') {
    back('Choose what to do.');
}
if (!$path) {
    back('Choose the CSV file you got from Shopify.');
}
@set_time_limit(300);
$rows    = csvRows($path);
$heading = $rows->valid() ? $rows->current() : [];
$columns = csvColumns($heading);
if (!mb_check_encoding(implode('', $heading), 'UTF-8')) {
    back('That is not a CSV file from Shopify.');
}

if ($do === 'stock') {
    $target = isset($columns['on hand (new)']) ? 'on hand (new)' : 'available';
    if (!isset($columns['sku'], $columns['location'], $columns[$target])) {
        back('That is not the inventory file. In Shopify, open Inventory and choose Export.');
    }
    $location = is_string($_POST['location'] ?? null) ? trim($_POST['location']) : '';
    $all = $skus = $places = [];
    for ($rows->next(); $rows->valid(); $rows->next()) {
        $all[] = $row = $rows->current();
        if (($place = $row[$columns['location']] ?? '') !== '') $places[mb_strtolower($place)] = $place;
        if (($sku = $row[$columns['sku']] ?? '') !== '') $skus[mb_strtolower($sku)] = $sku;
    }
    if ($location === '' && count($places) > 1) {
        back('That file has more than one location: ' . mb_strimwidth(implode(', ', $places), 0, 200, '…') . '. Enter which one this warehouse is.');
    }
    if ($location !== '' && !isset($places[mb_strtolower($location)])) {
        back("There is no location called $location in that file.");
    }
    // Available is what can still be sold; on hand is everything on the shelves
    $stock = [];
    $today = localToday();
    foreach (array_chunk(array_map('strval', array_values($skus)), 500) as $some) {
        $find = $conn->prepare("SELECT i.SKU, i.Stock" . ($target === 'available' ? " - (SELECT COALESCE(SUM(p.Quantity), 0) FROM PickItems p WHERE p.InventoryID = i.InventoryID)
            - (SELECT COALESCE(SUM(b.Quantity), 0) FROM Batches b WHERE b.InventoryID = i.InventoryID AND b.Expires < '$today')" : '') . " AS n
            FROM Inventory i WHERE i.GroupID = ? AND i.SKU IN (" . implode(',', array_fill(0, count($some), '?')) . ")");
        $find->bind_param('i' . str_repeat('s', count($some)), $GroupID, ...$some);
        $find->execute();
        foreach ($find->get_result()->fetch_all(MYSQLI_ASSOC) as $row) {
            $stock[mb_strtolower($row['SKU'])] = max(0, (int) $row['n']);
        }
        $find->close();
    }
    if (!$stock) {
        back('None of the SKUs in that file are in your inventory. The SKUs have to be the same in both.');
    }
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="shopify-stock-' . $today . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, $heading);
    foreach ($all as $row) {
        $n = $stock[mb_strtolower($row[$columns['sku']] ?? '')] ?? null;
        // Shopify writes "not stocked" where an item isn't kept at a location
        if ($n !== null && strtolower($row[$columns[$target]] ?? '') !== 'not stocked' && ($location === '' || mb_strtolower($row[$columns['location']] ?? '') === mb_strtolower($location))) {
            $row = array_pad($row, count($heading), '');
            $row[$columns[$target]] = $n;
        }
        fputcsv($out, $row);
    }
    exit();
}

if (!isset($columns['name'], $columns['lineitem sku'], $columns['lineitem quantity'])) {
    back('That is not the orders file. In Shopify, open Orders and choose Export.');
}
// An order is a row for each thing in it; what is about the whole order is only on its first row
$orders = [];
for ($rows->next(); $rows->valid(); $rows->next()) {
    $row  = $rows->current();
    $cell = fn($name) => isset($columns[$name]) ? mb_scrub($row[$columns[$name]] ?? '', 'UTF-8') : '';
    if (($name = $cell('name')) === '') {
        continue;
    }
    if (!isset($orders[$name]) && count($orders) >= 1000) {
        back('That file has more than 1,000 orders. Export only the ones that still have to go out.');
    }
    $orders[$name] ??= ['who' => '', 'paid' => '', 'sent' => '', 'cancelled' => '', 'lines' => []];
    foreach (['who' => 'shipping name', 'paid' => 'financial status', 'sent' => 'fulfillment status', 'cancelled' => 'cancelled at'] as $key => $column) {
        if ($orders[$name][$key] === '') $orders[$name][$key] = $cell($column);
    }
    if ($orders[$name]['who'] === '') $orders[$name]['who'] = $cell('billing name');
    if ($cell('lineitem quantity') !== '') {
        $orders[$name]['lines'][] = ['sku' => $cell('lineitem sku'), 'what' => $cell('lineitem name'), 'qty' => $cell('lineitem quantity'), 'ship' => strtolower($cell('lineitem requires shipping')), 'sent' => strtolower($cell('lineitem fulfillment status'))];
    }
}
if (!$orders) {
    back('There are no orders in that file.');
}

$result = ['made' => 0, 'known' => 0, 'done' => 0, 'left' => [], 'leftCount' => 0];
$leave  = function ($name, $why) use (&$result) {
    $result['leftCount']++;
    if (count($result['left']) < 25) $result['left'][] = mb_strimwidth("$name: $why", 0, 300, '…');
};
$group = $conn->prepare("SELECT 1 FROM WarehouseGroups WHERE GroupID = ? FOR UPDATE");
$known = $conn->prepare("SELECT 1 FROM PickLists WHERE GroupID = ? AND Reference = ? UNION SELECT 1 FROM ExportOrders WHERE GroupID = ? AND Reference = ?");
$add   = $conn->prepare("INSERT INTO PickLists (GroupID, Destination, UserID, Reference) VALUES (?, ?, ?, ?)");
$line  = $conn->prepare("INSERT INTO PickItems (PickID, InventoryID, SKU, Name, Quantity) VALUES (?, ?, ?, ?, ?)");
foreach (array_reverse($orders, true) as $name => $order) {   // Shopify puts the newest first
    $name = (string) $name;
    if ($order['cancelled'] !== '' || strtolower($order['sent']) === 'fulfilled' || in_array(strtolower($order['paid']), ['refunded', 'voided', 'expired'], true)) {
        $result['done']++;
        continue;
    }
    if (mb_strlen($name) > 60) {
        $leave(mb_strimwidth($name, 0, 60, '…'), 'the order number is too long.');
        continue;
    }
    $wanted  = [];
    $problem = '';
    foreach ($order['lines'] as $item) {
        if ($item['ship'] === 'false' || $item['sent'] === 'fulfilled') {
            continue;
        }
        if ($item['sent'] === 'partial') {
            $problem = "part of {$item['what']} was already sent. Send the rest by hand.";
        } elseif ($item['sku'] === '') {
            $problem = "{$item['what']} has no SKU in Shopify.";
        } elseif (!ctype_digit($item['qty']) || (int) $item['qty'] < 1 || (int) $item['qty'] > 1000000) {
            $problem = "it doesn't say how many of {$item['sku']}.";
        } else {
            $key = mb_strtolower($item['sku']);
            $wanted[$key] = [$item['sku'], ($wanted[$key][1] ?? 0) + (int) $item['qty']];
            continue;
        }
        break;
    }
    if (!$wanted && $problem === '') {
        $result['done']++;
        continue;
    }
    if ($problem === '' && empty($_POST['unpaid']) && in_array(strtolower($order['paid']), ['pending', 'partially_paid', 'unpaid'], true)) {
        $problem = 'not paid yet.';
    }
    try {
        $conn->begin_transaction();
        $group->bind_param("i", $GroupID);   // the same file twice at once makes each list once
        $group->execute();
        $group->get_result()->free();
        $known->bind_param("isis", $GroupID, $name, $GroupID, $name);
        $known->execute();
        if ($known->get_result()->num_rows) {
            $conn->rollback();
            $result['known']++;
            continue;
        }
        if ($problem !== '') {
            throw new SendProblem($problem);
        }
        $find = $conn->prepare("SELECT 1 FROM Inventory WHERE GroupID = ? AND SKU = ?");
        foreach ($wanted as [$sku]) {
            $find->bind_param("is", $GroupID, $sku);
            $find->execute();
            if (!$find->get_result()->num_rows) {
                throw new SendProblem("$sku is not in your inventory.");
            }
        }
        $items = lockToSend($conn, $GroupID, array_column(array_values($wanted), 1, 0));
        $to    = mb_strimwidth($order['who'] !== '' ? $order['who'] : 'Shopify', 0, 150, '…') . ", $name";
        $add->bind_param("isis", $GroupID, $to, $userID, $name);
        $add->execute();
        $pickID = $add->insert_id;
        foreach ($items as $item) {
            $line->bind_param("iissi", $pickID, $item['InventoryID'], $item['SKU'], $item['Name'], $item['qty']);
            $line->execute();
        }
        $conn->commit();
        $result['made']++;
    } catch (SendProblem $e) {
        $conn->rollback();
        $leave($name, $e->getMessage());
    } catch (mysqli_sql_exception $e) {
        $conn->rollback();
        error_log("shopify.php: " . $e->getMessage());
        $leave($name, 'something went wrong. Upload the file again.');
    }
}
note($conn, 'data', "Read a Shopify orders file: {$result['made']} pick lists made");
$_SESSION['shopify'] = $result;
back();
