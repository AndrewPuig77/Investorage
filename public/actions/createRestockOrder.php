<?php
// createRestockOrder.php - turns items picked on the inventory list into a pending incoming order
require_once __DIR__ . '/../includes/bootstrap.php';
include '../includes/connection.php';
include '../includes/inventoryReturn.php';
include '../includes/orderRules.php';
include '../includes/orderSave.php';
include '../includes/contacts.php';

if (!isset($_SESSION["userID"]) || !isset($_SESSION["GroupID"])) {
    header("Location: ../logIn.php");
    exit();
}
$User_Id     = $_SESSION["userID"];
$GroupID     = $_SESSION["GroupID"];
$returnQuery = $_POST['return'] ?? '';

function backToList($returnQuery, $text) {
    header("Location: " . inventoryListUrl($returnQuery, 'error', $text));
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    backToList($returnQuery, 'Pick items on the inventory list to reorder.');
}

$quantities = (array) ($_POST['qty'] ?? []);
$prices     = (array) ($_POST['price'] ?? []);
$skus       = (array) ($_POST['sku'] ?? []);
$expected   = (string) ($_POST['expectedDate'] ?? '');

if (!futureDate($expected)) {
    backToList($returnQuery, 'Choose an expected delivery date of today or later.');
}

$supplier = contactName($_POST['supplier'] ?? '');
if ($supplier === null) {
    backToList($returnQuery, "The supplier's name can have up to 190 characters.");
}

$lines = [];
$lookup = $conn->prepare("SELECT Name, Category, Description, LowStockWarning, SupplierID FROM Inventory WHERE SKU = ? AND GroupID = ?");
foreach ($quantities as $n => $qtyText) {
    $sku = (string) ($skus[$n] ?? $n);
    $qtyText = trim((string) $qtyText);
    $priceText = trim((string) ($prices[$n] ?? ''));

    $lookup->bind_param("si", $sku, $GroupID);
    $lookup->execute();
    $item = $lookup->get_result()->fetch_assoc();
    if (!$item) {
        backToList($returnQuery, "$sku is no longer in your warehouse.");
    }
    if (!ctype_digit($qtyText) || (int) $qtyText < 1) {
        backToList($returnQuery, "Order at least 1 of {$item['Name']}, or leave it out.");
    }
    if (!is_numeric($priceText) || (float) $priceText < 0) {
        backToList($returnQuery, "Enter a unit cost of 0 or more for {$item['Name']}.");
    }

    if (orderLineProblem($priceText, $qtyText, 0) !== null || (float) $priceText * (int) $qtyText > 9999999999.99) {
        backToList($returnQuery, "That is too much {$item['Name']} for one order.");
    }

    $qty = (int) $qtyText;
    $price = round((float) $priceText, 2);
    $lines[] = $item + ['SKU' => $sku, 'qty' => $qty, 'price' => $price];
}
$lookup->close();

if (empty($lines)) {
    backToList($returnQuery, 'Pick at least one item to reorder.');
}

try {
    // One supplier for all of it, or an order for each item's usual one
    $chosen = contactNamed($conn, $GroupID, 'supplier', $supplier);
    $orders = [];
    foreach ($lines as $line) {
        $from = $chosen ?? ($line['SupplierID'] ? (int) $line['SupplierID'] : null);
        $orders[(int) $from] ??= ['ORD' . strtoupper(randomCode()), $from, []];
        $orders[(int) $from][2][] = $line;
    }
    saveNewOrders($conn, array_values($orders), $expected, $User_Id);
    foreach ($orders as [$number, , $some]) note($conn, 'orders', "Placed order $number to restock " . count($some) . (count($some) === 1 ? ' item' : ' items'));
} catch (mysqli_sql_exception $e) {
    error_log("createRestockOrder.php: " . $e->getMessage());
    backToList($returnQuery, 'Something went wrong creating the order. Nothing was saved.');
}
$conn->close();

$count = count($lines);
header("Location: ../orderManagement.php?" . http_build_query([
    'status'  => 'pending',
    'message' => count($orders) === 1
        ? 'Created restock order ' . reset($orders)[0] . " for $count " . ($count === 1 ? 'item' : 'items') . '. Mark it received when it arrives.'
        : 'Created ' . count($orders) . " orders for $count items, one for each supplier.",
]));
exit();
