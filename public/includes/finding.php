<?php
// One search for everything in a warehouse. Needs picking.php, spots.php, codes.php and batches.php.

// Groups of what matches: [['title', 'icon' => 'item'..., 'all' => link to more or null, 'rows' => [['name', 'text', 'href' => null when it can't be opened]]]]
function findEverything($conn, $GroupID, $q, $most = 8) {
    $groups = [];
    $n      = fn($number) => number_format((int) $number);
    $link   = fn($page, array $query) => $page . '?' . http_build_query($query);
    $day    = fn($value) => date(date('Y', strtotime($value)) === date('Y') ? 'M j' : 'M j, Y', strtotime($value));
    $put    = function ($title, array $rows, $all = null) use (&$groups, $most) {
        if ($rows) $groups[] = ['title' => $title, 'all' => count($rows) > $most ? $all : null, 'rows' => array_slice($rows, 0, $most)];
    };
    $like  = '%' . addcslashes($q, '\\%_') . '%';
    $start = addcslashes($q, '\\%_') . '%';
    $take  = $most + 1;

    // Items: the exact code first, then names that start with it, then anywhere
    $what  = "SELECT InventoryID, SKU, Name, Stock, Category FROM Inventory WHERE GroupID = ? AND";
    $items = array_column(pickRows($conn, "$what InventoryID IN (" . idsByCode($conn, $GroupID, $q) . ") LIMIT 5", "i", $GroupID), null, 'InventoryID');
    if (count($items) < $take) $items += array_column(pickRows($conn, "$what Name LIKE ? ORDER BY Name LIMIT $take", "is", $GroupID, $start), null, 'InventoryID');
    if (count($items) < $take && mb_strlen($q) > 1) $items += array_column(pickRows($conn, "$what (Name LIKE ? OR SKU LIKE ? OR Category LIKE ?) ORDER BY Name LIMIT $take", "isss", $GroupID, $like, $like, $like), null, 'InventoryID');
    $put('Items', array_map(fn($row) => ['name' => $row['Name'], 'text' => $row['SKU'] . ', ' . $n($row['Stock']) . ' in stock', 'href' => $link('item.php', ['sku' => $row['SKU']])], array_values($items)), $link('searchInventory.php', ['search' => $q]));

    $prefixes = buildingPrefixes($conn, $GroupID);
    $spots = array_map(fn($spot) => ['name' => ($prefixes[$spot['BuildingID']] ?? '') . $spot['Code'], 'text' => 'Shelf', 'href' => $link('warehouseMap.php', ['spot' => $spot['SpotID']])], findSpots($conn, $GroupID, $q));
    if (!$spots) {
        $spots = array_map(fn($area) => ['name' => $area['Name'], 'text' => $area['Building'], 'href' => $link('warehouseMap.php', ['area' => $area['AreaID']])],
            pickRows($conn, "SELECT a.AreaID, a.Name, b.Name AS Building FROM Areas a INNER JOIN Buildings b ON b.BuildingID = a.BuildingID WHERE a.GroupID = ? AND (a.Name LIKE ? OR a.ShortCode = ?) ORDER BY LENGTH(a.Name), a.Name LIMIT $take", "iss", $GroupID, $like, $q));
    }
    $put('On the map', $spots, $link('warehouseMap.php', ['q' => $q]));

    $me = (int) $_SESSION['userID'];
    $put('Orders coming in', array_map(fn($row) => ['name' => $row['Supplier'] !== null ? 'From ' . $row['Supplier'] : $row['OrderID'],
        'text' => $row['OrderID'] . ', ' . ($row['OrderStatus'] === 'pending' ? 'on its way' . ($row['ExpectedDeliveryDate'] ? ', due ' . $day($row['ExpectedDeliveryDate']) : '') : 'received' . ($row['DateCompleted'] ? ' ' . dayHere($row['DateCompleted']) : '')),
        'href' => can('anyOrder') || (int) $row['UserID'] === $me ? $link('exportOrder.php', ['orderID' => $row['OrderID']]) : null],
        pickRows($conn, "SELECT o.OrderID, o.OrderStatus, o.ExpectedDeliveryDate, o.DateCompleted, o.UserID, c.Name AS Supplier FROM Orders o INNER JOIN RoleAccess r ON r.UserID = o.UserID LEFT JOIN Contacts c ON c.ContactID = o.ContactID
            WHERE r.GroupID = ? AND (o.OrderID LIKE ? OR c.Name LIKE ?) ORDER BY o.OrderStatus = 'pending' DESC, o.OrderDate DESC LIMIT $take", "iss", $GroupID, $like, $like)), $link('orderManagement.php', ['find' => $q]));

    $put('To collect', array_map(fn($row) => ['name' => 'For ' . $row['Destination'], 'text' => 'Pick list, ' . $n($row['Items']) . ((int) $row['Items'] === 1 ? ' item' : ' items'), 'href' => can('stock') ? $link('pickList.php', ['id' => $row['PickID']]) : null],
        pickRows($conn, "SELECT l.PickID, l.Destination, (SELECT COUNT(*) FROM PickItems p WHERE p.PickID = l.PickID) AS Items FROM PickLists l WHERE l.GroupID = ? AND l.Destination LIKE ? ORDER BY l.PickID LIMIT $take", "is", $GroupID, $like)), 'exportWarehouseView.php');

    $put('Sent', array_map(fn($row) => ['name' => 'To ' . $row['Destination'], 'text' => $n($row['TotalItems']) . ' units, ' . dayHere($row['ExportDate']) . '. ' . ($row['Reference'] ?? $row['ExportOrderID']), 'href' => $link('exportWarehouseManagement.php', ['exportOrderID' => $row['ExportOrderID'], 'type' => 'web'])],
        pickRows($conn, "SELECT ExportOrderID, Destination, ExportDate, TotalItems, Reference FROM ExportOrders WHERE GroupID = ? AND (Destination LIKE ? OR ExportOrderID LIKE ? OR Reference LIKE ?) ORDER BY ExportDate DESC LIMIT $take", "isss", $GroupID, $like, $like, $like)), $link('exportWarehouseView.php', ['find' => $q]));

    $put('Suppliers and customers', array_map(fn($row) => ['name' => $row['Name'], 'text' => $row['Kind'] === 'supplier' ? 'Supplier' : 'Customer', 'href' => $link('contact.php', ['id' => $row['ContactID']])],
        pickRows($conn, "SELECT ContactID, Kind, Name FROM Contacts WHERE GroupID = ? AND Removed = 0 AND (Name LIKE ? OR Email LIKE ? OR Phone LIKE ?) ORDER BY Name LIMIT $take", "isss", $GroupID, $like, $like, $like)), $link('contacts.php', ['find' => $q]));

    $put('Batches', array_map(fn($row) => ['name' => $row['Name'], 'text' => batchName($row) . ', ' . $n($row['Quantity']) . ' left', 'href' => $link('item.php', ['sku' => $row['SKU']])],
        pickRows($conn, "SELECT b.Code, b.Expires, b.Quantity, i.SKU, i.Name FROM Batches b INNER JOIN Inventory i ON i.InventoryID = b.InventoryID WHERE b.GroupID = ? AND b.Code LIKE ? ORDER BY b.Expires IS NULL, b.Expires LIMIT $take", "is", $GroupID, $start)), $link('batches.php', ['find' => $q]));
    return $groups;
}

// Pages of the site by what people call them: [name, page, other words, what it needs]
const PLACES = [
    ['Add an item', 'searchInventory.php?add=1', 'new product create', 'items'], ['Add an order', 'newOrder.php', 'new purchase buy reorder', 'orders'], ['Send stock', 'warehouseExport.php', 'ship export out new', 'send'],
    ['Put stock away', 'putAway.php', 'shelf place', 'stock'], ['Your jobs', 'work.php', 'shift start tasks', 'stock'], ['Count your stock', 'stockCounts.php', 'stocktake inventory count', 'stock'], ['Import a spreadsheet', 'stockImport.php', 'csv excel upload', 'items'],
    ['Batches and expiry dates', 'batches.php', 'lot expired', null], ['Returns', 'returns.php', 'came back damaged refund', null], ['Regular orders', 'regular.php', 'repeat recurring', null], ['Suppliers', 'contacts.php?kind=supplier', 'vendors contacts', null], ['Customers', 'contacts.php?kind=customer', 'clients contacts', null],
    ['Your week', 'week.php', 'summary report', 'reports'], ['Reports', 'inventoryReport.php', 'history changes', 'reports'], ['Warehouse map', 'warehouseMap.php', '3d shelves racks', null], ['Change the map', 'editMap.php', 'draw racks buildings', 'map'],
    ['Your team', 'team.php', 'people roles users approve', 'team'], ['What people did', 'activity.php', 'log activity', 'team'], ['Backup', 'backup.php', 'download restore', 'team'], ['Your account', 'account.php', 'password name language two-step', null], ['Connections', 'connections.php', 'shopify quickbooks', null], ['Help', 'help.php', 'how to guide', null],
];
function findPlaces($q) {
    $q = mb_strtolower($q);
    $rows = array_values(array_filter(PLACES, fn($place) => (!$place[3] || can($place[3])) && array_filter(preg_split('/\s+/', mb_strtolower($place[0] . ' ' . $place[2])), fn($word) => str_starts_with($word, $q)) || str_starts_with(mb_strtolower($place[0]), $q) && (!$place[3] || can($place[3]))));
    return $rows ? [['title' => 'Go to', 'all' => null, 'rows' => array_map(fn($place) => ['name' => $place[0], 'text' => '', 'href' => $place[1]], array_slice($rows, 0, 4))]] : [];
}
