<?php
// findByPhoto.php - finds items by what a photo looks like. The browser turns a photo into numbers (assets/js/vision.js):
//   marks          the items with photos that look most like it
//   photo + marks  keeps the numbers of a saved photo, so it can be found
//   missing        which photos after this PhotoID have no numbers yet
// Answers in JSON.
require_once __DIR__ . '/../includes/bootstrap.php';
include '../includes/connection.php';
include '../includes/photos.php';

$answer = function ($what) {
    header('Content-Type: application/json; charset=utf-8');
    exit(json_encode($what, JSON_INVALID_UTF8_SUBSTITUTE));
};
$no = fn($error) => $answer(['success' => false, 'error' => $error]);
if (!isset($_SESSION["userID"], $_SESSION["GroupID"])) {
    $no('Your session ended. Log in again.');
}
$GroupID = (int) $_SESSION["GroupID"];
$canSave = can('stock');
session_write_close();

$file  = $_FILES['marks'] ?? null;
$marks = is_array($file) && is_string($file['tmp_name'] ?? null) && $file['error'] === UPLOAD_ERR_OK && $file['size'] === PHOTO_MARKS && is_uploaded_file($file['tmp_name'])
    ? file_get_contents($file['tmp_name']) : null;
if ($marks !== null && trim($marks, "\0") === '') {
    $marks = null;
}

if (isset($_POST['missing'])) {
    if (!$canSave) {
        $answer(['success' => true, 'photos' => [], 'left' => 0]);
    }
    $after = is_string($_POST['missing']) ? (int) $_POST['missing'] : 0;
    $where = "FROM Photos WHERE GroupID = $GroupID AND Kind = 'item' AND Marks IS NULL AND PhotoID > $after";
    $answer(['success' => true, 'photos' => array_map('intval', array_column($conn->query("SELECT PhotoID $where ORDER BY PhotoID LIMIT 50")->fetch_all(MYSQLI_ASSOC), 'PhotoID')),
        'left' => (int) $conn->query("SELECT COUNT(*) $where")->fetch_row()[0]]);
}
if ($marks === null) {
    $no('The photo didn\'t arrive. Please try again.');
}
if (isset($_POST['photo'])) {
    if (!$canSave) {
        $no('Your role doesn\'t include that.');
    }
    $id   = is_string($_POST['photo']) ? (int) $_POST['photo'] : 0;
    $stmt = $conn->prepare("UPDATE Photos SET Marks = ? WHERE PhotoID = ? AND GroupID = ? AND Kind = 'item' AND Marks IS NULL");
    $stmt->bind_param("sii", $marks, $id, $GroupID);
    $stmt->execute();
    $answer(['success' => true]);
}

// How alike: 1 is the same picture. Each item counts by its best photo. Reads the rows one by one, so
// thousands of photos don't fill the memory.
$mine = array_values(unpack('C*', $marks));
$used = array_filter($mine);
$size = sqrt(array_sum(array_map(fn($n) => $n * $n, $mine)));
$best = [];
$rows = $conn->query("SELECT PhotoID, Ref, Marks FROM Photos WHERE GroupID = $GroupID AND Kind = 'item' AND Marks IS NOT NULL", MYSQLI_USE_RESULT);
while ($row = $rows->fetch_row()) {
    if (strlen($row[2]) !== PHOTO_MARKS) continue;
    $its = unpack('C*', $row[2]);   // counts from 1
    $sum = $all = 0;
    foreach ($used as $i => $n) $sum += $n * $its[$i + 1];
    foreach ($its as $n) $all += $n * $n;
    $like = $all ? $sum / ($size * sqrt($all)) : 0;
    if ($like >= PHOTO_LIKE && $like > ($best[$row[1]][0] ?? 0)) $best[$row[1]] = [$like, (int) $row[0]];
}
$rows->free();
uasort($best, fn($a, $b) => $b[0] <=> $a[0]);

$items = [];
$stmt  = $conn->prepare("SELECT SKU, Name, Stock FROM Inventory WHERE SKU = ? AND GroupID = ? LIMIT 1");
foreach ($best as $sku => [$like, $photo]) {
    $sku = (string) $sku;
    $stmt->bind_param("si", $sku, $GroupID);
    $stmt->execute();
    if ($item = $stmt->get_result()->fetch_assoc()) {   // a photo outlives a removed item for a week
        $items[] = ['sku' => $item['SKU'], 'name' => $item['Name'], 'stock' => (int) $item['Stock'], 'photo' => $photo, 'close' => $like >= PHOTO_SAME];
    }
    if (count($items) === 8) break;
}
$answer(['success' => true, 'items' => $items]);
