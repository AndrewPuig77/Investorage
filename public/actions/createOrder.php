<?php
// createOrder.php - saves an order typed in on newOrder.php. Answers in JSON, so a mistake never loses what was typed.
require_once __DIR__ . '/../includes/bootstrap.php';
include '../includes/connection.php';
include '../includes/orderRules.php';
include '../includes/orderSave.php';
include '../includes/contacts.php';
include '../includes/picking.php';
include '../includes/repeat.php';

header('Content-Type: application/json; charset=utf-8');
function answer(array $data) {
    exit(json_encode($data, JSON_INVALID_UTF8_SUBSTITUTE));
}

if (!isset($_SESSION["userID"], $_SESSION["GroupID"])) {
    answer(['error' => 'You were signed out. Sign in again in another tab, then come back here and save.']);
}
$User_Id = $_SESSION["userID"];
$GroupID = $_SESSION["GroupID"];
$text    = fn($value) => is_string($value) || is_int($value) || is_float($value) ? trim((string) $value) : '';

$typed = json_decode($text($_POST['lines'] ?? ''), true);
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !is_array($typed) || !$typed) {
    answer(['error' => 'Add at least one item first.']);
}
if (count($typed) > 2000) {
    answer(['error' => 'That is more than 2,000 items. Split it into two orders.']);
}

$expected = null;
if ($text($_POST['expected'] ?? '') !== '' && !($expected = futureDate($text($_POST['expected'])))) {
    answer(['error' => 'Choose an arrival date of today or later, or leave it empty.', 'field' => 'expected']);
}

$supplier = contactName($_POST['supplier'] ?? '');
if ($supplier === null) {
    answer(['error' => "The supplier's name can have up to 190 characters.", 'field' => 'supplier']);
}

// The page brings its own number, so sending the same order twice can't save it twice
$orderID = $text($_POST['orderNumber'] ?? '');
$ownID   = $text($_POST['key'] ?? '');
$isOwn   = $orderID === '';
if ($isOwn) {
    $orderID = preg_match('/^ORD[0-9A-F]{12}$/', $ownID) ? $ownID : 'ORD' . strtoupper(randomCode());
} elseif (!preg_match('/^[^\p{C}]{1,60}$/u', $orderID)) {
    answer(['error' => 'The order number can have up to 60 letters, numbers and signs.', 'field' => 'orderNumber']);
}

$lines  = [];
$seen   = [];
$total  = 0.0;
$lookup = $conn->prepare("SELECT SKU, Name, Category, Description, LowStockWarning FROM Inventory WHERE SKU = ? AND GroupID = ?");
foreach (array_values($typed) as $n => $line) {
    $line = is_array($line) ? $line : [];
    $sku  = $text($line['sku'] ?? '');
    $name = $text($line['name'] ?? '');
    $wrong = fn($problem, $field) => answer(['error' => ($name !== '' ? $name : ($sku !== '' ? $sku : 'Line ' . ($n + 1))) . ": $problem", 'line' => $n, 'field' => $field]);

    if ($sku === '' || mb_strlen($sku) > 50 || !mb_check_encoding($sku, 'UTF-8')) {
        $wrong('enter a SKU of up to 50 characters.', 'sku');
    }
    $lookup->bind_param("si", $sku, $GroupID);
    $lookup->execute();
    $item = $lookup->get_result()->fetch_assoc();
    if (!empty($line['isNew'])) {
        if ($item) {
            $wrong("the SKU $sku already belongs to {$item['Name']}. Find it with the search instead, or change the SKU.", 'sku');
        }
        if ($name === '' || mb_strlen($name) > 255 || !mb_check_encoding($name, 'UTF-8')) {
            $wrong('enter a name of up to 255 characters.', 'name');
        }
        $category = $text($line['category'] ?? '');
        if (mb_strlen($category) > 100 || !mb_check_encoding($category, 'UTF-8')) {
            $wrong('the category can have up to 100 characters.', 'category');
        }
        $item = ['SKU' => $sku, 'Name' => $name, 'Category' => $category, 'Description' => '', 'LowStockWarning' => 10];
    } elseif (!$item) {
        $wrong('it is no longer in your inventory. Remove it, or add it as a new item.', 'sku');
    }
    if (isset($seen[mb_strtolower($item['SKU'])])) {
        $wrong('it is on this order twice.', 'sku');
    }
    $seen[mb_strtolower($item['SKU'])] = true;

    $qty   = $text($line['qty'] ?? '');
    $price = $text($line['cost'] ?? '');
    if (!ctype_digit($qty) || (int) $qty < 1 || orderLineProblem(0, $qty, 0) !== null) {
        $wrong('enter how many you ordered, 1 or more.', 'qty');
    }
    if ($price === '' || orderLineProblem($price, 1, 0) !== null) {
        $wrong('enter what one costs, 0 or more.', 'cost');
    }
    $total += (int) $qty * round((float) $price, 2);
    if ($total > 9999999999.99) {
        $wrong('that is too much for one order.', 'qty');
    }
    $lines[] = $item + ['qty' => (int) $qty, 'price' => round((float) $price, 2)];
}
$lookup->close();
$already = empty($_POST['sure']) ? alreadyComing($conn, $GroupID, array_column($lines, 'SKU')) : '';
if ($already !== '' && !($isOwn && pickRows($conn, "SELECT 1 FROM Orders WHERE OrderID = ?", "s", $orderID))) {   // not when this very order got through before
    answer(['ask' => $already]);
}

$saved = 'orderManagement.php?' . http_build_query(['message' => "Order $orderID is on the way" . ($supplier === '' ? '' : " from $supplier") . ": " . number_format(count($lines)) . (count($lines) === 1 ? ' item.' : ' items.')]);
try {
    saveNewOrders($conn, [[$orderID, contactNamed($conn, $GroupID, 'supplier', $supplier), $lines]], $expected, $User_Id);
} catch (mysqli_sql_exception $e) {
    if ($e->getCode() === 1062) {
        if ($isOwn) {
            answer(['go' => $saved]);   // the first try got through after all
        }
        answer(['error' => "The order number $orderID is already used. Choose another, or leave it empty.", 'field' => 'orderNumber']);
    }
    error_log("createOrder.php: " . $e->getMessage());
    answer(['error' => 'Something went wrong saving the order. Nothing was saved, so you can try again.']);
}
if ($text($_POST['regular'] ?? '') !== '') {
    regularDone($conn, $GroupID, $text($_POST['regular']));
}
note($conn, 'orders', "Placed order $orderID" . ($supplier === '' ? '' : " with $supplier") . ' for ' . count($lines) . (count($lines) === 1 ? ' item' : ' items'));
answer(['go' => $saved]);
