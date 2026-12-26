<?php
// Placing or sending the same again, by hand or on a schedule that waits for a yes. Needs picking.php.

const REGULAR_EVERY = ['7 day' => 'Every week', '14 day' => 'Every 2 weeks', '28 day' => 'Every 4 weeks', '1 month' => 'Every month', '3 month' => 'Every 3 months'];
const REGULAR_NEEDS = ['in' => 'orders', 'out' => 'send'];   // who may do these

// The lines of an order that was placed (in) or sent (out): [['sku', 'name', 'qty', 'cost', 'category']], or null when it isn't yours
function orderToRepeat($conn, $GroupID, $way, $orderID) {
    if ($way === 'in') {
        $order = findAccessibleOrder($conn, $orderID);
        $order = $order ? ['ContactID' => $order['ContactID'], 'Name' => $order['Supplier'] ?? ''] : null;
        $lines = $order ? pickRows($conn, "SELECT SKU AS sku, Name AS name, SUM(COALESCE(Quantity, Stock)) AS qty, MAX(SalesPrice) AS cost, MAX(Category) AS category FROM OrderItems WHERE OrderID = ? GROUP BY SKU, Name ORDER BY MIN(id)", "s", $orderID) : [];
    } else {
        $order = pickRows($conn, "SELECT ContactID, Destination AS Name FROM ExportOrders WHERE ExportOrderID = ? AND GroupID = ?", "si", $orderID, $GroupID)[0] ?? null;
        $lines = $order ? pickRows($conn, "SELECT x.SKU AS sku, COALESCE(MAX(i.Name), x.SKU) AS name, SUM(x.QuantityExported) AS qty, NULL AS cost, NULL AS category FROM ExportOrderItems x LEFT JOIN Inventory i ON i.SKU = x.SKU AND i.GroupID = ? WHERE x.ExportOrderID = ? GROUP BY x.SKU ORDER BY MIN(x.id)", "is", $GroupID, $orderID) : [];
    }
    return $order ? ['contact' => $order['ContactID'] ? (int) $order['ContactID'] : null, 'name' => $order['Name'], 'lines' => array_values(array_filter($lines, fn($line) => $line['qty'] > 0))] : null;
}

function regularOrder($conn, $GroupID, $id, $lock = false) {
    $row = pickRows($conn, "SELECT r.*, c.Name AS Contact FROM RegularOrders r LEFT JOIN Contacts c ON c.ContactID = r.ContactID WHERE r.RegularID = ? AND r.GroupID = ?" . ($lock ? ' FOR UPDATE' : ''), "ii", (int) $id, $GroupID)[0] ?? null;
    return $row ? ['id' => (int) $row['RegularID'], 'way' => $row['Direction'], 'contact' => $row['ContactID'], 'name' => $row['Contact'] ?? $row['Destination'], 'lines' => json_decode($row['Items'], true) ?: [], 'every' => $row['Every'], 'next' => $row['NextOn']] : null;
}

// What an order form starts with, from ?again= (an order), ?regular= or ?add[SKU]=how many. ['lines', 'name', 'contact', 'regular'] or null.
function startWith($conn, $GroupID, $way) {
    $start = null;
    if (is_string($_GET['again'] ?? null)) {
        $start = orderToRepeat($conn, $GroupID, $way, $_GET['again']);
    } elseif (is_string($_GET['regular'] ?? null)) {
        $start = regularOrder($conn, $GroupID, $_GET['regular']);
        $start = $start && $start['way'] === $way ? $start + ['regular' => $start['id']] : null;
    } elseif (is_array($_GET['add'] ?? null)) {
        $start = ['name' => '', 'contact' => null, 'lines' => []];
        foreach (array_slice($_GET['add'], 0, 500, true) as $sku => $qty) {
            if (is_string($qty) && ctype_digit($qty) && (int) $qty > 0) $start['lines'][] = ['sku' => (string) $sku, 'name' => (string) $sku, 'qty' => min(1000000, (int) $qty), 'cost' => null, 'category' => null];
        }
    }
    if (!$start || !$start['lines']) {
        return null;
    }
    $start['lines'] = linesNow($conn, $GroupID, $start['lines']);
    if (isset($_GET['add'])) $start['lines'] = array_values(array_filter($start['lines'], fn($line) => !$line['isNew']));
    return $start['lines'] ? $start : null;
}

