<?php
// Shared by the pages that create, change and receive incoming orders

// Saves waiting orders and their lines, all or none. $orders is a list of [order number, ContactID of the supplier
// or null, lines]. Lines: SKU, Name, Category, Description, LowStockWarning, qty, price.
// $expected is Y-m-d or null. Throws mysqli_sql_exception, and then nothing is saved.
function saveNewOrders($conn, array $orders, $expected, $userID) {
    try {
        $conn->begin_transaction();
        $order  = $conn->prepare("INSERT INTO Orders (OrderID, OrderDate, OrderStatus, ExpectedDeliveryDate, TotalAmount, UserID, ContactID) VALUES (?, NOW(), 'pending', ?, ?, ?, ?)");
        $insert = $conn->prepare("
            INSERT INTO OrderItems (OrderID, SKU, Name, Category, Description, SalesPrice, Stock, LowStockWarning, Status, User_Id, Quantity)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'Ordered', ?, ?)
        ");
        foreach ($orders as [$orderID, $contactID, $lines]) {
            $total = round(array_sum(array_map(fn($line) => $line['qty'] * $line['price'], $lines)), 2);
            $order->bind_param("ssdii", $orderID, $expected, $total, $userID, $contactID);
            $order->execute();
            foreach ($lines as $line) {
                $low = (int) $line['LowStockWarning'];
                $description = $line['Description'] ?? '';
                $insert->bind_param("sssssdiiii", $orderID, $line['SKU'], $line['Name'], $line['Category'], $description, $line['price'], $line['qty'], $low, $userID, $line['qty']);
                $insert->execute();
            }
        }
        $order->close();
        $insert->close();
        $conn->commit();
    } catch (mysqli_sql_exception $e) {
        $conn->rollback();
        throw $e;
    }
}

// What an order's lines looked like when a page was opened. If it differs when the page is sent,
// someone else received or changed the order meanwhile.
function orderMark(array $items) {
    $lines = array_map(fn($item) => implode(' ', [$item['id'], $item['Quantity'], $item['SalesPrice'], $item['SKU']]), $items);
    sort($lines);
    return md5(implode("\n", $lines));
}

// A delivery that came in parts: ORDER-1, ORDER-2 and so on, the first one that is free
function partOrderID($conn, $orderID) {
    $check = $conn->prepare("SELECT 1 FROM Orders WHERE OrderID = ?");
    for ($n = 1; ; $n++) {
        $partID = mb_substr($orderID, 0, 64 - strlen("-$n")) . "-$n";
        $check->bind_param("s", $partID);
        $check->execute();
        if (!$check->get_result()->num_rows) {
            $check->close();
            return $partID;
        }
    }
}

// Y-m-d when the text is a real date of today or later, otherwise null
function futureDate($text) {
    $date = is_string($text) ? DateTime::createFromFormat('!Y-m-d', $text) : false;
    return $date && $date->format('Y-m-d') === $text && $text >= localToday() && $text < '3000' ? $text : null;
}
