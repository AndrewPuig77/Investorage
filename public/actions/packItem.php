<?php
// packItem.php - how many of an item are in the box. Answers in JSON for pack.js (quiet), or goes back to the page.
require_once __DIR__ . '/../includes/bootstrap.php';
include '../includes/connection.php';

if (!isset($_SESSION["userID"], $_SESSION["GroupID"])) {
    header("Location: ../logIn.php");
    exit();
}
$GroupID = (int) $_SESSION["GroupID"];
$number  = fn($key) => is_string($_POST[$key] ?? null) && ctype_digit($_POST[$key]) && strlen($_POST[$key]) < 10 ? (int) $_POST[$key] : null;
[$pickID, $itemID, $in] = [$number('pick') ?? 0, $number('item') ?? 0, $number('in')];
$done = function ($error = '') use ($pickID) {
    if (isset($_POST['quiet'])) {
        header('Content-Type: application/json; charset=utf-8');
        exit(json_encode(['success' => $error === ''] + ($error === '' ? [] : ['error' => $error])));
    }
    header("Location: ../pack.php?" . http_build_query(['id' => $pickID] + array_filter(['error' => $error])));
    exit();
};
if ($in === null) {
    $done('Enter how many are in the box.');
}
// Never more than was collected
$stmt = $conn->prepare("UPDATE PickItems i INNER JOIN PickLists p ON p.PickID = i.PickID
    SET i.Packed = LEAST(?, (SELECT COALESCE(SUM(t.Quantity), 0) FROM PickTakes t WHERE t.PickID = i.PickID AND t.InventoryID = i.InventoryID)) WHERE i.PickID = ? AND i.InventoryID = ? AND p.GroupID = ?");
$stmt->bind_param("iiii", $in, $pickID, $itemID, $GroupID);
$stmt->execute();
if (!$stmt->affected_rows) {   // nothing changed: is it there at all?
    $stmt = $conn->prepare("SELECT 1 FROM PickItems i INNER JOIN PickLists p ON p.PickID = i.PickID WHERE i.PickID = ? AND i.InventoryID = ? AND p.GroupID = ?");
    $stmt->bind_param("iii", $pickID, $itemID, $GroupID);
    $stmt->execute();
    if (!$stmt->get_result()->num_rows) $done('That order was sent or cancelled, or the item isn\'t in it.');
}
$done();
