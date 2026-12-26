<?php
// The work on the floor: orders to collect, deliveries to check in and counts, and who does each of them.
// Needs picking.php.

const JOB_TABLES = ['pick' => ['PickLists', 'PickID'], 'delivery' => ['Orders', 'OrderID'], 'count' => ['StockCounts', 'CountID']];

// Everything open: [['kind', 'id', 'title', 'text', 'href', 'button', 'who' => UserID or 0, 'whoName', 'late']].
// Of the deliveries only those that are due by tomorrow, late, or given to someone.
function floorJobs($conn, $GroupID, $most = 100) {
    $jobs  = [];
    $units = fn($n) => number_format((int) $n) . ((int) $n === 1 ? ' unit' : ' units');
    $items = fn($n) => number_format((int) $n) . ((int) $n === 1 ? ' item' : ' items');
    foreach (openPicks($conn, $GroupID, $most) as $pick) {
        $jobs[] = ['kind' => 'pick', 'id' => $pick['PickID'], 'title' => 'Collect for ' . $pick['Destination'], 'text' => $items($pick['Items']) . ', ' . $units($pick['Units']) . ($pick['Taken'] > 0 ? ', ' . number_format($pick['Taken']) . ' collected so far' : ''),
            'href' => 'pickList.php?id=' . $pick['PickID'], 'button' => $pick['Taken'] > 0 ? 'Carry on' : 'Start', 'who' => (int) $pick['AssignedTo'], 'whoName' => $pick['WhoName'], 'late' => false];
    }
    $today = localToday();
    foreach (pickRows($conn, "
        SELECT o.OrderID, o.ExpectedDeliveryDate, o.AssignedTo, w.userName AS WhoName, c.Name AS Supplier, (SELECT COUNT(*) FROM OrderItems i WHERE i.OrderID = o.OrderID) AS items, (SELECT COALESCE(SUM(i.Quantity), 0) FROM OrderItems i WHERE i.OrderID = o.OrderID) AS units
        FROM Orders o INNER JOIN RoleAccess r ON r.UserID = o.UserID LEFT JOIN Contacts c ON c.ContactID = o.ContactID LEFT JOIN RoleAccess w ON w.UserID = o.AssignedTo AND w.GroupID = r.GroupID
        WHERE r.GroupID = ? AND o.OrderStatus = 'pending' AND (o.ExpectedDeliveryDate < ? + INTERVAL 2 DAY OR w.UserID IS NOT NULL)
        ORDER BY o.ExpectedDeliveryDate IS NULL, o.ExpectedDeliveryDate, o.OrderID LIMIT " . (int) $most, "is", $GroupID, $today) as $order) {
        $due  = substr((string) $order['ExpectedDeliveryDate'], 0, 10);
        $days = $due === '' ? null : (int) (new DateTime($today))->diff(new DateTime($due))->format('%r%a');
        $jobs[] = ['kind' => 'delivery', 'id' => $order['OrderID'], 'title' => 'Check in a delivery' . ($order['Supplier'] !== null ? ' from ' . $order['Supplier'] : ''),
            'text' => $items($order['items']) . ', ' . $units($order['units']) . match (true) { $days === null => '', $days < -1 => ', ' . -$days . ' days late', $days === -1 => ', 1 day late', $days === 0 => ', due today', $days === 1 => ', due tomorrow', default => ', due ' . date('M j', strtotime($due)) },
            'href' => 'receiveOrder.php?' . http_build_query(['orderID' => $order['OrderID']]), 'button' => 'Check it in', 'who' => $order['WhoName'] === null ? 0 : (int) $order['AssignedTo'], 'whoName' => $order['WhoName'], 'late' => $days !== null && $days < 0];
    }
    foreach (pickRows($conn, "SELECT c.CountID, c.Name, c.AssignedTo, w.userName AS WhoName, COUNT(*) AS places, COUNT(l.Counted) AS counted FROM StockCounts c INNER JOIN CountLines l ON l.CountID = c.CountID
        LEFT JOIN RoleAccess w ON w.UserID = c.AssignedTo AND w.GroupID = c.GroupID WHERE c.GroupID = ? GROUP BY c.CountID, c.Name, c.AssignedTo, w.userName ORDER BY c.CountID LIMIT " . (int) $most, "i", $GroupID) as $count) {
        $ready = $count['counted'] === $count['places'];
        $jobs[] = ['kind' => 'count', 'id' => $count['CountID'], 'title' => 'Count: ' . $count['Name'], 'text' => $ready ? 'All counted. A manager checks the differences.' : number_format($count['counted']) . ' of ' . number_format($count['places']) . ' counted',
            'href' => 'stockCount.php?id=' . $count['CountID'], 'button' => $ready ? 'Check it' : ($count['counted'] ? 'Carry on' : 'Start'), 'who' => $count['WhoName'] === null ? 0 : (int) $count['AssignedTo'], 'whoName' => $count['WhoName'], 'late' => false];
    }
    return $jobs;
}

// The people who can be given a job
function floorPeople($conn, $GroupID) {
    return array_column(pickRows($conn, "SELECT UserID, userName FROM RoleAccess WHERE GroupID = ? AND Role IN ('" . implode("', '", ABILITIES['stock']) . "') ORDER BY userName, UserID LIMIT 200", "i", $GroupID), 'userName', 'UserID');
}

// Is the regular count due? Returns the settings with 'due' and, in words, 'name'; null while it is switched off.
const COUNT_EVERY = [1 => ['Every day', "Today's count"], 7 => ['Every week', "This week's count"], 30 => ['Every month', "This month's count"], 0 => ['Never', '']];
function regularCount($conn, $GroupID) {
    $set = pickRows($conn, "SELECT CountEvery, CountItems, CountNextOn FROM WarehouseGroups WHERE GroupID = ?", "i", $GroupID)[0] ?? null;
    if (!$set || !isset(COUNT_EVERY[$set['CountEvery']]) || !$set['CountEvery']) {
        return null;
    }
    return ['every' => (int) $set['CountEvery'], 'items' => (int) $set['CountItems'], 'next' => $set['CountNextOn'], 'name' => COUNT_EVERY[$set['CountEvery']][1],
        'due' => ($set['CountNextOn'] === null || $set['CountNextOn'] <= localToday()) && (bool) pickRows($conn, "SELECT 1 FROM Inventory WHERE GroupID = ? LIMIT 1", "i", $GroupID)];
}

// Items with stock that isn't on a shelf, the newest first
function looseItems($conn, $GroupID, $most, $skip = 0) {
    return pickRows($conn, "SELECT i.InventoryID, i.SKU, i.Name, i.Category, i.Stock - COALESCE((SELECT SUM(ss.Quantity) FROM SpotStock ss WHERE ss.InventoryID = i.InventoryID), 0) AS units
        FROM Inventory i FORCE INDEX (idx_group) WHERE i.GroupID = ? HAVING units > 0 ORDER BY i.InventoryID DESC LIMIT " . (int) $most . " OFFSET " . (int) $skip, "i", $GroupID);
}
