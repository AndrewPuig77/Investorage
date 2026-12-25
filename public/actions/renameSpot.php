<?php
// renameSpot.php - gives a spot the name on its real label
require_once __DIR__ . '/../includes/bootstrap.php';
include '../includes/connection.php';

if (!isset($_SESSION["userID"], $_SESSION["GroupID"])) {
    header("Location: ../logIn.php");
    exit();
}
$GroupID = $_SESSION["GroupID"];
$spotID  = (int) ($_POST['spot'] ?? 0);
$code    = is_string($_POST['code'] ?? null) ? trim($_POST['code']) : '';

function backToSpot($spotID, $key, $text) {
    header("Location: ../warehouseMap.php?" . http_build_query(['spot' => $spotID, $key => $text]));
    exit();
}
if (strtolower($_SESSION['Role'] ?? '') !== 'admin') {
    backToSpot($spotID, 'error', 'Only admins can rename spots.');
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || $code === '' || mb_strlen($code) > 40) {
    backToSpot($spotID, 'error', 'Enter a name of up to 40 characters.');
}
try {
    $stmt = $conn->prepare("UPDATE Spots SET Code = ? WHERE SpotID = ? AND GroupID = ?");
    $stmt->bind_param("sii", $code, $spotID, $GroupID);
    $stmt->execute();
} catch (mysqli_sql_exception $e) {
    if ($e->getCode() === 1062) {
        backToSpot($spotID, 'error', "Another spot is already called $code.");
    }
    throw $e;
}
backToSpot($spotID, 'message', "Renamed to $code.");
