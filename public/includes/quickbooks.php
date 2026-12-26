<?php
// Files QuickBooks Online can import: what was sent as invoices, and what was received as bills.
// It takes at most 100 of them and 1,000 rows in one file, so a busy period comes in parts.

require_once __DIR__ . '/csv.php';

const QB_ORDERS = 100;
const QB_ROWS   = 1000;

function qbRows($conn, $sql, $types, array $values) {
    $stmt = $conn->prepare($sql);
    $stmt->bind_param($types, ...$values);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $rows;
}

// What there is between two days: [number => how many rows], oldest first
function qbList($conn, $GroupID, $kind, $from, $to) {
    $sql = $kind === 'invoices'
        ? "SELECT e.ExportOrderID AS id, (SELECT COUNT(*) FROM ExportOrderItems x WHERE x.ExportOrderID = e.ExportOrderID) AS n FROM ExportOrders e
           WHERE e.GroupID = ? AND e.ExportDate >= ? AND e.ExportDate < ? HAVING n > 0 ORDER BY e.ExportDate, e.ExportOrderID"
        : "SELECT o.OrderID AS id, 1 AS n FROM Orders o INNER JOIN RoleAccess r ON r.UserID = o.UserID
           WHERE r.GroupID = ? AND o.OrderStatus = 'complete' AND o.TotalAmount > 0 AND o.DateCompleted >= ? AND o.DateCompleted < ? ORDER BY o.DateCompleted, o.OrderID";
    return array_column(qbRows($conn, $sql, "iss", [$GroupID, dayStart($from), dayStart($to, 1)]), 'n', 'id');
}

// The list cut into files QuickBooks accepts: [[number, ...], ...]
function qbParts(array $list) {
    $parts = [];
    $rows  = PHP_INT_MAX;
    foreach ($list as $id => $n) {
        if ($rows + $n > QB_ROWS || count(end($parts) ?: []) >= QB_ORDERS) {
            $parts[] = [];
            $rows = 0;
        }
        $parts[array_key_last($parts)][] = (string) $id;
        $rows += $n;
    }
    return $parts;
}

// Sends one part as a file. $options: 'date' is a PHP date format, 'days' until it is due, 'account' for bills.
function qbDownload($conn, $GroupID, $kind, array $ids, array $options) {
    $marks = implode(',', array_fill(0, count($ids), '?'));
    $types = 'i' . str_repeat('s', count($ids));
    $day   = fn($date, $plus = 0) => date($options['date'], strtotime(timeHere($date, 'Y-m-d') . " +$plus days"));
    $out   = fopen('php://output', 'w');
    if ($kind === 'invoices') {
        putRow($out, ['Invoice number', 'Customer', 'Invoice date', 'Due date', 'Item', 'Item description', 'Item quantity', 'Item rate', 'Item amount']);
        // Before the price was kept with what was sent, today's price is the best there is
        foreach (qbRows($conn, "SELECT e.ExportOrderID, e.Destination, e.ExportDate, x.SKU, i.Name, x.QuantityExported, COALESCE(x.Price, i.SalesPrice, 0) AS Price
            FROM ExportOrders e INNER JOIN ExportOrderItems x ON x.ExportOrderID = e.ExportOrderID LEFT JOIN Inventory i ON i.SKU = x.SKU AND i.GroupID = e.GroupID
            WHERE e.GroupID = ? AND e.ExportOrderID IN ($marks) ORDER BY e.ExportDate, e.ExportOrderID, x.id", $types, [$GroupID, ...$ids]) as $row) {
            putRow($out, [$row['ExportOrderID'], $row['Destination'], $day($row['ExportDate']), $day($row['ExportDate'], $options['days']), $row['SKU'], $row['Name'] ?? $row['SKU'],
                $row['QuantityExported'], $row['Price'], number_format($row['QuantityExported'] * $row['Price'], 2, '.', '')]);
        }
        return;
    }
    putRow($out, ['Bill no', 'Supplier', 'Bill date', 'Due date', 'Account', 'Line description', 'Line amount']);
    foreach (qbRows($conn, "SELECT o.OrderID, o.DateCompleted, o.TotalAmount, c.Name FROM Orders o INNER JOIN RoleAccess r ON r.UserID = o.UserID LEFT JOIN Contacts c ON c.ContactID = o.ContactID
        WHERE r.GroupID = ? AND o.OrderID IN ($marks) ORDER BY o.DateCompleted, o.OrderID", $types, [$GroupID, ...$ids]) as $row) {
        putRow($out, [$row['OrderID'], $row['Name'] ?? 'Unknown supplier', $day($row['DateCompleted']), $day($row['DateCompleted'], $options['days']), $options['account'], "Order {$row['OrderID']}", $row['TotalAmount']]);
    }
}
