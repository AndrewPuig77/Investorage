<?php
// readOrderFile.php - reads a supplier's spreadsheet for the Add an order page. Saves nothing: the lines go back as JSON to be checked there.
require_once __DIR__ . '/../includes/bootstrap.php';
include '../includes/connection.php';
include '../includes/spots.php';
include '../includes/batches.php';
include '../includes/orderRules.php';
include '../includes/contacts.php';
include '../includes/csv.php';
include '../includes/importing.php';
include '../includes/picking.php';
include '../includes/repeat.php';

header('Content-Type: application/json; charset=utf-8');
function answer(array $data) {
    exit(json_encode($data, JSON_INVALID_UTF8_SUBSTITUTE));
}
if (!isset($_SESSION["userID"], $_SESSION["GroupID"])) {
    answer(['error' => 'You were signed out. Sign in again in another tab, then come back here.']);
}
$GroupID = (int) $_SESSION["GroupID"];
const FILE_LINES = 1000;   // more than that is a price list, not an order

if (!uploadedFile('file')) {
    answer(['error' => 'That file is empty, or bigger than the website accepts.']);
}
try {
    $sheet = readStockFile($_FILES['file']['tmp_name'], '');
} catch (RuntimeException $e) {
    answer(['error' => $e->getMessage()]);
}
$columns = guessColumns($sheet['head']);
// On an order, "ordered" is how many there are, whatever else the file counts
foreach ($sheet['head'] as $position => $heading) {
    if (preg_match('/^((qty|quantity|units|pieces|pcs)?ordered|order(ed)?(qty|quantity|units)|(qty|quantity)to?order|reorder(qty|quantity))$/', headingKey($heading))) {
        $columns = array_diff($columns, ['Stock']);
        $columns[$position] = 'Stock';
        break;
    }
}
if (!array_intersect(['SKU', 'Name'], $columns)) {
    answer(['error' => 'No column in that file is called SKU, item or name. Add one of those above the items and try again.']);
}
$counts = in_array('Stock', $columns, true);
$read   = readItems($sheet, $columns);
$notes  = [];
foreach (array_slice($read['problems'], 0, 5, true) as $number => [$problem]) {
    $notes[] = "Row $number was left out: it $problem.";
}
if (count($read['problems']) > 5) {
    $notes[] = 'And ' . number_format(count($read['problems']) - 5) . ' more rows were left out.';
}
$items = $counts ? array_filter($read['items'], fn($item) => $item['Stock'] > 0) : $read['items'];
if (!$items) {
    answer(['error' => $notes ? implode(' ', $notes) : 'Nothing in that file has a number of units above 0.']);
}
if (count($items) > FILE_LINES) {
    answer(['error' => 'That file has ' . number_format(count($items)) . ' items. An order can have ' . number_format(FILE_LINES) . ', so split it' . ($counts ? '.' : ', or add a column with how many you ordered.')]);
}
$none = count($read['items']) - count($items);
if ($none) {
    $notes[] = number_format($none) . ($none === 1 ? ' item has' : ' items have') . ' no number of units, so ' . ($none === 1 ? 'it was' : 'they were') . ' left out.';
}
if (!$counts) {
    $notes[] = 'No column says how many you ordered. Fill that in below.';
}
matchItems($conn, $GroupID, $items);
$suppliers = array_unique(array_map(fn($item) => $item['Supplier'], $items));
$price     = fn($item) => $item['CostPrice'] !== '' ? $item['CostPrice'] : (in_array('SalesPrice', $columns, true) && (float) $item['SalesPrice'] > 0 ? $item['SalesPrice'] : null);
$lines     = linesNow($conn, $GroupID, array_values(array_map(fn($item) => ['sku' => $item['SKU'], 'name' => $item['Name'], 'qty' => $item['Stock'],
    'cost' => $price($item) === null ? null : round((float) $price($item), 2), 'category' => $item['Category']], $items)));
if (!$counts) {
    $lines = array_map(fn($line) => ['qty' => ''] + $line, $lines);
}
answer(['lines' => $lines, 'supplier' => count($suppliers) === 1 ? (string) contactName(reset($suppliers)) : '', 'notes' => $notes]);
