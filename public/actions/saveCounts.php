<?php
// saveCounts.php - how often the regular count comes round, and how many items it takes
require_once __DIR__ . '/../includes/bootstrap.php';
include '../includes/connection.php';
include '../includes/picking.php';
include '../includes/jobs.php';

if (!isset($_SESSION["userID"], $_SESSION["GroupID"])) {
    header("Location: ../logIn.php");
    exit();
}
$GroupID = (int) $_SESSION["GroupID"];
$text    = fn($key) => is_string($_POST[$key] ?? null) ? trim($_POST[$key]) : '';
$every   = ctype_digit($text('every')) ? (int) $text('every') : -1;
$items   = ctype_digit($text('items')) ? (int) $text('items') : 0;
if (!isset(COUNT_EVERY[$every]) || $items < 1 || $items > 200) {
    header("Location: ../stockCounts.php?error=" . urlencode(isset(COUNT_EVERY[$every]) ? 'Choose 1 to 200 items for each count.' : 'Choose how often to count.'));
    exit();
}
// Counting more often than before can bring the next one forward, never past today
$latest = date('Y-m-d', strtotime(localToday() . " +$every days"));
$stmt = $conn->prepare("UPDATE WarehouseGroups SET CountEvery = ?, CountItems = ?, CountNextOn = IF(CountNextOn > ?, ?, CountNextOn) WHERE GroupID = ?");
$stmt->bind_param("iissi", $every, $items, $latest, $latest, $GroupID);
$stmt->execute();
note($conn, 'data', $every ? 'Set the regular count to ' . lcfirst(COUNT_EVERY[$every][0]) . ", $items items" : 'Switched the regular count off');
header("Location: ../stockCounts.php?message=" . urlencode($every ? COUNT_EVERY[$every][0] . ", $items items." : 'The regular count is off.'));
exit();
