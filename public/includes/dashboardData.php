<?php
// Everything the dashboard shows. Sets $next and $jobs (what to do), $racks, $totals, $figures, $categories and $changes.
if (!isset($conn, $_SESSION['GroupID'])) {
    exit();   // only for activeHome.php
}
$GroupID = (int) $_SESSION['GroupID'];
$isAdmin = strtolower($_SESSION['Role'] ?? '') === 'admin';

$fetch = function ($sql) use ($conn, $GroupID) {
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $GroupID);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $rows;
};
$units = fn($n) => number_format($n) . ((int) $n === 1 ? ' unit' : ' units');
// "30 Desk Lamp, 2 Chair and 4 more"
$listed = function (array $names, $total) {
    $rest = $total - 3;
    return implode(', ', array_slice($names, 0, 3)) . ($rest > 0 ? ' and ' . number_format($rest) . ' more' : '');
};

$totals = $fetch("SELECT COUNT(*) AS products, COALESCE(SUM(Stock), 0) AS units, COALESCE(SUM(Stock * SalesPrice), 0) AS value FROM Inventory WHERE GroupID = ?")[0];

// Racks, seen from the front: top shelf first
$rackRows = $fetch("SELECT a.AreaID, a.Name, a.Kind, a.Bays, a.Shelves, b.Name AS Building FROM Areas a INNER JOIN Buildings b ON b.BuildingID = a.BuildingID WHERE a.GroupID = ? ORDER BY b.BuildingID, LENGTH(a.ShortCode), a.ShortCode");
$hasMap   = (bool) $rackRows;
$rackRows = array_values(array_filter($rackRows, fn($area) => $area['Kind'] === 'rack'));
$rackCount = count($rackRows);
$severalBuildings = count(array_unique(array_column($rackRows, 'Building'))) > 1;
$rackRows  = array_slice($rackRows, 0, 4);   // the rest are on the map
$racks = [];
if ($rackCount) {
    $cells = [];
    foreach ($fetch("
        SELECT s.AreaID, s.Bay, s.Shelf, SUM(ss.Quantity) AS units, MAX(i.Stock <= i.LowStockWarning) AS low
        FROM Spots s
        INNER JOIN SpotStock ss ON ss.SpotID = s.SpotID
        INNER JOIN Inventory i ON i.InventoryID = ss.InventoryID
        WHERE s.GroupID = ? AND s.AreaID IN (" . implode(',', array_map('intval', array_column($rackRows, 'AreaID'))) . ")
        GROUP BY s.AreaID, s.Bay, s.Shelf
    ") as $row) {
        // How tall the box is drawn: any stock shows, and 86 or more fills the shelf
        $cells[$row['AreaID']][$row['Shelf']][$row['Bay']] = [min(100, 40 + (int) ($row['units'] * .7)), (bool) $row['low']];
    }
    foreach ($rackRows as $row) {
        $rack = ['id' => $row['AreaID'], 'name' => $row['Name'] . ($severalBuildings ? ', ' . $row['Building'] : ''), 'bays' => max(1, (int) $row['Bays']), 'shelves' => max(1, (int) $row['Shelves']), 'cells' => []];
        for ($shelf = $rack['shelves']; $shelf >= 1; $shelf--) {
            for ($bay = 1; $bay <= $rack['bays']; $bay++) {
                $rack['cells'][] = $cells[$row['AreaID']][$shelf][$bay] ?? [0, false];
            }
        }
        $rack['used'] = count(array_filter($rack['cells'], fn($cell) => $cell[0] > 0));
        $rack['big']  = $rack['bays'] > 16 || $rack['shelves'] > 12;   // too many shelves to draw this small
        $racks[] = $rack;
    }
}

// Jobs, most pressing first: a delivery that is here or late, stock on the floor, reorders, then what is coming
$jobs = [];
$today = new DateTime(localToday());
$later = [];
$orders = $fetch("
    SELECT o.OrderID, o.UserID, o.ExpectedDeliveryDate, o.TotalAmount, COUNT(oi.id) AS items, COALESCE(SUM(oi.Quantity), 0) AS units
    FROM Orders o
    INNER JOIN RoleAccess r ON o.UserID = r.UserID
    LEFT JOIN OrderItems oi ON oi.OrderID = o.OrderID
    WHERE r.GroupID = ? AND o.OrderStatus = 'pending'
    GROUP BY o.OrderID, o.UserID, o.ExpectedDeliveryDate, o.TotalAmount
    ORDER BY o.ExpectedDeliveryDate IS NULL, o.ExpectedDeliveryDate
");
$incoming = array_sum(array_column($orders, 'TotalAmount'));
foreach (array_slice($orders, 0, 3) as $order) {
    $days = $order['ExpectedDeliveryDate'] ? (int) $today->diff((new DateTime($order['ExpectedDeliveryDate']))->setTime(0, 0))->format('%r%a') : null;
    $due  = match (true) {
        $days === null => 'with no date yet',
        $days < 0      => 'expected ' . date('M j', strtotime($order['ExpectedDeliveryDate'])),
        $days === 0    => 'due today',
        $days === 1    => 'due tomorrow',
        default        => "due in $days days",
    };
    $canOpen = $isAdmin || (int) $order['UserID'] === (int) $_SESSION['userID'];   // staff only open their own orders
    $job = [
        'title'  => 'Check a delivery',
        'text'   => $order['items'] . ((int) $order['items'] === 1 ? ' item, ' : ' items, ') . $units($order['units']) . ' ' . $due,
        'href'   => $canOpen ? 'receiveOrder.php?orderID=' . urlencode($order['OrderID']) : 'orderManagement.php',
        'button' => $canOpen ? 'Check it in' : 'See orders',
        'object' => 'box',
    ];
    if ($days !== null && $days <= 0) {
        $jobs[] = $job;
    } else {
        $later[] = $job;
    }
}

// Stock with no spot yet, the newest first like on the map. Without a map nothing has a spot, so there is nothing to put away.
$waiting = !$hasMap ? [] : $fetch("
    SELECT i.Name, i.Stock - COALESCE((SELECT SUM(ss.Quantity) FROM SpotStock ss WHERE ss.InventoryID = i.InventoryID), 0) AS units
    FROM Inventory i FORCE INDEX (idx_group) WHERE i.GroupID = ?
    HAVING units > 0
    ORDER BY i.InventoryID DESC LIMIT 4
");
if ($waiting) {
    $jobs[] = ['title' => 'Put stock away', 'text' => $listed(array_map(fn($row) => number_format($row['units']) . ' ' . $row['Name'], $waiting), 3) . (count($waiting) > 3 ? ' and more' : ''), 'href' => 'warehouseMap.php', 'button' => 'Open the map', 'object' => 'forklift'];
}

// Low items, leaving out those already on an order that hasn't arrived
$isLow = "
    FROM Inventory i
    WHERE i.GroupID = ? AND i.Stock <= i.LowStockWarning AND NOT EXISTS (
        SELECT 1 FROM OrderItems oi
        INNER JOIN Orders o ON o.OrderID = oi.OrderID AND o.OrderStatus = 'pending'
        INNER JOIN RoleAccess r ON r.UserID = o.UserID
        WHERE r.GroupID = i.GroupID AND oi.SKU = i.SKU)";
$low      = $fetch("SELECT i.SKU, i.Name, i.Stock, i.LowStockWarning $isLow ORDER BY i.Stock - i.LowStockWarning, i.Name LIMIT 3");
$lowCount = $low ? (int) $fetch("SELECT COUNT(*) AS n $isLow")[0]['n'] : 0;
if (count($low) === 1) {
    $jobs[] = ['title' => 'Reorder ' . $low[0]['Name'], 'text' => $low[0]['Stock'] . ' left. You asked to be warned at ' . $low[0]['LowStockWarning'] . '.', 'href' => 'searchInventory.php?' . http_build_query(['stock' => 'low', 'search' => $low[0]['SKU']]), 'button' => 'See the item', 'object' => 'shelf'];
} elseif ($low) {
    $jobs[] = ['title' => 'Reorder ' . number_format($lowCount) . ' items', 'text' => $listed(array_map(fn($row) => $row['Name'] . ' (' . $row['Stock'] . ' left)', $low), $lowCount), 'href' => 'searchInventory.php?stock=low', 'button' => 'See the items', 'object' => 'shelf'];
}
$jobs = array_merge($jobs, $later);
if (count($orders) > 3) {
    $jobs[] = ['title' => (count($orders) - 3) . ' more deliveries', 'text' => 'Coming after these', 'href' => 'orderManagement.php?status=pending', 'button' => 'See orders', 'object' => 'box'];
}
// Same window as "Getting low" in the inventory list
$isNear    = "FROM Inventory WHERE GroupID = ? AND Stock > LowStockWarning AND Stock <= LowStockWarning + 10";
$near      = $fetch("SELECT Name, Stock $isNear ORDER BY Stock - LowStockWarning, Name LIMIT 3");
$nearCount = $near ? (int) $fetch("SELECT COUNT(*) AS n $isNear")[0]['n'] : 0;
if ($near) {
    $jobs[] = ['title' => 'Keep an eye on ' . ($nearCount === 1 ? 'one item' : number_format($nearCount) . ' items'), 'text' => 'Getting low: ' . $listed(array_map(fn($row) => $row['Name'] . ' (' . $row['Stock'] . ' left)', $near), $nearCount), 'href' => 'searchInventory.php?stock=low', 'button' => count($near) === 1 ? 'See the item' : 'See the items', 'object' => 'shelf'];
}

// A new warehouse starts with its stock and its racks
if (!$totals['products']) {
    array_unshift($jobs, ['title' => 'Bring in your stock', 'text' => 'Save your spreadsheet as CSV and import it all at once.', 'href' => 'stockImport.php', 'button' => 'Import stock', 'object' => 'box'],
        ['title' => 'Or add items by hand', 'text' => 'Good for a few items, or to try it out.', 'href' => 'searchInventory.php?add=1', 'button' => 'Add an item', 'object' => 'box']);
}
if (!$hasMap && $isAdmin) {
    $jobs[] = ['title' => 'Draw your racks', 'text' => 'Then every item can have its own spot.', 'href' => 'editMap.php', 'button' => 'Draw racks', 'object' => 'shelf'];
}
$next = array_shift($jobs) ?? ['title' => 'All done for now', 'text' => 'Everything is counted, put away and well stocked.', 'href' => 'searchInventory.php', 'button' => 'Look at your stock', 'object' => 'shelf'];

$figures = [
    ['Stock value', '$' . number_format($totals['value']), $isAdmin ? 'inventoryReport.php' : null],
    ['Units', number_format($totals['units']), null],
    ['Products', number_format($totals['products']), 'searchInventory.php'],
    ['On the way', '$' . number_format($incoming, 2), 'orderManagement.php?status=pending'],
];

// Value by category: the five biggest, and the rest together
$categories = [];
foreach ($fetch("SELECT COALESCE(NULLIF(Category, ''), 'No category') AS name, SUM(Stock * SalesPrice) AS value FROM Inventory WHERE GroupID = ? GROUP BY COALESCE(NULLIF(Category, ''), 'No category') HAVING value > 0 ORDER BY value DESC") as $n => $row) {
    if ($n < 5) {
        $categories[] = $row;
    } else {
        $categories[5] = ['name' => 'Everything else', 'value' => ($categories[5]['value'] ?? 0) + $row['value']];
    }
}
$sum = array_sum(array_column($categories, 'value'));
foreach ($categories as $n => $row) {
    $categories[$n]['share'] = $row['value'] / $sum * 100;
}

// Every kind of change in the log, in plain words
$changeNames = ['add' => 'Added', 'updateInventory' => 'Edited', 'removeAll' => 'Removed', 'removeSelected' => 'Removed', 'import' => 'Received', 'confirmImport' => 'Received', 'export' => 'Sent out', 'move' => 'Moved', 'adjust' => 'Adjusted', 'stockImport' => 'Imported', 'undo' => 'Undone'];
$changes = array_map(function ($row) use ($changeNames) {
    $text = preg_replace('/^Added item: (.*), stock=(\d+)$/', '$2 $1', $row['NewValue'] ?? '');
    // The other kinds of change only say what is new, so put the item's name first
    if (!in_array($row['ChangeType'], ['add', 'stockImport'], true)) {
        $text = ($row['Name'] ?? $row['SKU']) . ': ' . $text;
    }
    return [
        'label' => $changeNames[$row['ChangeType']] ?? $row['ChangeType'],
        'text'  => mb_strlen($text) > 110 ? mb_substr($text, 0, 109) . '…' : $text,
        'by'    => $row['userName'],
        'when'  => date('M j, H:i', strtotime($row['CreatedAt'])),
    ];
}, $fetch("SELECT l.ChangeType, l.SKU, l.NewValue, l.CreatedAt, r.userName, i.Name FROM inventory_log l INNER JOIN RoleAccess r ON l.User_Id = r.UserID LEFT JOIN Inventory i ON i.SKU = l.SKU AND i.GroupID = r.GroupID WHERE r.GroupID = ? ORDER BY l.CreatedAt DESC, l.LogID DESC LIMIT 5"));
$conn->close();
