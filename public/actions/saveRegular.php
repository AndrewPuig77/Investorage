<?php
// saveRegular.php - do: add (from an order), change, skip or remove a regular order
require_once __DIR__ . '/../includes/bootstrap.php';
include '../includes/connection.php';
include '../includes/picking.php';
include '../includes/orderAccess.php';
include '../includes/repeat.php';

if (!isset($_SESSION["userID"], $_SESSION["GroupID"])) {
    header("Location: ../logIn.php");
    exit();
}
$GroupID = (int) $_SESSION["GroupID"];
$text    = fn($key) => is_string($_POST[$key] ?? null) ? trim($_POST[$key]) : '';
$back    = function ($key, $message, $page = 'regular.php') {
    header("Location: ../$page" . (str_contains($page, '?') ? '&' : '?') . http_build_query([$key => $message]));
    exit();
};
$do    = $text('do');
$day   = DateTime::createFromFormat('!Y-m-d', $text('next'));
$next  = $day && $day->format('Y-m-d') === $text('next') && $text('next') > '2000' && $text('next') < '2100' ? $text('next') : null;
$every = isset(REGULAR_EVERY[$text('every')]) ? $text('every') : null;
if (in_array($do, ['add', 'change'], true) && (!$next || !$every)) {
    $back('error', 'Choose how often and the next day.');
}
if ($do === 'add') {
    $way = $text('way') === 'out' ? 'out' : 'in';
    if (!can(REGULAR_NEEDS[$way])) $back('error', 'Your role doesn\'t include that.');
    if ($next < localToday()) $back('error', 'The next time must be today or later.', 'regular.php?' . http_build_query(['order' => $text('order'), 'way' => $way]));
    $order = orderToRepeat($conn, $GroupID, $way, $text('order'));
    if (!$order || !$order['lines']) $back('error', 'That order can\'t be repeated.');
    if ((int) pickRows($conn, "SELECT COUNT(*) AS n FROM RegularOrders WHERE GroupID = ?", "i", $GroupID)[0]['n'] >= 200) $back('error', 'You have 200 regular orders already. Remove one first.');
    $items = json_encode(array_map(fn($line) => ['sku' => (string) $line['sku'], 'name' => $line['name'], 'qty' => (int) $line['qty'], 'cost' => $line['cost'], 'category' => $line['category']], $order['lines']), JSON_INVALID_UTF8_SUBSTITUTE);
    $add = $conn->prepare("INSERT INTO RegularOrders (GroupID, Direction, ContactID, Destination, Items, Every, NextOn, UserID, CreatedAt) VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())");
    $add->bind_param("isissssi", $GroupID, $way, $order['contact'], $order['name'], $items, $every, $next, $_SESSION['userID']);
    $add->execute();
    note($conn, 'orders', 'Set up a regular order' . ($order['name'] !== '' ? ($way === 'in' ? ' from ' : ' to ') . $order['name'] : '') . ', ' . lcfirst(REGULAR_EVERY[$every]));
    $back('message', 'Saved. You\'ll be asked on ' . date('M j', strtotime($next)) . '.');
}

$conn->begin_transaction();
$regular = regularOrder($conn, $GroupID, $text('id'), true);
if (!$regular) $back('error', 'That regular order was already removed.');
if (!can(REGULAR_NEEDS[$regular['way']])) $back('error', 'Your role doesn\'t include that.');
if ($do === 'skip') {
    $next = regularDone($conn, $GroupID, $regular['id']);
    $conn->commit();
    $back('message', 'Skipped. The next one is on ' . date('M j', strtotime($next)) . '.');
}
if ($do === 'remove') {
    $conn->query("DELETE FROM RegularOrders WHERE RegularID = " . $regular['id'] . " AND GroupID = $GroupID");
    $conn->commit();
    note($conn, 'orders', 'Stopped a regular order' . ($regular['name'] !== '' ? ($regular['way'] === 'in' ? ' from ' : ' to ') . $regular['name'] : ''));
    $back('message', 'It won\'t repeat any more.');
}
if ($do !== 'change') $back('error', 'Choose what to do.');
$lines = [];
foreach ($regular['lines'] as $n => $line) {
    $qty = is_array($_POST['qty'] ?? null) ? $_POST['qty'][$n] ?? '' : '';
    if (!is_string($qty) || !ctype_digit(trim($qty)) || (int) $qty > 1000000) $back('error', 'Enter whole numbers of 0 or more.');
    if ((int) $qty) $lines[] = ['qty' => (int) $qty] + $line;
}
if (!$lines) $back('error', 'Keep at least one item, or stop repeating it.');
$items = json_encode($lines);
$save  = $conn->prepare("UPDATE RegularOrders SET Items = ?, Every = ?, NextOn = ? WHERE RegularID = ? AND GroupID = ?");
$save->bind_param("sssii", $items, $every, $next, $regular['id'], $GroupID);
$save->execute();
$conn->commit();
$back('message', 'Saved.');
