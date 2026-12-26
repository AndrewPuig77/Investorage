<?php
// finishPick.php - sends what was collected on a pick list, or cancels the list
require_once __DIR__ . '/../includes/bootstrap.php';
include '../includes/connection.php';
include '../includes/spots.php';
include '../includes/batches.php';
include '../includes/sending.php';

if (!isset($_SESSION["userID"], $_SESSION["GroupID"])) {
    header("Location: ../logIn.php");
    exit();
}
$GroupID = (int) $_SESSION["GroupID"];
$pickID  = is_string($_POST['pick'] ?? null) ? (int) $_POST['pick'] : 0;
$cancel  = isset($_POST['cancel']);

function done($key, $text, $page = 'exportWarehouseView.php?') {
    header("Location: ../$page" . http_build_query([$key => $text]));
    exit();
}
if ($cancel && !can('send')) {
    done('error', 'Only admins and managers can cancel a pick list.', "pickList.php?id=$pickID&");
}

$conn->begin_transaction();
try {
    $lock = $conn->prepare("SELECT Destination, ContactID, Reference FROM PickLists WHERE PickID = ? AND GroupID = ? FOR UPDATE");
    $lock->bind_param("ii", $pickID, $GroupID);
    $lock->execute();
    $list = $lock->get_result()->fetch_assoc();
    $lock->close();
    if (!$list) {
        $conn->rollback();
        done('error', 'That pick list was already sent or cancelled.');
    }
    if (!$cancel) {
        $read = $conn->prepare("SELECT i.InventoryID, i.SKU, i.Name, t.SpotID, t.Quantity FROM PickItems i INNER JOIN PickTakes t ON t.PickID = i.PickID AND t.InventoryID = i.InventoryID WHERE i.PickID = ? AND t.Quantity > 0");
        $read->bind_param("i", $pickID);
        $read->execute();
        $takes = $wanted = [];
        foreach ($read->get_result()->fetch_all(MYSQLI_ASSOC) as $row) {
            $takes[(int) $row['InventoryID']][(int) $row['SpotID']] = (int) $row['Quantity'];
            $wanted[$row['SKU']] = ($wanted[$row['SKU']] ?? 0) + (int) $row['Quantity'];
        }
        $read->close();
        if (!$wanted) {
            throw new SendProblem('Nothing has been collected yet.');
        }
        // The item may have a new SKU since the list was made
        $now = $conn->prepare("SELECT InventoryID, SKU FROM Inventory WHERE GroupID = ? AND InventoryID IN (" . implode(',', array_keys($takes)) . ")");
        $now->bind_param("i", $GroupID);
        $now->execute();
        $skus = array_column($now->get_result()->fetch_all(MYSQLI_ASSOC), 'SKU', 'InventoryID');
        $now->close();
        $wanted = [];
        foreach ($takes as $id => $spots) {
            if (!isset($skus[$id])) {
                throw new SendProblem('Something you collected was removed from the inventory. Put it back on the list first.');
            }
            $wanted[$skus[$id]] = array_sum($spots);
        }
        $items = lockToSend($conn, $GroupID, $wanted, $pickID);
        sendStock($conn, $GroupID, $_SESSION["userID"], $_SESSION["userName"] ?? "Unknown", $list['Destination'], $items, $takes, $list['ContactID'], $list['Reference']);
    }
    foreach (['PickTakes', 'PickItems', 'PickLists'] as $table) {
        $drop = $conn->prepare("DELETE FROM $table WHERE PickID = ?");
        $drop->bind_param("i", $pickID);
        $drop->execute();
        $drop->close();
    }
    $conn->commit();
} catch (SendProblem $e) {
    $conn->rollback();
    done('error', $e->getMessage(), "pickList.php?id=$pickID&");
} catch (Throwable $e) {
    $conn->rollback();
    error_log("finishPick.php: " . $e->getMessage());
    done('error', 'Something went wrong. Nothing was changed, so you can try again.', "pickList.php?id=$pickID&");
}
$conn->close();
done('message', $cancel ? "Cancelled the pick list for {$list['Destination']}. Your stock hasn't changed." : "Sent to {$list['Destination']}. Stock is updated.");
