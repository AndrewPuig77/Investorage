<?php
// What the last days looked like, and what to order before it runs out. Needs picking.php and sales.php.

// Items that will run out before a new delivery could come, the first to run out on top:
// [['SKU', 'Name', 'Stock', 'left' => days, 'wait' => days, 'order' => how many, 'SupplierID', 'Supplier']]. Leaves out what is on its way.
function runningOut($conn, $GroupID, $most = 200) {
    $rows = pickRows($conn, "
        SELECT i.SKU, i.Name, i.Stock, i.LowStockWarning, i.SupplierID, c.Name AS Supplier, t.units / LEAST(" . SPEED_DAYS . ", GREATEST(14, t.days)) AS perDay
        FROM (SELECT oi.SKU, SUM(oi.QuantityExported) AS units, DATEDIFF(NOW(), MIN(o.ExportDate)) AS days FROM ExportOrders o INNER JOIN ExportOrderItems oi ON oi.ExportOrderID = o.ExportOrderID
              WHERE o.GroupID = ? AND o.ExportDate > NOW() - INTERVAL " . SPEED_DAYS . " DAY GROUP BY oi.SKU) t
        INNER JOIN Inventory i ON i.SKU = t.SKU AND i.GroupID = ? LEFT JOIN Contacts c ON c.ContactID = i.SupplierID
        WHERE NOT EXISTS (SELECT 1 FROM OrderItems oi INNER JOIN Orders o ON o.OrderID = oi.OrderID AND o.OrderStatus = 'pending' INNER JOIN RoleAccess r ON r.UserID = o.UserID WHERE oi.SKU = i.SKU AND r.GroupID = i.GroupID)
          AND i.Stock / (t.units / LEAST(" . SPEED_DAYS . ", GREATEST(14, t.days))) < 60
        ORDER BY i.Stock / t.units * LEAST(" . SPEED_DAYS . ", GREATEST(14, t.days)), i.Name LIMIT 2000", "ii", $GroupID, $GroupID);
    $waits = deliveryDays($conn, array_column($rows, 'SupplierID'));
    $list  = [];
    foreach ($rows as $row) {
        $left = (int) floor($row['Stock'] / $row['perDay']);
        $wait = $waits[$row['SupplierID']] ?? USUAL_WAIT;
        if ($left > $wait) continue;
        $list[] = $row + ['left' => $left, 'wait' => $wait, 'order' => min(1000000, max(1, (int) ceil($row['perDay'] * ($wait + 30)) + $row['LowStockWarning'] - $row['Stock']))];   // enough for a month, like Reorder
        if (count($list) >= $most) break;
    }
    return $list;
}

// The numbers of some days, from $ago days ago and $days long
function periodNumbers($conn, $GroupID, $ago, $days) {
    $when = fn($column) => "$column > NOW() - INTERVAL " . (int) $ago . " DAY AND $column <= NOW() - INTERVAL " . ((int) $ago - (int) $days) . " DAY";
    $sent = pickRows($conn, "SELECT COUNT(*) AS n, COALESCE(SUM(TotalItems), 0) AS units, COALESCE(SUM(TotalValue), 0) AS value FROM ExportOrders WHERE GroupID = ? AND " . $when('ExportDate'), "i", $GroupID)[0];
    $came = pickRows($conn, "SELECT COUNT(*) AS n, COALESCE(SUM(o.TotalAmount), 0) AS value FROM Orders o INNER JOIN RoleAccess r ON r.UserID = o.UserID WHERE r.GroupID = ? AND o.OrderStatus = 'complete' AND " . $when('o.DateCompleted'), "i", $GroupID)[0];
    $back = pickRows($conn, "SELECT COALESCE(SUM(Quantity), 0) AS units, COALESCE(SUM(IF(State = 'damaged', Quantity, 0)), 0) AS bad FROM Returns WHERE GroupID = ? AND " . $when('CreatedAt'), "i", $GroupID)[0];
    return ['orders' => (int) $sent['n'], 'units' => (int) $sent['units'], 'value' => (float) $sent['value'], 'deliveries' => (int) $came['n'], 'spent' => (float) $came['value'], 'returned' => (int) $back['units'], 'damaged' => (int) $back['bad']];
}

// What went out most in the last days, by units
function topSellers($conn, $GroupID, $days, $most = 5) {
    return pickRows($conn, "SELECT x.SKU, COALESCE(MAX(i.Name), x.SKU) AS Name, SUM(x.QuantityExported) AS units FROM ExportOrders e INNER JOIN ExportOrderItems x ON x.ExportOrderID = e.ExportOrderID
        LEFT JOIN Inventory i ON i.SKU = x.SKU AND i.GroupID = e.GroupID WHERE e.GroupID = ? AND e.ExportDate > NOW() - INTERVAL " . (int) $days . " DAY GROUP BY x.SKU ORDER BY units DESC, Name LIMIT " . (int) $most, "i", $GroupID);
}

// The most money in items that didn't go out in 90 days, though they were here all that time
function notMoving($conn, $GroupID, $most = 5) {
    return pickRows($conn, "SELECT i.SKU, i.Name, i.Stock, i.Stock * i.SalesPrice AS value FROM Inventory i WHERE i.GroupID = ? AND i.Stock > 0 AND i.SalesPrice > 0
          AND NOT EXISTS (SELECT 1 FROM ExportOrderItems x INNER JOIN ExportOrders e ON e.ExportOrderID = x.ExportOrderID WHERE x.SKU = i.SKU AND e.GroupID = i.GroupID AND e.ExportDate > NOW() - INTERVAL " . SPEED_DAYS . " DAY)
          AND NOT EXISTS (SELECT 1 FROM inventory_log l INNER JOIN RoleAccess r ON r.UserID = l.User_Id WHERE l.SKU = i.SKU AND r.GroupID = i.GroupID AND l.ChangeType IN ('add', 'import', 'stockImport') AND l.CreatedAt > NOW() - INTERVAL " . SPEED_DAYS . " DAY)
        ORDER BY i.Stock * i.SalesPrice DESC, i.InventoryID LIMIT " . (int) $most, "i", $GroupID);
}
