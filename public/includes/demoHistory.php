<?php
// Six weeks of work for a demo warehouse, so its history, speeds, busy shelves and week have something to show.
// Needs picking.php. $contacts is [name => ContactID], $items the inventory rows by SKU, as they are today.

// Many rows in one go. $rows are lists of values, in the order of $columns.
function putRows($conn, $table, $columns, array $rows) {
    $each = '(' . implode(', ', array_fill(0, count($rows[0]), '?')) . ')';
    $stmt = $conn->prepare("INSERT INTO $table ($columns) VALUES " . implode(', ', array_fill(0, count($rows), $each)));
    $all  = array_merge(...$rows);
    $stmt->bind_param(implode('', array_map(fn($value) => is_int($value) ? 'i' : (is_float($value) ? 'd' : 's'), $all)), ...$all);
    $stmt->execute();
    $stmt->close();
}

function demoHistory($conn, $GroupID, $userID, $userName, array $contacts, array $items, array $colleagues) {
    $today = fn($days) => date('Y-m-d', strtotime(localToday() . " $days days"));
    // Work happens between 10 and 5 where the visitor is. Today's is just now.
    $ago   = fn($days, $hour = 0) => $days ? gmdate('Y-m-d H:i:s', strtotime(dayStart($today(-$days)) . ' UTC') + (17 - $hour) * 3600 - ($days * 7 + $hour * 13) % 60 * 60) : gmdate('Y-m-d H:i:s');
    $sold  = [   // how many days ago, to whom, what
        [43, 'Riverside Office', ['SKU003' => 6, 'SKU010' => 12]], [41, 'Branch Office - New York', ['SKU001' => 2, 'SKU005' => 5, 'SKU008' => 6]], [38, 'Corner Print Shop', ['SKU010' => 20, 'SKU003' => 4]],
        [36, 'Riverside Office', ['SKU002' => 3, 'SKU007' => 4]], [33, 'Branch Office - New York', ['SKU003' => 8, 'SKU009' => 3, 'SKU008' => 8]], [31, 'Corner Print Shop', ['SKU010' => 15]],
        [29, 'Riverside Office', ['SKU005' => 6, 'SKU003' => 5, 'SKU007' => 2]], [26, 'Branch Office - New York', ['SKU001' => 3, 'SKU006' => 1, 'SKU010' => 10]], [23, 'Riverside Office', ['SKU008' => 8, 'SKU003' => 6]],
        [21, 'Corner Print Shop', ['SKU010' => 18, 'SKU005' => 4]], [18, 'Branch Office - New York', ['SKU002' => 2, 'SKU003' => 7, 'SKU009' => 4]], [15, 'Riverside Office', ['SKU010' => 14, 'SKU008' => 7]],
        [13, 'Branch Office - New York', ['SKU001' => 2, 'SKU005' => 8, 'SKU003' => 5]], [10, 'Corner Print Shop', ['SKU010' => 16, 'SKU007' => 5]], [8, 'Riverside Office', ['SKU003' => 9, 'SKU008' => 9, 'SKU009' => 2]],
        [6, 'Branch Office - New York', ['SKU002' => 4, 'SKU010' => 12, 'SKU003' => 6]], [3, 'Branch Office - New York', ['SKU001' => 5, 'SKU003' => 10]], [1, 'Riverside Office', ['SKU010' => 15, 'SKU005' => 6, 'SKU008' => 6]],
    ];
    $bought = [[2, 'Bright Electronics', ['SKU003' => 20, 'SKU007' => 15]]];   // received this many days ago
    $back   = [4, 'Branch Office - New York', 'SKU003', 2, 'Too many sent'];

    // What there was at the start is what there is now, less what came and plus what went
    $stock = array_map(fn($item) => (int) $item['Stock'], $items);
    foreach ($sold as [, , $lines]) foreach ($lines as $sku => $n) $stock[$sku] += $n;
    foreach ($bought as [, , $lines]) foreach ($lines as $sku => $n) $stock[$sku] -= $n;
    $stock[$back[2]] -= $back[3];

    $log = $did = $orders = $orderLines = $exports = $exportLines = [];
    foreach ($items as $sku => $item) {
        $log[] = [100 * 24, [$sku, 'add', 'N/A', "Added item: {$item['Name']}, stock={$stock[$sku]}", $ago(100), $userID]];
    }
    $did[] = [100 * 24, ['people', 'Started this warehouse', $ago(100), $userID, $userName]];
    $lastTo = [];
    $steps  = [];   // in the order they happened, so each line of history adds up
    foreach ($sold as $one) $steps[] = [$one[0], 'out', $one];
    foreach ($bought as $one) $steps[] = [$one[0], 'in', $one];
    $steps[] = [$back[0], 'back', $back];
    usort($steps, fn($a, $b) => $b[0] <=> $a[0]);
    foreach ($steps as $i => [$days, $kind, $what]) {
        $hour = $i % 6;
        [$by, $byName] = $colleagues[$i % count($colleagues)];
        $when = $ago($days, $hour);
        $line = function ($sku, $type, $change, $text) use (&$stock, &$log, $days, $hour, $when, $by) {
            $was = $stock[$sku];
            $stock[$sku] += $change;
            $log[] = [$days * 24 + $hour, [$sku, $type, "Stock: $was", "Stock: {$stock[$sku]} ($text)", $when, $by]];
        };
        if ($kind === 'out') {
            [, $to, $lines] = $what;
            $id    = 'EXP_DEMO_' . randomCode();
            $units = array_sum($lines);
            $value = 0.0;
            foreach ($lines as $sku => $n) {
                $price  = (float) $items[$sku]['SalesPrice'];
                $value += $n * $price;
                $exportLines[] = [$id, $sku, $items[$sku]['Category'], $n, $price];
                $line($sku, 'export', -$n, "exported $n");
            }
            $exports[]   = [$id, $when, $to, $byName, $by, $GroupID, $units, round($value, 2), $contacts[$to]];
            $lastTo[$to] = $id;
            $did[]       = [$days * 24 + $hour, ['orders', "Sent $units units to $to ($id)", $when, $by, $byName]];
        } elseif ($kind === 'in') {
            [, $from, $lines] = $what;
            $id    = 'ORD_DEMO_' . randomCode();
            $total = 0.0;
            foreach ($lines as $sku => $n) {
                $cost   = (float) $items[$sku]['CostPrice'];
                $total += $n * $cost;
                $orderLines[] = [$id, $sku, $items[$sku]['Name'], $items[$sku]['Category'], '', $cost, $n, 10, 'In-Stock', $userID, $n];
                $line($sku, 'import', $n, "received $n");
            }
            $orders[] = [$id, $ago($days + 6), 'complete', $today(-$days), $when, round($total, 2), $userID, $contacts[$from]];
            $did[]    = [$days * 24 + $hour, ['orders', "Received order $id", $when, $by, $byName]];
        } else {
            [, $from, $sku, $n, $reason] = $what;
            $line($sku, 'return', $n, "$n came back from $from, " . lcfirst($reason));
            putRows($conn, 'Returns', 'GroupID, ExportOrderID, ContactID, SKU, Name, Quantity, State, Reason, UserID, CreatedAt',
                [[$GroupID, $lastTo[$from], $contacts[$from], $sku, $items[$sku]['Name'], $n, 'good', $reason, $by, $when]]);
            $did[] = [$days * 24 + $hour, ['orders', "$n units came back from $from ({$lastTo[$from]})", $when, $by, $byName]];
        }
    }

    // A delivery that should have been here, and one that is due next week
    foreach ([['Bright Electronics', 9, -2, [['SKU005', 40], ['SKU009', 15]]], ['Paper & Print Co.', 0, 7, [
        ['SKU011', 10, 'Printer Laser Color', 'Electronics', 'Color laser printer with WiFi', 449.99, 2], ['SKU012', 200, 'Paper Ream A4', 'Supplies', '500 sheets premium white paper', 9.99, 50],
        ['SKU013', 20, 'Toner Cartridge Set', 'Supplies', 'CMYK toner cartridge set', 189.99, 5]]]] as [$from, $placed, $due, $lines]) {
        $id    = 'ORD_DEMO_' . randomCode();
        $total = 0.0;
        foreach ($lines as $l) {
            $item = $items[$l[0]] ?? null;
            [$name, $category, $about, $cost, $low] = $item ? [$item['Name'], $item['Category'], '', (float) $item['CostPrice'], (int) $item['LowStockWarning']] : array_slice($l, 2);
            $total += $l[1] * $cost;
            $orderLines[] = [$id, $l[0], $name, $category, $about, $cost, $l[1], $low, 'Ordered', $userID, $l[1]];
        }
        $orders[] = [$id, $ago($placed), 'pending', $today($due), null, round($total, 2), $userID, $contacts[$from]];
        $did[]    = [$placed * 24, ['orders', "Placed order $id with $from for " . count($lines) . ' items', $ago($placed), $userID, $userName]];
    }

    $inTurn = function (array $rows) {
        usort($rows, fn($a, $b) => $b[0] <=> $a[0]);
        return array_column($rows, 1);
    };
    putRows($conn, 'Orders', 'OrderID, OrderDate, OrderStatus, ExpectedDeliveryDate, DateCompleted, TotalAmount, UserID, ContactID', $orders);
    putRows($conn, 'OrderItems', 'OrderID, SKU, Name, Category, Description, SalesPrice, Stock, LowStockWarning, Status, User_Id, Quantity', $orderLines);
    putRows($conn, 'ExportOrders', 'ExportOrderID, ExportDate, Destination, ExportedBy, UserID, GroupID, TotalItems, TotalValue, ContactID', $exports);
    putRows($conn, 'ExportOrderItems', 'ExportOrderID, SKU, Category, QuantityExported, Price', $exportLines);
    putRows($conn, 'inventory_log', 'SKU, ChangeType, OldValue, NewValue, CreatedAt, User_Id', $inTurn($log));
    putRows($conn, 'Activity', 'Kind, What, CreatedAt, UserID, UserName, GroupID', array_map(fn($row) => [...$row, $GroupID], $inTurn($did)));
    putRows($conn, 'RegularOrders', 'GroupID, Direction, ContactID, Items, Every, NextOn, UserID, CreatedAt', [[$GroupID, 'in', $contacts['Paper & Print Co.'],
        json_encode([['sku' => 'SKU010', 'qty' => 60]]), '1 month', localToday(), $userID, $ago(30)]]);
}