// Those lines with each item's name, stock and last cost as they are now. What isn't in the inventory is new.
function linesNow($conn, $GroupID, array $lines) {
    $skus = array_map(fn($line) => (string) $line['sku'], $lines);
    $now  = [];
    foreach (pickRows($conn, "SELECT InventoryID, SKU, Name, Stock, (SELECT oi.SalesPrice FROM OrderItems oi INNER JOIN Orders o ON o.OrderID = oi.OrderID INNER JOIN RoleAccess r ON r.UserID = o.UserID WHERE oi.SKU = Inventory.SKU AND r.GroupID = Inventory.GroupID ORDER BY oi.id DESC LIMIT 1) AS Cost
        FROM Inventory WHERE GroupID = ? AND SKU IN (" . implode(',', array_fill(0, count($skus), '?')) . ")", 'i' . str_repeat('s', count($skus)), $GroupID, ...$skus) as $row) $now[mb_strtolower($row['SKU'])] = $row;
    foreach ($lines as &$line) {
        $item = $now[mb_strtolower($line['sku'])] ?? null;
        $line = ['id' => $item ? (int) $item['InventoryID'] : null, 'sku' => $item['SKU'] ?? (string) $line['sku'], 'name' => $item['Name'] ?? ($line['name'] ?? $line['sku']), 'stock' => (int) ($item['Stock'] ?? 0), 'qty' => (int) $line['qty'],
            'cost' => $line['cost'] ?? $item['Cost'] ?? null, 'category' => $line['category'] ?? '', 'isNew' => !$item];
    }
    unset($line);
    return $lines;
}

// The date after $date
function nextRegular($date, $every) {
    [$n, $unit] = explode(' ', $every);
    if ($unit === 'day') {
        return date('Y-m-d', strtotime("$date +$n days"));
    }
    $first = strtotime(date('Y-m-01', strtotime($date)) . " +$n months");   // the 31st becomes the last day of a shorter month
    return date('Y-m-', $first) . sprintf('%02d', min((int) date('j', strtotime($date)), (int) date('t', $first)));
}

// It was placed, or is skipped this time: on to the next date after today
function regularDone($conn, $GroupID, $id) {
    $regular = regularOrder($conn, $GroupID, $id);
    if (!$regular) {
        return null;
    }
    $next = $regular['next'];
    do {
        $next = nextRegular($next, $regular['every']);
    } while ($next <= localToday());
    $stmt = $conn->prepare("UPDATE RegularOrders SET NextOn = ? WHERE RegularID = ? AND GroupID = ? AND NextOn = ?");   // only once when two do it together
    $stmt->bind_param("siis", $next, $regular['id'], $GroupID, $regular['next']);
    $stmt->execute();
    return $next;
}

// Those whose day has come and that this person may do
function regularDue($conn, $GroupID, $most = 5) {
    $ways = array_keys(array_filter(REGULAR_NEEDS, fn($need) => can($need)));
    return !$ways ? [] : pickRows($conn, "SELECT r.RegularID, r.Direction, r.NextOn, COALESCE(c.Name, r.Destination) AS Name FROM RegularOrders r LEFT JOIN Contacts c ON c.ContactID = r.ContactID
        WHERE r.GroupID = ? AND r.NextOn <= ? AND r.Direction IN ('" . implode("','", $ways) . "') ORDER BY r.NextOn, r.RegularID LIMIT " . (int) $most, "is", $GroupID, localToday());
}
const REGULAR_PAGE = ['in' => 'newOrder.php', 'out' => 'warehouseExport.php'];

// "Pen is already on its way: 10 in ORD1, due Jan 2." when an order that hasn't come has some of the same items, or ''
function alreadyComing($conn, $GroupID, array $skus) {
    $skus = array_values(array_map('strval', $skus));
    if (!$skus) return '';
    $rows = pickRows($conn, "SELECT oi.Name, oi.Quantity, o.OrderID, o.ExpectedDeliveryDate FROM Orders o INNER JOIN RoleAccess r ON r.UserID = o.UserID INNER JOIN OrderItems oi ON oi.OrderID = o.OrderID
        WHERE r.GroupID = ? AND o.OrderStatus = 'pending' AND oi.Quantity > 0 AND oi.SKU IN (" . implode(',', array_fill(0, count($skus), '?')) . ") ORDER BY o.OrderDate DESC, oi.id LIMIT 50", 'i' . str_repeat('s', count($skus)), $GroupID, ...$skus);
    return alreadyText(array_map(fn($row) => number_format($row['Quantity']) . " {$row['Name']} in order {$row['OrderID']}" . ($row['ExpectedDeliveryDate'] ? ', due ' . date('M j', strtotime($row['ExpectedDeliveryDate'])) : ''), $rows), 'Already on the way');
}

// The same for what was sent to a place today, or waits on a pick list for it
function alreadySent($conn, $GroupID, $place, array $skus) {
    $skus  = array_values(array_map('strval', $skus));
    if (!$skus || $place === '') return '';
    $marks = implode(',', array_fill(0, count($skus), '?'));
    $types = 'is' . str_repeat('s', count($skus));
    $rows  = pickRows($conn, "SELECT p.Name, p.Quantity, l.PickID AS ID, 0 AS Sent FROM PickLists l INNER JOIN PickItems p ON p.PickID = l.PickID WHERE l.GroupID = ? AND l.Destination = ? AND p.SKU IN ($marks)
        UNION ALL SELECT COALESCE(i.Name, x.SKU), x.QuantityExported, e.ExportOrderID, 1 FROM ExportOrders e INNER JOIN ExportOrderItems x ON x.ExportOrderID = e.ExportOrderID LEFT JOIN Inventory i ON i.SKU = x.SKU AND i.GroupID = e.GroupID
        WHERE e.GroupID = ? AND e.Destination = ? AND x.SKU IN ($marks) AND e.ExportDate > NOW() - INTERVAL 1 DAY LIMIT 50", $types . $types, $GroupID, $place, ...$skus, ...[$GroupID, $place, ...$skus]);
    return alreadyText(array_map(fn($row) => number_format($row['Quantity']) . " {$row['Name']} " . ($row['Sent'] ? 'sent in the last day' : 'on a pick list'), $rows), "Already going to $place");
}
function alreadyText(array $lines, $title) {
    return $lines ? "$title:\n" . implode("\n", array_slice($lines, 0, 5)) . (count($lines) > 5 ? "\nand " . (count($lines) - 5) . (count($lines) >= 50 ? ' or more' : '') . ' others' : '') : '';
}
