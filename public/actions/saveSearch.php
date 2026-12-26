<?php
// saveSearch.php - keeps the filters of the inventory list under a name, or forgets them (do=remove). Each person has their own.
require_once __DIR__ . '/../includes/bootstrap.php';
include '../includes/connection.php';
include '../includes/inventoryReturn.php';

if (!isset($_SESSION["userID"], $_SESSION["GroupID"])) {
    header("Location: ../logIn.php");
    exit();
}
$text  = fn($key) => is_string($_POST[$key] ?? null) && mb_check_encoding($_POST[$key], 'UTF-8') ? trim($_POST[$key]) : '';
$query = $text('query');
$back  = function ($key, $message) use ($query) {
    header("Location: " . inventoryListUrl($query, $key, $message));
    exit();
};
if ($text('do') === 'remove') {
    $id   = (int) $text('id');
    $stmt = $conn->prepare("DELETE FROM SavedSearches WHERE SearchID = ? AND UserID = ?");
    $stmt->bind_param("ii", $id, $_SESSION['userID']);
    $stmt->execute();
    $back('message', 'Forgot that search.');
}
parse_str($query, $parts);
$keep = [];
foreach (['search', 'category', 'status', 'stock', 'supplier', 'sort', 'order'] as $key) {
    if (is_string($parts[$key] ?? null) && $parts[$key] !== '') $keep[$key] = $parts[$key];
}
$saved = http_build_query($keep);
$name  = $text('name');
if (!array_diff_key($keep, ['sort' => 1, 'order' => 1])) $back('error', 'Search or filter first, then save it.');
if ($name === '' || mb_strlen($name) > 60) $back('error', 'Give it a name of up to 60 characters.');
if (strlen($saved) > 500) $back('error', 'That search is too long to save.');
$count = $conn->prepare("SELECT COUNT(*) FROM SavedSearches WHERE UserID = ? AND Name <> ?");
$count->bind_param("is", $_SESSION['userID'], $name);
$count->execute();
if ($count->get_result()->fetch_row()[0] >= 20) $back('error', 'You have 20 saved searches. Forget one first.');
$stmt = $conn->prepare("INSERT INTO SavedSearches (GroupID, UserID, Name, Query) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE Query = VALUES(Query), GroupID = VALUES(GroupID)");
$stmt->bind_param("iiss", $_SESSION['GroupID'], $_SESSION['userID'], $name, $saved);
$stmt->execute();
$back('message', "Saved as $name.");
