<?php
// countLine.php - saves what was counted. counted[ITEM_SPOT]=12, empty to take it back.
// With code and place it adds something that was found but isn't on the count. json=1 answers for count.js.
require_once __DIR__ . '/../includes/bootstrap.php';
include '../includes/connection.php';
include '../includes/spots.php';
include '../includes/codes.php';
include '../includes/counting.php';

$json    = ($_POST['json'] ?? '') === '1';
$countID = is_string($_POST['count'] ?? null) ? (int) $_POST['count'] : 0;
$back    = is_string($_POST['back'] ?? null) ? $_POST['back'] : '';
function answer($error = null, array $data = []) {
    global $json, $countID, $back;
    if ($json) {
        header('Content-Type: application/json; charset=utf-8');
        exit(json_encode($error === null ? $data : ['error' => $error], JSON_INVALID_UTF8_SUBSTITUTE));
    }
    parse_str($back, $query);
    header("Location: ../stockCount.php?" . http_build_query(array_filter(['id' => $countID] + array_filter(array_intersect_key($query, ['show' => 1, 'find' => 1, 'page' => 1]), 'is_string') + ['error' => $error])));
    exit();
}
if (!isset($_SESSION["userID"], $_SESSION["GroupID"])) {
    if ($json) answer('You were signed out. Sign in again in another tab, then carry on here.');
    header("Location: ../logIn.php");
    exit();
}
$User_Id = (int) $_SESSION["userID"];
$GroupID = (int) $_SESSION["GroupID"];
$number  = fn($text) => is_string($text) && ctype_digit(trim($text)) && strlen(trim($text)) < 10 ? (int) $text : null;

$conn->begin_transaction();
$lock = $conn->prepare("SELECT CountID FROM StockCounts WHERE CountID = ? AND GroupID = ? FOR UPDATE");
$lock->bind_param("ii", $countID, $GroupID);
$lock->execute();
if (!$lock->get_result()->num_rows) {
    $conn->rollback();
    answer('That count was finished or cancelled.');
}
$lock->close();

$lines = [];   // [item, spot, how many or null]
if (isset($_POST['code'])) {
    $code  = is_string($_POST['code']) ? trim($_POST['code']) : '';
    $place = is_string($_POST['place'] ?? null) ? trim($_POST['place']) : '';
    $qty   = $number($_POST['qty'] ?? null);
    $ids   = $code === '' ? '0' : idsByCode($conn, $GroupID, $code);
    $error = match (true) {
        $code === '' => 'Scan or type the item\'s SKU or barcode.',
        $ids === '0' => "No item in your inventory has the code $code. Add it on the inventory page first.",
        $qty === null => 'Enter how many you found.',
        default => null,
    };
    $spotID = 0;
    if ($error === null && $place !== '') {
        $spots = findSpots($conn, $GroupID, $place);
        $error = count($spots) === 1 ? null : ($spots ? "More than one building has a $place. Add the building in front." : "There is no spot called $place.");
        $spotID = (int) ($spots[0]['SpotID'] ?? 0);
    }
    if ($error !== null) {
        $conn->rollback();
        answer($error);
    }
    $lines[] = [(int) explode(',', $ids)[0], $spotID, $qty];
    $add = $conn->prepare("INSERT IGNORE INTO CountLines (CountID, InventoryID, SpotID) VALUES (?, ?, ?)");
    $add->bind_param("iii", $countID, $lines[0][0], $spotID);
    $add->execute();
} else {
    foreach (is_array($_POST['counted'] ?? null) ? $_POST['counted'] : [] as $key => $value) {
        $value = is_string($value) ? trim($value) : 'x';
        if (!preg_match('/^(\d{1,10})_(\d{1,10})$/', (string) $key, $m) || ($value !== '' && $number($value) === null)) {
            $conn->rollback();
            answer('Enter whole numbers, 0 or more.');
        }
        $lines[] = [(int) $m[1], (int) $m[2], $value === '' ? null : (int) $value];
    }
}

$read = $conn->prepare("SELECT l.Counted, l.Expected FROM CountLines l INNER JOIN Inventory i ON i.InventoryID = l.InventoryID WHERE l.CountID = ? AND l.InventoryID = ? AND l.SpotID = ?");
$save = $conn->prepare("UPDATE CountLines SET Expected = ?, Counted = ?, UserID = ? WHERE CountID = ? AND InventoryID = ? AND SpotID = ?");
$last = [];
foreach ($lines as [$item, $spotID, $qty]) {
    $read->bind_param("iii", $countID, $item, $spotID);
    $read->execute();
    $line = $read->get_result()->fetch_assoc();
    if (!$line) {
        $conn->rollback();
        answer('That item is not on this count any more.');
    }
    // The page sends every field without scripts; only what changed was counted just now
    if ($qty === ($line['Counted'] === null ? null : (int) $line['Counted'])) {
        $last = ['counted' => $qty, 'expected' => $line['Expected'] === null ? null : (int) $line['Expected']];
        continue;
    }
    $expected = $qty === null ? null : expectedThere($conn, $item, $spotID);
    $save->bind_param("iiiiii", $expected, $qty, $User_Id, $countID, $item, $spotID);
    $save->execute();
    $last = ['counted' => $qty, 'expected' => $expected];
}
$conn->commit();
$sum = $conn->prepare("SELECT COUNT(*) AS places, COUNT(Counted) AS counted_places, COALESCE(SUM(Counted <> Expected), 0) AS different FROM CountLines WHERE CountID = ?");
$sum->bind_param("i", $countID);
$sum->execute();
answer(null, $last + array_map('intval', $sum->get_result()->fetch_assoc()));
