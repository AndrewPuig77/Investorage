<?php
// sameOrder.php - before stock is sent: did the same place just get some of the same? Answers {"text": ""} when not.
require_once __DIR__ . '/../includes/bootstrap.php';
include '../includes/connection.php';
include '../includes/picking.php';
include '../includes/repeat.php';

header('Content-Type: application/json; charset=utf-8');
if (!isset($_SESSION["userID"], $_SESSION["GroupID"])) {
    http_response_code(401);
    exit('{"text": ""}');
}
$place = is_string($_POST['place'] ?? null) ? trim($_POST['place']) : '';
$skus  = array_slice(array_filter((array) ($_POST['sku'] ?? []), 'is_string'), 0, 2000);
echo json_encode(['text' => alreadySent($conn, (int) $_SESSION["GroupID"], $place, $skus)], JSON_INVALID_UTF8_SUBSTITUTE);
