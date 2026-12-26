<?php
// findItems.php - items that match what someone is typing or scanning on a new order. Answers in JSON.
// With nothing typed it suggests what is running low.
require_once __DIR__ . '/../includes/bootstrap.php';
include '../includes/connection.php';
include '../includes/codes.php';

header('Content-Type: application/json; charset=utf-8');
if (!isset($_SESSION["userID"], $_SESSION["GroupID"])) {
    http_response_code(401);
    exit('[]');
}
$GroupID = (int) $_SESSION["GroupID"];
$q = is_string($_GET['q'] ?? null) ? mb_substr(trim($_GET['q']), 0, 100) : '';

$rows = function ($where, $types, ...$params) use ($conn, $GroupID) {
    $stmt = $conn->prepare("SELECT SKU, Barcode, Name, Stock, LowStockWarning, CostPrice FROM Inventory WHERE GroupID = ? AND $where LIMIT 8");
    $stmt->bind_param("i$types", $GroupID, ...$params);
    $stmt->execute();
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
};
if ($q === '') {
    $found = $rows("Stock <= LowStockWarning AND LowStockWarning > 0", "");
} else {
    // A scanned code finds its item straight away
    $found = $rows("InventoryID IN (" . idsByCode($conn, $GroupID, $q) . ")", "");
    if (!$found || ($_GET['exact'] ?? '') !== '1') {
        $like = '%' . addcslashes($q, '%_\\') . '%';
        $found = array_merge($found, $rows("(Name LIKE ? OR SKU LIKE ?) AND SKU <> ? AND SKU <> ?", "ssss", $like, $like, $q, $found[0]['SKU'] ?? $q));
    }
}
echo json_encode(array_map(fn($item) => [
    'sku'   => $item['SKU'],
    'code'  => $q !== '' && $item['Barcode'] !== null && in_array($item['Barcode'], codeParams($q), true) ? $q : null,   // what was scanned
    'name'  => $item['Name'],
    'stock' => (int) $item['Stock'],
    'low'   => (int) $item['Stock'] <= (int) $item['LowStockWarning'] && (int) $item['LowStockWarning'] > 0,
    'cost'  => $item['CostPrice'],
], array_slice($found, 0, 8)), JSON_INVALID_UTF8_SUBSTITUTE);
