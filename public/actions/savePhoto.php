<?php
// savePhoto.php - adds a photo (kind, ref and the file "image") or removes one (photo). Answers photos.js in JSON,
// and goes back to the page for a plain form.
require_once __DIR__ . '/../includes/bootstrap.php';
include '../includes/connection.php';
include '../includes/photos.php';

$quiet  = isset($_POST['quiet']);
$answer = function ($error, $id = null) use ($quiet) {
    if ($quiet) {
        header('Content-Type: application/json; charset=utf-8');
        exit(json_encode($error === '' ? ['success' => true, 'id' => $id] : ['success' => false, 'error' => $error]));
    }
    $back = parse_url($_SERVER['HTTP_REFERER'] ?? '');   // only the page and its query, so it stays on this site
    $page = basename($back['path'] ?? '');
    parse_str($back['query'] ?? '', $query);
    unset($query['error'], $query['message']);
    header("Location: ../" . (preg_match('/^\w+\.php$/', $page) ? $page : 'activeHome.php') . '?' . http_build_query($query + ($error === '' ? ['message' => 'Removed the photo.'] : ['error' => $error])));
    exit();
};
if (!isset($_SESSION["userID"], $_SESSION["GroupID"])) {
    $answer('Your session ended. Log in again.');
}
$GroupID = (int) $_SESSION["GroupID"];
$text    = fn($key) => is_string($_POST[$key] ?? null) ? $_POST[$key] : '';

if ($text('photo') !== '') {
    $id   = (int) $text('photo');
    $stmt = $conn->prepare("DELETE FROM Photos WHERE PhotoID = ? AND GroupID = ?");
    $stmt->bind_param("ii", $id, $GroupID);
    $stmt->execute();
    $answer($stmt->affected_rows ? '' : 'That photo was already removed.');
}

[$kind, $ref] = [$text('kind'), $text('ref')];
$file = $_FILES['image'] ?? null;
if (!photoBelongs($conn, $GroupID, $kind, $ref)) {
    $answer('What this photo is of isn\'t in your warehouse any more.');
}
if (!is_array($file) || !is_string($file['tmp_name'] ?? null) || $file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
    $answer(in_array($file['error'] ?? 0, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) ? 'That photo is too big.' : 'The photo didn\'t arrive. Please try again.');
}
$data = $file['size'] <= PHOTO_BYTES ? cleanJpeg((string) file_get_contents($file['tmp_name'])) : null;
if ($data === null) {
    $answer($file['size'] > PHOTO_BYTES ? 'That photo is too big.' : 'That isn\'t a photo this page can use.');
}
// What nothing points to any more: items that were removed a week ago, and returns that were never saved
$conn->query("DELETE p FROM Photos p LEFT JOIN Inventory i ON i.SKU = p.Ref AND i.GroupID = p.GroupID WHERE p.GroupID = $GroupID AND p.Kind = 'item' AND p.CreatedAt < NOW() - INTERVAL 7 DAY AND i.InventoryID IS NULL");
$conn->query("DELETE p FROM Photos p LEFT JOIN Returns r ON r.PhotoKey = p.Ref AND r.GroupID = p.GroupID WHERE p.GroupID = $GroupID AND p.Kind = 'return' AND p.CreatedAt < NOW() - INTERVAL 1 DAY AND r.ReturnID IS NULL");
// One at a time for a warehouse, so the limits hold
$conn->begin_transaction();
$conn->query("SELECT GroupID FROM WarehouseGroups WHERE GroupID = $GroupID FOR UPDATE");
if (count(photosOf($conn, $GroupID, $kind, [$ref])[$ref] ?? []) >= PHOTOS_EACH) {
    $answer('There can be up to ' . PHOTOS_EACH . ' photos. Remove one first.');
}
if ((int) $conn->query("SELECT COUNT(*) FROM Photos WHERE GroupID = $GroupID")->fetch_row()[0] >= (empty($_SESSION['isDemoAccount']) ? PHOTOS_ALL : 30)) {
    $answer('Your warehouse has as many photos as it can keep. Remove some first.');
}
$stmt = $conn->prepare("INSERT INTO Photos (GroupID, Kind, Ref, Data, UserID, CreatedAt) VALUES (?, ?, ?, ?, ?, NOW())");
$stmt->bind_param("isssi", $GroupID, $kind, $ref, $data, $_SESSION['userID']);
$stmt->execute();
$id = $stmt->insert_id;
$conn->commit();
$answer('', $id);
