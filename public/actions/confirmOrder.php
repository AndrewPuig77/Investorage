<?php
// confirmOrder.php - records what actually arrived for an order and adds it to inventory.
// When the rest is still to come, what arrived becomes its own received order and the rest stays waiting.
require_once __DIR__ . '/../includes/bootstrap.php';
include '../includes/connection.php';
include '../includes/orderSave.php';
include '../includes/batches.php';

if (!isset($_SESSION["userID"]) || !isset($_SESSION["GroupID"])) {
    header("Location: ../logIn.php");
    exit();
}

$User_Id = $_SESSION["userID"];
$GroupID = $_SESSION["GroupID"];
$orderID = $_POST['orderID'] ?? '';

function backTo($page, $key, $text) {
    header("Location: ../$page" . (str_contains($page, '?') ? '&' : '?') . http_build_query([$key => $text]));
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !is_string($orderID) || $orderID === '') {
    backTo('orderManagement.php', 'error', 'Choose an order to receive.');
}
$receivePage = 'receiveOrder.php?' . http_build_query(['orderID' => $orderID]);

// 1. The order must be pending and placed by someone in this warehouse
$orderQuery = $conn->prepare("
    SELECT o.OrderID FROM Orders o
    INNER JOIN RoleAccess r ON o.UserID = r.UserID
    WHERE o.OrderID = ? AND o.OrderStatus = 'pending' AND r.GroupID = ?
");
$orderQuery->bind_param("si", $orderID, $GroupID);
$orderQuery->execute();
$order = $orderQuery->get_result()->fetch_assoc();
$orderQuery->close();

if (!$order) {
    backTo('orderManagement.php', 'error', 'That order was already received or is not in your warehouse.');
}

// 2. Lock the order, so two people (or two taps) can't add the same delivery twice
$conn->begin_transaction();
$lockOrder = $conn->prepare("SELECT * FROM Orders WHERE OrderID = ? FOR UPDATE");
$lockOrder->bind_param("s", $orderID);
$lockOrder->execute();
$order = $lockOrder->get_result()->fetch_assoc();
$lockOrder->close();
if (!$order || $order['OrderStatus'] !== 'pending') {
    backTo('orderManagement.php', 'error', 'That order was already received.');
}

// Its items, with what arrived (defaults to what was ordered when not sent)
$itemQuery = $conn->prepare("SELECT * FROM OrderItems WHERE OrderID = ? FOR UPDATE");
$itemQuery->bind_param("s", $orderID);
$itemQuery->execute();
$items = $itemQuery->get_result()->fetch_all(MYSQLI_ASSOC);
$itemQuery->close();

$restLater = ($_POST['rest'] ?? '') === 'later';
$seen      = $_POST['seen'] ?? null;
if (($restLater || $seen !== null) && $seen !== orderMark($items)) {
    backTo($receivePage, 'error', 'Someone else changed or received part of this order after you opened it. Nothing was added. Please check it again.');
}
$restDate = null;
if ($restLater && ($_POST['restDate'] ?? '') !== '' && !($restDate = futureDate($_POST['restDate']))) {
    backTo($receivePage, 'error', 'Choose a date of today or later for the rest, or leave it empty. Nothing was added.');
}

$receivedInput = (array) ($_POST['received'] ?? []);
$priceInput    = (array) ($_POST['price'] ?? []);
$lines = [];
$anyReceived = false;
$orderedTotal = 0.0; // from the lines, as the receive screen shows it

foreach ($items as $item) {
    $id      = $item['id'];
    $ordered = (int) ($item['Quantity'] ?? $item['Stock']);
    if ($receivedInput && !isset($receivedInput[$id])) {
        backTo($receivePage, 'error', "{$item['Name']} was missing from what you sent, so nothing was added. Please check the delivery again.");
    }
    $qtyText   = isset($receivedInput[$id]) ? trim((string) $receivedInput[$id]) : (string) $ordered;
    $priceText = isset($priceInput[$id]) ? trim((string) $priceInput[$id]) : (string) $item['SalesPrice'];

    if (!ctype_digit($qtyText)) {
        backTo($receivePage, 'error', "Enter a whole number of 0 or more received for {$item['Name']}.");
    }
    if (!is_numeric($priceText) || (float) $priceText < 0) {
        backTo($receivePage, 'error', "Enter a price of 0 or more for {$item['Name']}.");
    }

    $received = (int) $qtyText;
    $batches  = readBatches(is_array($_POST['batch'] ?? null) ? $_POST['batch'][$id] ?? [] : [], $received, true);
    if (is_string($batches)) {
        backTo($receivePage, 'error', "{$item['Name']}: $batches. Nothing was added.");
    }
    $anyReceived = $anyReceived || $received > 0;
    $orderedTotal += $ordered * (float) $item['SalesPrice'];
    $lines[] = [
        'item'      => $item,
        'ordered'   => $ordered,
        'received'  => $received,
        'batches'   => $batches,
        'oldPrice'  => (float) $item['SalesPrice'],
        'price'     => round((float) $priceText, 2),
    ];
}

if (!$anyReceived) {
    backTo($receivePage, 'error', 'Nothing is marked as received. If nothing arrived, keep the order pending or delete it.');
}

try {
    // The rest only waits if there is any
    $stillToCome = array_sum(array_map(fn($line) => max(0, $line['ordered'] - $line['received']), $lines));
    $isPart  = $restLater && $stillToCome > 0;
    $savedAs = $isPart ? partOrderID($conn, $orderID) : $orderID;
    if ($isPart) {
        $partOrder = $conn->prepare("INSERT INTO Orders (OrderID, OrderDate, OrderStatus, ExpectedDeliveryDate, DateCompleted, TotalAmount, UserID, OrderType, ContactID) VALUES (?, ?, 'complete', ?, NOW(), 0, ?, 'part', ?)");
        $partOrder->bind_param("sssii", $savedAs, $order['OrderDate'], $order['ExpectedDeliveryDate'], $order['UserID'], $order['ContactID']);
        $partOrder->execute();
        $partOrder->close();
        $copyLine = $conn->prepare("
            INSERT INTO OrderItems (OrderID, SKU, Name, Category, Description, SalesPrice, Stock, LowStockWarning, Status, User_Id, Quantity)
            SELECT ?, SKU, Name, Category, Description, ?, ?, LowStockWarning, Status, User_Id, ? FROM OrderItems WHERE id = ?
        ");
        $restLine = $conn->prepare("UPDATE OrderItems SET Quantity = ?, Stock = ? WHERE id = ?");
    }

    $updateLine = $conn->prepare("UPDATE OrderItems SET OrderID = ?, Quantity = ?, Stock = ?, SalesPrice = ? WHERE id = ?");
    $findStock  = $conn->prepare("SELECT InventoryID, Stock FROM Inventory WHERE SKU = ? AND GroupID = ? FOR UPDATE");
    $addStock   = $conn->prepare("UPDATE Inventory SET Stock = ?, CostPrice = ?, LowStockWarning = ?, SupplierID = COALESCE(?, SupplierID), Status = 'In-Stock' WHERE SKU = ? AND GroupID = ?");
    $newItem    = $conn->prepare("
        INSERT INTO Inventory (SKU, Name, Category, Description, SalesPrice, CostPrice, Stock, Status, GroupID, LowStockWarning, User_Id, SupplierID)
        VALUES (?, ?, ?, ?, ?, ?, ?, 'In-Stock', ?, ?, ?, ?)
    ");
    $logLine    = $conn->prepare("INSERT INTO inventory_log (SKU, ChangeType, OldValue, NewValue, CreatedAt, User_Id) VALUES (?, 'import', ?, ?, NOW(), ?)");

    $receivedTotal = 0.0;
    $addedCount = 0;
    $differences = 0;
    $newCount = 0;

    foreach ($lines as $line) {
        $item     = $line['item'];
        $sku      = $item['SKU'];
        $received = $line['received'];
        $price    = $line['price'];
        $low      = (int) $item['LowStockWarning'];
        $receivedTotal += $received * $price;

        // 3. The order line now records what arrived and at what price
        $left = $isPart ? max(0, $line['ordered'] - $received) : 0;
        if ($left === 0) {
            $updateLine->bind_param("siidi", $savedAs, $received, $received, $price, $item['id']);
            $updateLine->execute();
        } else {
            $restLine->bind_param("iii", $left, $left, $item['id']);
            $restLine->execute();
            if ($received === 0) {
                continue;   // nothing of this one yet
            }
            $copyLine->bind_param("sdiii", $savedAs, $price, $received, $received, $item['id']);
            $copyLine->execute();
        }

        $shortOrOver   = $received !== $line['ordered'];
        $priceChanged  = abs($price - $line['oldPrice']) > 0.004;
        if ($shortOrOver || $priceChanged) {
            $differences++;
        }

        // 4. Add what arrived to inventory. The order's price is what was paid, so it becomes
        //    the cost; the selling price is only set for new items, as a starting point
        $isNew = false;
        if ($received > 0) {
            $findStock->bind_param("si", $sku, $GroupID);
            $findStock->execute();
            $existing = $findStock->get_result()->fetch_assoc();

            if ($existing) {
                $newStock = (int) $existing['Stock'] + $received;
                $addStock->bind_param("idiisi", $newStock, $price, $low, $order['ContactID'], $sku, $GroupID);
                $addStock->execute();
            } else {
                $isNew = true;
                $newCount++;
                $newItem->bind_param("ssssddiiiii", $sku, $item['Name'], $item['Category'], $item['Description'], $price, $price, $received, $GroupID, $low, $User_Id, $order['ContactID']);
                $newItem->execute();
            }
            foreach ($line['batches'] as $batch) {
                addBatch($conn, $GroupID, $existing['InventoryID'] ?? $newItem->insert_id, $batch['Code'], $batch['Expires'], $batch['Quantity']);
            }
            $addedCount++;
        }

        // 5. Log the line, including any difference from the order
        $oldVal = "Ordered {$line['ordered']} at $" . number_format($line['oldPrice'], 2);
        if ($received === 0) {
            $newVal = "Not received";
        } else {
            $newVal = ($isNew ? "New item. " : "") . "Received $received at $" . number_format($price, 2);
            if ($shortOrOver) {
                $newVal .= $received < $line['ordered'] ? ($left ? " ($left still to come)" : " (short " . ($line['ordered'] - $received) . ")") : " (" . ($received - $line['ordered']) . " extra)";
            }
        }
        $logLine->bind_param("sssi", $sku, $oldVal, $newVal, $User_Id);
        $logLine->execute();
    }

    // 6. Recalculated total, and what arrived is complete
    $receivedTotal = round($receivedTotal, 2);
    $updateOrder = $conn->prepare("UPDATE Orders SET OrderStatus = 'complete', DateCompleted = NOW(), TotalAmount = ? WHERE OrderID = ?");
    $updateOrder->bind_param("ds", $receivedTotal, $savedAs);
    $updateOrder->execute();
    if ($isPart) {
        $restOrder = $conn->prepare("UPDATE Orders SET OrderType = 'rest', ExpectedDeliveryDate = ?, TotalAmount = (SELECT COALESCE(SUM(SalesPrice * Quantity), 0) FROM OrderItems WHERE OrderID = ?) WHERE OrderID = ?");
        $restOrder->bind_param("sss", $restDate, $orderID, $orderID);
        $restOrder->execute();
    }

    foreach ([$updateLine, $findStock, $addStock, $newItem, $logLine, $updateOrder] as $stmt) {
        $stmt->close();
    }
    note($conn, 'orders', ($isPart ? 'Received part of' : 'Received') . " order $orderID");
    $conn->commit();
} catch (mysqli_sql_exception $e) {
    $conn->rollback();
    error_log("confirmOrder.php: " . $e->getMessage());
    backTo($receivePage, 'error', 'Something went wrong saving the delivery. Nothing was changed.');
}

$spotCheck = $conn->prepare("SELECT 1 FROM Spots WHERE GroupID = ? LIMIT 1");
$spotCheck->bind_param("i", $GroupID);
$spotCheck->execute();
$hasMap = $spotCheck->get_result()->num_rows > 0;
$conn->close();

// What to print labels for, one for each unit. labels.php?delivery=1 reads it.
$_SESSION['labels'] = ['order' => $orderID, 'lines' => []];
foreach ($lines as $line) {
    $left = $line['received'];
    foreach ($line['batches'] as $batch) {
        $_SESSION['labels']['lines'][] = ['sku' => $line['item']['SKU'], 'qty' => min($left, $batch['Quantity']), 'lot' => (string) $batch['Code'], 'expires' => $batch['Expires']];
        $left -= min($left, $batch['Quantity']);
    }
    if ($left > 0) $_SESSION['labels']['lines'][] = ['sku' => $line['item']['SKU'], 'qty' => $left, 'lot' => '', 'expires' => null];
}

$message = "Received $orderID: $addedCount " . ($addedCount === 1 ? 'item' : 'items') . " added to inventory.";
if ($isPart) {
    $message .= ' ' . number_format($stillToCome) . ($stillToCome === 1 ? ' unit is' : ' units are') . ' still on the way.';
} elseif ($differences > 0) {
    $message .= " Total $" . number_format($receivedTotal, 2) . " (ordered $" . number_format($orderedTotal, 2) . ").";
}
if ($newCount > 0) {
    $message .= " $newCount new: check the selling " . ($newCount === 1 ? 'price' : 'prices') . ', set to cost for now.';
}
if ($hasMap) {
    // Next job after receiving: give the new stock a place
    backTo('putAway.php?labels=1', 'message', $message . ' Now put it away.');
}
backTo('orderManagement.php?labels=1', 'message', $message);
