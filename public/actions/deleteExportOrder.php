<?php
require_once __DIR__ . '/../includes/bootstrap.php';
include '../includes/connection.php';

if (!isset($_SESSION['userID'], $_SESSION['GroupID'])) {
    header("Location: ../logIn.php");
    exit();
}

function backToExports($key, $text) {
    header("Location: ../exportWarehouseView.php?" . http_build_query([$key => $text]));
    exit();
}

// Must be a POST request and have ExportOrderID
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || empty($_POST['ExportOrderID'])) {
    backToExports('error', 'Choose an export to delete.');
}

$GroupID       = $_SESSION["GroupID"];
$exportOrderID = trim($_POST['ExportOrderID']);

try {
    // Any admin in the warehouse can delete its export records; stock that was sent is not added back
    $conn->begin_transaction();
    $stmtItems = $conn->prepare("
        DELETE eoi FROM ExportOrderItems eoi
        INNER JOIN ExportOrders eo ON eoi.ExportOrderID = eo.ExportOrderID
        WHERE eo.ExportOrderID = ? AND eo.GroupID = ?
    ");
    $stmtItems->bind_param("si", $exportOrderID, $GroupID);
    $stmtItems->execute();
    $stmtItems->close();

    $stmtBatches = $conn->prepare("DELETE FROM ExportBatches WHERE ExportOrderID = ? AND GroupID = ?");
    $stmtBatches->bind_param("si", $exportOrderID, $GroupID);
    $stmtBatches->execute();
    $stmtBatches->close();

    $stmtDel = $conn->prepare("DELETE FROM ExportOrders WHERE ExportOrderID = ? AND GroupID = ?");
    $stmtDel->bind_param("si", $exportOrderID, $GroupID);
    $stmtDel->execute();
    $deleted = $stmtDel->affected_rows;
    $stmtDel->close();
    if ($deleted) note($conn, 'orders', "Deleted the record of export $exportOrderID");
    $conn->commit();
} catch (mysqli_sql_exception $e) {
    $conn->rollback();
    error_log("deleteExportOrder.php: " . $e->getMessage());
    backToExports('error', 'Something went wrong deleting that export. Nothing was deleted.');
}

$conn->close();
if ($deleted === 0) {
    backToExports('error', 'That export record was already deleted.');
}
backToExports('message', "Deleted the record of export $exportOrderID.");
