<?php
// The numbers behind the reports page and its PDF. Needs picking.php and history.php.

const REPORT_PERIODS = ['today' => ['Today', 0], '7days' => ['7 days', 6], '30days' => ['30 days', 29], '90days' => ['90 days', 89], 'year' => ['12 months', 364], 'all' => ['All time', null]];

// The period asked for: ['key', 'from' and 'to' as days or null, 'label']. Two real dates beat ?filter=.
function reportPeriod(array $asked) {
    $day = fn($key) => is_string($asked[$key] ?? null) && preg_match('/^(\d{4})-(\d\d)-(\d\d)$/', $asked[$key], $m) && $m[1] >= 1000 && checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? $asked[$key] : null;
    [$from, $to] = [$day('date_from'), $day('date_to')];
    $key = is_string($asked['filter'] ?? null) && isset(REPORT_PERIODS[$asked['filter']]) ? $asked['filter'] : '30days';
    if ($from && $to) {
        [$key, $from, $to] = ['custom', min($from, $to), max($from, $to)];
    } else {
        $back = REPORT_PERIODS[$key][1];
        $to   = $back === null ? null : localToday();
        $from = $back === null ? null : date('Y-m-d', strtotime("$to -$back days"));
    }
    $say = fn($date) => date('M j, Y', strtotime($date));
    return ['key' => $key, 'from' => $from, 'to' => $to, 'label' => $from === null ? 'All time' : ($from === $to ? $say($from) : $say($from) . ' to ' . $say($to))];
}

function reportNow($conn, $GroupID) {
    return pickRows($conn, "SELECT COUNT(*) AS items, COALESCE(SUM(Stock), 0) AS units, COALESCE(SUM(Stock * SalesPrice), 0) AS value, COALESCE(SUM(Stock <= LowStockWarning), 0) AS low FROM Inventory WHERE GroupID = ?", "i", $GroupID)[0];
}

// What came in, went out and came back: ['in' => ['n', 'units', 'value'], 'out' => [...], 'back' => [...]]
function reportFlow($conn, $GroupID, array $period) {
    $when   = fn($column) => $period['from'] === null ? '' : " AND $column >= ? AND $column < ?";
    $types  = 'i' . ($period['from'] === null ? '' : 'ss');
    $values = [$GroupID, ...($period['from'] === null ? [] : [dayStart($period['from']), dayStart($period['to'], 1)])];
    $read   = fn($sql) => pickRows($conn, $sql, $types, ...$values)[0];
    return [
        'in'   => $read("SELECT COUNT(DISTINCT o.OrderID) AS n, COALESCE(SUM(oi.Quantity), 0) AS units, COALESCE(SUM(oi.SalesPrice * oi.Quantity), 0) AS value FROM Orders o INNER JOIN RoleAccess r ON r.UserID = o.UserID
            LEFT JOIN OrderItems oi ON oi.OrderID = o.OrderID WHERE r.GroupID = ? AND o.OrderStatus = 'complete'" . $when('o.DateCompleted')),
        'out'  => $read("SELECT COUNT(*) AS n, COALESCE(SUM(TotalItems), 0) AS units, COALESCE(SUM(TotalValue), 0) AS value FROM ExportOrders WHERE GroupID = ?" . $when('ExportDate')),
        'back' => $read("SELECT COUNT(*) AS n, COALESCE(SUM(Quantity), 0) AS units, COALESCE(SUM(IF(State = 'damaged', Quantity, 0)), 0) AS bad FROM Returns WHERE GroupID = ?" . $when('CreatedAt')),
    ];
}

function reportChanges($conn, $GroupID, array $period, $most) {
    $all = $period['from'] === null;
    return pickRows($conn, "SELECT l.SKU, l.ChangeType, l.OldValue, l.NewValue, l.CreatedAt, r.userName, i.Name FROM inventory_log l INNER JOIN RoleAccess r ON r.UserID = l.User_Id LEFT JOIN Inventory i ON i.SKU = l.SKU AND i.GroupID = r.GroupID
        WHERE r.GroupID = ?" . ($all ? '' : ' AND l.CreatedAt >= ? AND l.CreatedAt < ?') . " ORDER BY l.LogID DESC LIMIT " . (int) $most, $all ? 'i' : 'iss', $GroupID, ...($all ? [] : [dayStart($period['from']), dayStart($period['to'], 1)]));
}
