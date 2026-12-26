<?php
// Stock leaving the warehouse: straight from Send stock, or after a pick list. Needs spots.php and batches.php.

// What to tell the person; nothing has been saved
class SendProblem extends Exception {}

// How many of an item are promised to pick lists, other than $exceptPick
function promised($conn, $inventoryID, $exceptPick = 0) {
    $stmt = $conn->prepare("SELECT COALESCE(SUM(Quantity), 0) AS n FROM PickItems WHERE InventoryID = ? AND PickID <> ?");
    $stmt->bind_param("ii", $inventoryID, $exceptPick);
    $stmt->execute();
    $n = (int) $stmt->get_result()->fetch_assoc()['n'];
    $stmt->close();
    return $n;
}

// Locks the items and checks there is enough of each that isn't promised to someone else.
// $wanted is [SKU => how many]. Returns the item rows by SKU, each with 'qty'.
function lockToSend($conn, $GroupID, array $wanted, $pickID = 0) {
    uksort($wanted, fn($a, $b) => strcmp((string) $a, (string) $b));   // everyone locks items in the same order
    $lock  = $conn->prepare("SELECT InventoryID, SKU, Name, Category, Stock, SalesPrice FROM Inventory WHERE SKU = ? AND GroupID = ? FOR UPDATE");
    $items = [];
    foreach ($wanted as $sku => $qty) {
        $sku = (string) $sku;
        $lock->bind_param("si", $sku, $GroupID);
        $lock->execute();
        $item = $lock->get_result()->fetch_assoc();
        if (!$item) {
            throw new SendProblem('One of the items is no longer in your warehouse.');
        }
        if (isset($items[$item['SKU']])) {
            throw new SendProblem('An item was listed more than once.');
        }
        if ($qty > (int) $item['Stock']) {
            throw new SendProblem("Only {$item['Stock']} of {$item['Name']} in stock.");
        }
        $expired = expiredUnits($conn, $item['InventoryID']);
        if ($expired && $qty > (int) $item['Stock'] - $expired) {
            throw new SendProblem('Only ' . number_format($item['Stock'] - $expired) . " of {$item['Name']} can be sent. " . number_format($expired) . ($expired === 1 ? ' has' : ' have') . ' expired.');
        }
        $promised = $pickID ? 0 : promised($conn, $item['InventoryID']);
        if ($qty > (int) $item['Stock'] - $expired - $promised) {
            throw new SendProblem('Only ' . max(0, $item['Stock'] - $expired - $promised) . " of {$item['Name']} free to send. " . number_format($promised) . ($promised === 1 ? ' is' : ' are') . ' on a pick list.');
        }
        $items[$item['SKU']] = $item + ['qty' => (int) $qty];
    }
    $lock->close();
    return $items;
}

// Takes the items out of stock and keeps the record. Call it inside a transaction, with the rows
// from lockToSend(). $takes says which spots they came from: [InventoryID => [SpotID => how many]].
function sendStock($conn, $GroupID, $userID, $by, $destination, array $items, array $takes = [], $contactID = null, $reference = null) {
    $exportID   = 'EXP_' . randomCode();
    $totalItems = array_sum(array_column($items, 'qty'));
    $totalValue = array_sum(array_map(fn($item) => $item['qty'] * (float) $item['SalesPrice'], $items));
    $order = $conn->prepare("INSERT INTO ExportOrders (ExportOrderID, ExportDate, Destination, ExportedBy, UserID, GroupID, TotalItems, TotalValue, ContactID, Reference) VALUES (?, NOW(), ?, ?, ?, ?, ?, ?, ?, ?)");
    $order->bind_param("sssiiidis", $exportID, $destination, $by, $userID, $GroupID, $totalItems, $totalValue, $contactID, $reference);
    $order->execute();
    $order->close();

    $addLine  = $conn->prepare("INSERT INTO ExportOrderItems (ExportOrderID, SKU, Category, QuantityExported, Price) VALUES (?, ?, ?, ?, ?)");
    $setStock = $conn->prepare("UPDATE Inventory SET Stock = ? WHERE InventoryID = ?");
    $addLog   = $conn->prepare("INSERT INTO inventory_log (SKU, ChangeType, OldValue, NewValue, CreatedAt, User_Id) VALUES (?, 'export', ?, ?, NOW(), ?)");
    $addBatch = $conn->prepare("INSERT INTO ExportBatches (GroupID, ExportOrderID, SKU, Code, Expires, Quantity) VALUES (?, ?, ?, ?, ?, ?)");
    foreach ($items as $item) {
        $id  = (int) $item['InventoryID'];
        $qty = $item['qty'];
        $new = (int) $item['Stock'] - $qty;
        $addLine->bind_param("sssid", $exportID, $item['SKU'], $item['Category'], $qty, $item['SalesPrice']);
        $addLine->execute();
        $setStock->bind_param("ii", $new, $id);
        $setStock->execute();
        foreach ($takes[$id] ?? [] as $spotID => $taken) {
            $there = $spotID ? spotQuantity($conn, $spotID, $id) : 0;
            if ($taken > 0 && $there > 0) changeSpot($conn, $spotID, $id, -min($taken, $there));
        }
        trimSpots($conn, $id, $new);   // whatever wasn't said comes from the usual places
        foreach (takeBatches($conn, $id, (int) $item['Stock'], $new) as $batch) {
            $addBatch->bind_param("issssi", $GroupID, $exportID, $item['SKU'], $batch['Code'], $batch['Expires'], $batch['Quantity']);
            $addBatch->execute();
        }
        $old = "Stock: {$item['Stock']}";
        $now = "Stock: $new (exported $qty)";
        $addLog->bind_param("sssi", $item['SKU'], $old, $now, $userID);
        $addLog->execute();
    }
    note($conn, 'orders', "Sent $totalItems " . ($totalItems === 1 ? 'unit' : 'units') . " to $destination ($exportID)");
    return $exportID;
}
