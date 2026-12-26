<?php
// photo.php - one photo (?id=), for people of the warehouse it belongs to
require_once __DIR__ . '/includes/bootstrap.php';
include 'includes/connection.php';

$id      = is_string($_GET['id'] ?? null) ? (int) $_GET['id'] : 0;
$GroupID = (int) ($_SESSION["GroupID"] ?? 0);
$stmt = $conn->prepare("SELECT Data FROM Photos WHERE PhotoID = ? AND GroupID = ?");
$stmt->bind_param("ii", $id, $GroupID);
$stmt->execute();
$photo = $stmt->get_result()->fetch_assoc();
if (!$photo || !isset($_SESSION['userID'])) {
    http_response_code(404);
    header('Content-Type: text/plain');
    exit('That photo is no longer there.');
}
session_write_close();   // several photos load at once
header('Content-Type: image/jpeg');
header('X-Content-Type-Options: nosniff');
header('Content-Length: ' . strlen($photo['Data']));
header('Cache-Control: private, max-age=2592000, immutable');   // a photo never changes, it only goes
header_remove('Pragma');
header_remove('Expires');
echo $photo['Data'];
