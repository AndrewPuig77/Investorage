<?php
// searchInventory.php - the inventory list: find, edit and remove items in one place
require_once __DIR__ . '/includes/bootstrap.php';
include 'includes/connection.php';
include_once __DIR__ . '/includes/csv.php';
include 'includes/indexElements.php';
include 'includes/spots.php';
include 'includes/codes.php';
include 'includes/pager.php';
include 'includes/contacts.php';
include 'includes/batches.php';
include 'includes/inventoryFilter.php';
include 'includes/sales.php';

if (!isset($_SESSION["userID"]) || !isset($_SESSION["GroupID"])) {
    header("Location: logIn.php");
    exit();
}

$GroupID     = $_SESSION["GroupID"];
// A link someone changed by hand can hold a list where text belongs
$_GET        = array_filter($_GET, 'is_string');
$searchTerm  = trim($_GET['search'] ?? '');
$category    = $_GET['category'] ?? '';
$status      = $_GET['status']   ?? '';
$stockFilter = ($_GET['stock'] ?? '') === 'low' ? 'low' : '';
$supplierID  = max(0, (int) ($_GET['supplier'] ?? 0));   // only what is bought from this supplier
$sortBy      = $_GET['sort']     ?? 'Name';
$sortOrder   = $_GET['order']    ?? 'ASC';
$page        = max(1, (int)($_GET['page'] ?? 1));
if (in_array($_GET['show'] ?? '', ['25', '50', '100'], true)) {
    $_SESSION['perPage'] = (int) $_GET['show'];   // remembered until signing out
}
$perPage     = $_SESSION['perPage'] ?? 25;

$editSku     = $_GET['edit'] ?? '';

// Status values used across the app (add form, imports, edit panel)
$statusOptions = ['In-Stock', 'Ordered', 'Backordered', 'Reserved', 'Dropped'];

$results    = [];
$categories = [];

// Categories for the filter dropdown
$catStmt = $conn->prepare("SELECT DISTINCT Category FROM Inventory WHERE GroupID = ? AND Category <> '' ORDER BY Category");
$catStmt->bind_param("i", $GroupID);
$catStmt->execute();
$catResult = $catStmt->get_result();
while ($row = $catResult->fetch_assoc()) {
    $categories[] = $row['Category'];
}
$catStmt->close();

// Status values actually in use, for the status filter
$statusStmt = $conn->prepare("SELECT DISTINCT Status FROM Inventory WHERE GroupID = ? AND Status <> '' ORDER BY Status");
$statusStmt->bind_param("i", $GroupID);
$statusStmt->execute();
$statusResult = $statusStmt->get_result();
$dbStatuses = [];
while ($row = $statusResult->fetch_assoc()) {
    $dbStatuses[] = $row['Status'];
}
$statusStmt->close();

// How many items need attention (same window as the low stock report), for the filter chip
$lowStmt = $conn->prepare("SELECT COUNT(*) as total FROM Inventory WHERE GroupID = ? AND Stock <= LowStockWarning + 10");
$lowStmt->bind_param("i", $GroupID);
$lowStmt->execute();
$lowCount = (int) $lowStmt->get_result()->fetch_assoc()['total'];
$lowStmt->close();

[$where, $types, $params] = inventoryFilter($conn, $GroupID, $_GET);
$baseQuery = "FROM Inventory WHERE $where";

$allowedSorts = ['SKU', 'Name', 'Category', 'SalesPrice', 'Status', 'Stock'];
$sortBy = in_array($sortBy, $allowedSorts, true) ? $sortBy : 'Name';
$sortOrder = $sortOrder === 'DESC' ? 'DESC' : 'ASC';

// The ID settles ties, so an item can't show up on two pages or on none
$byName = in_array($sortBy, ['Category', 'Status'], true) ? "Name $sortOrder, " : '';
$orderClause = "ORDER BY $sortBy $sortOrder, {$byName}InventoryID $sortOrder";

// A search has to read every item, so it does that once and stops at SEARCH_MOST matches.
// Nobody pages through more than that; they type another word.
const SEARCH_MOST = 1000;
$matchIDs = null;
$isCut    = false;
if ($searchTerm !== '') {
    $matchStmt = $conn->prepare("SELECT InventoryID " . $baseQuery . " " . $orderClause . " LIMIT " . (SEARCH_MOST + 1));
    $matchStmt->bind_param($types, ...$params);
    $matchStmt->execute();
    $matchIDs = array_column($matchStmt->get_result()->fetch_all(MYSQLI_ASSOC), 'InventoryID');
    $matchStmt->close();
    $isCut      = count($matchIDs) > SEARCH_MOST;
    $matchIDs   = array_slice($matchIDs, 0, SEARCH_MOST);
    $totalItems = count($matchIDs);
} else {
    $countStmt = $conn->prepare("SELECT COUNT(*) as total " . $baseQuery);
    $countStmt->bind_param($types, ...$params);
    $countStmt->execute();
    $totalItems = (int) $countStmt->get_result()->fetch_assoc()['total'];
    $countStmt->close();
}

// Removing the last items of the last page leaves you on the page before it
$totalPages = (int) ceil($totalItems / $perPage);
$page       = min($page, max(1, $totalPages));
$offset     = ($page - 1) * $perPage;

// Summary for the low stock view: how many are Low vs Getting low, and the stock value involved
$lowSummary = null;
if ($stockFilter === 'low') {
    $sumStmt = $conn->prepare("
        SELECT COALESCE(SUM(CASE WHEN Stock <= LowStockWarning THEN 1 ELSE 0 END), 0) AS lowItems,
               COALESCE(SUM(CASE WHEN Stock > LowStockWarning THEN 1 ELSE 0 END), 0) AS watchItems,
               COALESCE(SUM(Stock * SalesPrice), 0) AS stockValue
        " . $baseQuery);
    $sumStmt->bind_param($types, ...$params);
    $sumStmt->execute();
    $lowSummary = $sumStmt->get_result()->fetch_assoc();
    $sumStmt->close();
}

// Download the current view (every page of it) as a CSV file
if (($_GET['format'] ?? '') === 'csv') {
    $csvStmt = $conn->prepare("SELECT SKU, Name, Category, Description, SalesPrice, CostPrice, Stock, LowStockWarning, Status, Barcode " . $baseQuery . " " . $orderClause);
    $csvStmt->bind_param($types, ...$params);
    $csvStmt->execute();
    // Row by row, because a big warehouse doesn't fit in memory
    $row = array_fill_keys(['SKU', 'Name', 'Category', 'Description', 'SalesPrice', 'CostPrice', 'Stock', 'LowStockWarning', 'Status', 'Barcode'], null);
    $csvStmt->bind_result($row['SKU'], $row['Name'], $row['Category'], $row['Description'], $row['SalesPrice'], $row['CostPrice'], $row['Stock'], $row['LowStockWarning'], $row['Status'], $row['Barcode']);

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="inventory-' . ($stockFilter === 'low' ? 'low-stock-' : '') . localToday() . '.csv"');
    $out = fopen('php://output', 'w');
    putRow($out, ['SKU', 'Name', 'Category', 'Description', 'Price', 'Cost', 'Stock', 'Warning level', 'Health', 'Status', 'Barcode']);
    while ($csvStmt->fetch()) {
        $health = $row['Stock'] <= $row['LowStockWarning'] ? 'Low' : ($row['Stock'] <= $row['LowStockWarning'] + 10 ? 'Getting low' : 'Healthy');
        putRow($out, [$row['SKU'], $row['Name'], $row['Category'], $row['Description'], $row['SalesPrice'], $row['CostPrice'], $row['Stock'], $row['LowStockWarning'], $health, $row['Status'], $row['Barcode']]);
    }
    fclose($out);
    $csvStmt->close();
    $conn->close();
    exit();
}

// Only the IDs are sorted and skipped over; the rest is read for the items shown
if ($matchIDs === null) {
    $pageStmt = $conn->prepare("SELECT InventoryID " . $baseQuery . " " . $orderClause . " LIMIT ? OFFSET ?");
    $pageStmt->bind_param($types . "ii", ...[...$params, $perPage, $offset]);
    $pageStmt->execute();
    $shownIDs = array_column($pageStmt->get_result()->fetch_all(MYSQLI_ASSOC), 'InventoryID');
    $pageStmt->close();
} else {
    $shownIDs = array_slice($matchIDs, $offset, $perPage);
}
if ($shownIDs) {
    $stmt = $conn->prepare("SELECT * FROM Inventory WHERE InventoryID IN (" . implode(',', array_fill(0, count($shownIDs), '?')) . ")");
    $stmt->bind_param(str_repeat('i', count($shownIDs)), ...$shownIDs);
    $stmt->execute();
    $byID = array_column($stmt->get_result()->fetch_all(MYSQLI_ASSOC), null, 'InventoryID');
    $stmt->close();
    foreach ($shownIDs as $id) {
        if (isset($byID[$id])) {
            $results[] = $byID[$id];
        }
    }
}

// Where each item on this page is kept
$itemSpots = [];
if ($results) {
    $ids = array_column($results, 'InventoryID');
    $prefixes = buildingPrefixes($conn, $GroupID);
    $spotStmt = $conn->prepare("
        SELECT ss.InventoryID, ss.SpotID, ss.Quantity, s.Code, s.BuildingID FROM SpotStock ss
        INNER JOIN Spots s ON s.SpotID = ss.SpotID
        WHERE ss.InventoryID IN (" . implode(',', array_fill(0, count($ids), '?')) . ") ORDER BY ss.Quantity DESC
    ");
    $spotStmt->bind_param(str_repeat('i', count($ids)), ...$ids);
    $spotStmt->execute();
    foreach ($spotStmt->get_result()->fetch_all(MYSQLI_ASSOC) as $row) {
        $itemSpots[$row['InventoryID']][] = ['id' => (int) $row['SpotID'], 'code' => ($prefixes[$row['BuildingID']] ?? '') . $row['Code'], 'qty' => (int) $row['Quantity']];
    }
    $spotStmt->close();
}

// Ordered and not here yet, so nobody orders the same thing twice
$coming = [];
if ($results) {
    $skus = array_column($results, 'SKU');
    $comingStmt = $conn->prepare("
        SELECT oi.SKU, SUM(oi.Quantity) AS units FROM OrderItems oi
        INNER JOIN Orders o ON o.OrderID = oi.OrderID AND o.OrderStatus = 'pending'
        INNER JOIN RoleAccess r ON r.UserID = o.UserID AND r.GroupID = ?
        WHERE oi.SKU IN (" . implode(',', array_fill(0, count($skus), '?')) . ") GROUP BY oi.SKU
    ");
    $comingStmt->bind_param('i' . str_repeat('s', count($skus)), $GroupID, ...$skus);
    $comingStmt->execute();
    foreach ($comingStmt->get_result()->fetch_all(MYSQLI_ASSOC) as $row) {
        $coming[mb_strtolower($row['SKU'])] = (int) $row['units'];
    }
    $comingStmt->close();
}

// Is the warehouse empty, or do the filters just hide everything?
$hasAnyItems = $totalItems > 0;
if (!$hasAnyItems) {
    $anyStmt = $conn->prepare("SELECT 1 FROM Inventory WHERE GroupID = ? LIMIT 1");
    $anyStmt->bind_param("i", $GroupID);
    $anyStmt->execute();
    $hasAnyItems = $anyStmt->get_result()->num_rows > 0;
    $anyStmt->close();
}

$startItem  = $totalItems > 0 ? $offset + 1 : 0;
$endItem    = min($offset + $perPage, $totalItems);

// Who the shown items usually come from
$supplierNames = [];
if ($wantedIDs = array_unique(array_filter([$supplierID, ...array_column($results, 'SupplierID')]))) {
    $names = $conn->prepare("SELECT ContactID, Name FROM Contacts WHERE GroupID = ? AND Removed = 0 AND ContactID IN (" . implode(',', array_map('intval', $wantedIDs)) . ")");
    $names->bind_param("i", $GroupID);
    $names->execute();
    $supplierNames = array_column($names->get_result()->fetch_all(MYSQLI_ASSOC), 'Name', 'ContactID');
    $names->close();
}
// For how much to order
$speeds   = can('items') ? dailySales($conn, $GroupID, array_column($results, 'SKU')) : [];
$waits    = can('items') ? deliveryDays($conn, array_keys($supplierNames)) : [];
$promised = [];
if ($results) {
    foreach ($conn->query("SELECT InventoryID, SUM(Quantity) AS units FROM PickItems WHERE InventoryID IN (" . implode(',', array_map('intval', array_column($results, 'InventoryID'))) . ") GROUP BY InventoryID") as $row) {
        $promised[$row['InventoryID']] = (int) $row['units'];
    }
}
$itemBatches  = batchesOf($conn, array_column($results, 'InventoryID'));
$soonDay      = date('Y-m-d', strtotime(localToday() . ' +' . EXPIRES_SOON . ' days'));
$supplierList = contactOptions($conn, $GroupID, 'supplier', 'supplierList');
// Searches this person gave a name
$stmt = $conn->prepare("SELECT SearchID, Name, Query FROM SavedSearches WHERE UserID = ? AND GroupID = ? ORDER BY Name");
$stmt->bind_param("ii", $_SESSION['userID'], $GroupID);
$stmt->execute();
$saved = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();
$conn->close();

// The current view as query parameters, so links and actions return to the same place
$currentQuery = array_filter([
    'search'   => $searchTerm,
    'category' => $category,
    'status'   => $status,
    'stock'    => $stockFilter,
    'supplier' => $supplierID ? (string) $supplierID : '',
    'sort'     => $sortBy === 'Name' && $sortOrder === 'ASC' ? '' : $sortBy,
    'order'    => $sortBy === 'Name' && $sortOrder === 'ASC' ? '' : $sortOrder,
    'page'     => $page > 1 ? (string) $page : '',
], 'strlen');
$returnQuery    = http_build_query($currentQuery);
$filtersActive  = $searchTerm !== '' || $category !== '' || $status !== '' || $stockFilter !== '' || $supplierID;
$same     = fn($query) => array_filter(array_intersect_key($query, array_flip(['search', 'category', 'status', 'stock', 'supplier', 'sort', 'order'])), fn($value) => is_string($value) && $value !== '');
$savedNow = 0;   // the one that is on now
foreach ($saved as $one) {
    parse_str($one['Query'], $its);
    if ($same($its) == $same($_GET)) $savedNow = $one['SearchID'];
}

function listUrl(array $currentQuery, array $changes) {
    $query = array_filter(array_merge($currentQuery, $changes), 'strlen');
    return 'searchInventory.php' . ($query ? '?' . http_build_query($query) : '');
}

// Column header that sorts by that column, toggling the direction on repeat clicks
function sortHeader(array $currentQuery, $column, $label, $sortBy, $sortOrder, $class = '') {
    $isCurrent = $sortBy === $column;
    $nextOrder = $isCurrent && $sortOrder === 'ASC' ? 'DESC' : 'ASC';
    $icon = $sortOrder === 'ASC' ? 'fa-arrow-up' : 'fa-arrow-down';
    $ariaSort = $isCurrent ? ($sortOrder === 'ASC' ? 'ascending' : 'descending') : 'none';
    $href = htmlspecialchars(listUrl($currentQuery, ['sort' => $column, 'order' => $nextOrder, 'page' => '']));
    return '<th scope="col" class="' . $class . '" aria-sort="' . $ariaSort . '"><a class="sort-link' . ($isCurrent ? ' current' : '') . '" href="' . $href . '">'
        . $label . ($isCurrent ? ' <i class="fas ' . $icon . '" aria-hidden="true"></i>' : '') . '</a></th>';
}

$h = fn($text) => htmlspecialchars((string) $text);
$showStatus = count($dbStatuses) > 1 || $status !== '';   // no filter while everything has the same status
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php echo $head; ?>
    <title>Inventory | Investorage</title>
    <link rel="stylesheet" href="<?php echo asset('css/inventory.css'); ?>">
</head>
<body class="new">
<?php echo $navActive; ?>

<main class="page inv" data-edit="<?php echo can('items') ? $h($editSku) : ''; ?>" data-add="<?php echo ($_GET['add'] ?? '') === '1' && can('items') ? '1' : ''; ?>">
    <header class="page-header">
        <h1 class="titles">Inventory</h1>
        <div class="dropdown">
            <button type="button" class="btn btn-secondary dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false">More</button>
            <ul class="dropdown-menu dropdown-menu-end">
                <li data-needs="stock"><a class="dropdown-item" href="stockCounts.php">Count your stock</a></li>
                <li><a class="dropdown-item" href="batches.php">Batches and expiry dates</a></li>
                <li data-needs="items"><a class="dropdown-item" href="stockImport.php">Import a spreadsheet</a></li>
                <li><a class="dropdown-item" href="<?php echo $h(listUrl($currentQuery, ['format' => 'csv', 'page' => ''])); ?>">Download this list</a></li>
            </ul>
        </div>
        <a href="searchInventory.php?add=1" class="btn btn-primary add-item-trigger" data-needs="items">Add an item</a>
    </header>

    <form class="filter-bar" method="get" action="searchInventory.php" id="filterForm" role="search">
        <input data-scan="an item or a shelf label" class="form-control" type="search" name="search" id="searchInput" aria-label="Find an item or a spot" placeholder="Find an item or a spot" autocomplete="off"
               value="<?php echo $h($searchTerm); ?>"<?php echo $searchTerm !== '' ? ' autofocus' : ''; ?>>
        <?php if (count($categories) > 1 || $category !== ''): ?>
        <select class="form-select" name="category" aria-label="Category">
            <option value="">All categories</option>
            <?php foreach ($categories as $cat): ?><option<?php echo $category === $cat ? ' selected' : ''; ?>><?php echo own($cat); ?></option><?php endforeach; ?>
        </select>
        <?php endif; if ($showStatus): ?>
        <select class="form-select" name="status" aria-label="Status">
            <option value="">All statuses</option>
            <?php foreach ($dbStatuses as $dbStatus): ?><option<?php echo $status === $dbStatus ? ' selected' : ''; ?>><?php echo $h($dbStatus); ?></option><?php endforeach; ?>
        </select>
        <?php endif; ?>
        <a class="chip" href="<?php echo $h(listUrl($currentQuery, ['stock' => $stockFilter === 'low' ? '' : 'low', 'page' => ''])); ?>"<?php echo $stockFilter === 'low' ? ' aria-current="true"' : ''; ?>>Running low <b><?php echo number_format($lowCount); ?></b></a>
        <?php if ($stockFilter): ?><input type="hidden" name="stock" value="low"><?php endif; ?>
        <?php if ($supplierID): ?><input type="hidden" name="supplier" value="<?php echo $supplierID; ?>"><span class="muted">From <?php echo $h($supplierNames[$supplierID] ?? 'a removed supplier'); ?></span><?php endif; ?>
        <?php if (isset($currentQuery['sort'])): ?>
        <input type="hidden" name="sort" value="<?php echo $h($sortBy); ?>">
        <input type="hidden" name="order" value="<?php echo $h($sortOrder); ?>">
        <?php endif; ?>
        <?php if ($filtersActive): ?><a href="searchInventory.php">Show everything</a><?php endif; ?>
        <noscript><button class="btn btn-secondary">Find</button></noscript>
    </form>
    <?php if ($saved || $filtersActive): ?>
    <div class="saved" aria-label="Saved searches" role="group">
        <?php foreach ($saved as $one): ?><span class="saved-one"><a href="searchInventory.php?<?php echo $h($one['Query']); ?>"<?php echo $one['SearchID'] === $savedNow ? ' aria-current="true"' : ''; ?>><?php echo own($one['Name']); ?></a><form method="post" action="actions/saveSearch.php"><?php echo csrfField(); ?><input type="hidden" name="do" value="remove"><input type="hidden" name="query" value="<?php echo $h($returnQuery); ?>"><button name="id" value="<?php echo $one['SearchID']; ?>" aria-label="Forget <?php echo own($one['Name']); ?>">&times;</button></form></span><?php endforeach; ?>
        <?php if ($filtersActive && !$savedNow): ?><details><summary>Save this search</summary><form method="post" action="actions/saveSearch.php"><?php echo csrfField(); ?><input type="hidden" name="query" value="<?php echo $h($returnQuery); ?>"><input class="form-control" name="name" maxlength="60" required aria-label="Name for this search" placeholder="Name it" value="<?php echo $h(mb_substr($searchTerm ?: ($category ?: ($stockFilter ? 'Running low' : '')), 0, 60)); ?>"><button class="btn">Save</button></form></details><?php endif; ?>
    </div>
    <?php endif; ?>

    <?php if ($lowSummary && $totalItems > 0): ?>
    <section class="low-summary" aria-label="Running low">
        <p><b><?php echo number_format((int) $lowSummary['lowItems']); ?></b> low, <b><?php echo number_format((int) $lowSummary['watchItems']); ?></b> getting low, $<?php echo number_format((float) $lowSummary['stockValue'], 2); ?> on hand</p>
        <button type="button" class="btn btn-sm" id="reorderShown" data-needs="orders">Reorder these</button>
    </section>
    <?php endif; ?>

    <form method="post" action="actions/removeItems.php" id="bulkForm">
        <?php echo csrfField(); ?>
        <input type="hidden" name="return" value="<?php echo $h($returnQuery); ?>">

        <div class="sheet">
        <?php if ($results): ?>
            <table class="data-table inv-table">
                <thead><tr>
                    <th class="check"><label><input type="checkbox" id="selectAll" aria-label="Select every item on this page"></label></th>
                    <?php echo sortHeader($currentQuery, 'Name', 'Item', $sortBy, $sortOrder); ?>
                    <?php echo sortHeader($currentQuery, 'Category', 'Category', $sortBy, $sortOrder, 'wide'); ?>
                    <th scope="col" class="wide">Where</th>
                    <?php echo sortHeader($currentQuery, 'SalesPrice', 'Price', $sortBy, $sortOrder, 'num wide'); ?>
                    <?php echo sortHeader($currentQuery, 'Stock', 'In stock', $sortBy, $sortOrder, 'num stock-head'); ?>
                    <th class="wide"><span class="visually-hidden">Change it</span></th>
                </tr></thead>
                <tbody>
                <?php foreach ($results as $item):
                    $stock = (int) $item['Stock'];
                    $low   = (int) $item['LowStockWarning'];
                    $kept  = $itemSpots[$item['InventoryID']] ?? [];
                    $onWay = $coming[mb_strtolower($item['SKU'])] ?? 0;
                    $loose = $stock - array_sum(array_column($kept, 'qty'));
                    $batches = $itemBatches[$item['InventoryID']] ?? [];
                    $firstOut = $batches[0]['Expires'] ?? null;   // the first to expire
                    // For the panels in inventory.js
                    $data  = ['sku' => $item['SKU'], 'barcode' => $item['Barcode'] ?? '', 'supplier' => $supplierNames[$item['SupplierID']] ?? '', 'name' => $item['Name'], 'price' => number_format((float) $item['SalesPrice'], 2, '.', ''), 'cost' => $item['CostPrice'] ?? '',
                              'stock' => $stock, 'low' => $low, 'coming' => $onWay, 'status' => $item['Status'] ?? '', 'spots' => $kept, 'id' => (int) $item['InventoryID'],
                              'perDay' => $speed = $speeds[mb_strtolower($item['SKU'])] ?? 0, 'speed' => $speed ? speedText($speed) : '', 'wait' => $waits[$item['SupplierID']] ?? null, 'promised' => $promised[$item['InventoryID']] ?? 0,
                              'batches' => array_map(fn($b) => ['id' => (int) $b['BatchID'], 'name' => batchName($b), 'qty' => (int) $b['Quantity'], 'expired' => isExpired($b)], $batches)];
                ?>
                    <tr data-item="<?php echo $h(json_encode($data, JSON_INVALID_UTF8_SUBSTITUTE)); ?>">
                        <td class="check"><label><input type="checkbox" class="row-check" name="selected[]" value="<?php echo $h($item['SKU']); ?>" aria-label="Select <?php echo own($item['Name']); ?>"></label></td>
                        <td class="item"><b><a href="item.php?<?php echo $h(http_build_query(['sku' => $item['SKU']])); ?>"><?php echo own($item['Name']); ?></a></b><small><?php echo $h($item['SKU']); ?></small><?php if (!in_array($item['Status'] ?? '', ['', 'In-Stock'], true)): ?> <span class="pill pill-info"><?php echo $h($item['Status']); ?></span><?php endif; if ($firstOut !== null && $firstOut <= $soonDay): ?> <a class="pill <?php echo isExpired($batches[0]) ? 'pill-low' : 'pill-watch'; ?>" href="batches.php?item=<?php echo (int) $item['InventoryID']; ?>"><?php echo isExpired($batches[0]) ? 'Some expired' : 'Expires ' . date('M j', strtotime($firstOut)); ?><span class="visually-hidden">, see the batches of <?php echo own($item['Name']); ?></span></a><?php endif; ?></td>
                        <td class="wide"><?php echo own($item['Category']); ?></td>
                        <td class="where"><div class="spots">
                            <?php foreach (array_slice($kept, 0, 2) as $n => $spot): ?><a class="spot" href="warehouseMap.php?item=<?php echo $h(urlencode($item['SKU'])); ?>"><?php echo own($spot['code']); ?><span class="visually-hidden">, show <?php echo own($item['Name']); ?> on the map</span></a><?php endforeach; ?>
                            <?php if (count($kept) > 2): ?><span class="muted">+ <?php echo count($kept) - 2; ?> more</span><?php endif; ?>
                            <?php if ($kept && $loose > 0): ?><span class="muted"><?php echo $loose; ?> to put away</span><?php endif; ?>
                        </div></td>
                        <td class="num wide">$<?php echo number_format((float) $item['SalesPrice'], 2); ?></td>
                        <td class="num stock"><b><?php echo number_format($stock); ?></b><?php if ($stock <= $low + 10): ?><span class="pill <?php echo $stock <= $low ? 'pill-low">Low' : 'pill-watch">Getting low'; ?></span><?php endif; if ($onWay > 0): ?><small class="muted">+<?php echo number_format($onWay); ?> on the way</small><?php endif; ?></td>
                        <td class="do"><div class="row-actions">
                            <button type="button" class="btn-row adjust-btn" data-needs="stock">Adjust<span class="visually-hidden"> <?php echo own($item['Name']); ?></span></button>
                            <button type="button" class="btn-row edit-btn" data-needs="items">Edit<span class="visually-hidden"> <?php echo own($item['Name']); ?></span></button>
                        </div></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php elseif ($hasAnyItems): ?>
            <div class="empty-state">
                <h2>Nothing matches</h2>
                <p>Try a shorter name, or show everything.</p>
                <a href="searchInventory.php" class="btn btn-secondary">Show everything</a>
            </div>
        <?php else: ?>
            <div class="empty-state">
                <h2>No items yet</h2>
                <p>Bring in the spreadsheet you already have, or add your first item by hand.</p>
                <a href="stockImport.php" class="btn" data-needs="items">Import a spreadsheet</a>
                <a href="searchInventory.php?add=1" class="btn btn-secondary add-item-trigger" data-needs="items">Add an item</a>
            </div>
        <?php endif; ?>
            <div class="bulk" id="bulk" data-pages="<?php echo $totalPages; ?>" hidden>
                <strong id="selectedCount" role="status"></strong>
                <button type="button" class="btn-row primary" id="restockSelected" data-needs="orders">Reorder</button>
                <button type="button" class="btn-row" id="labelsSelected">Print labels</button>
                <button type="submit" class="btn-row" name="what" value="items" formaction="actions/startCount.php" data-needs="stock">Count</button>
                <button type="button" class="btn-row" id="changeSelected" data-needs="items">Change</button>
                <button type="submit" class="btn-danger-soft" name="bulk" value="1" data-needs="items" data-confirm="Remove the selected items? You can undo it right after.">Remove</button>
                <button type="button" class="btn-row" id="clearSelection">Cancel</button>
            </div>
        </div>
    </form>

    <?php echo pager($page, $totalPages, fn($n) => listUrl($currentQuery, ['page' => $n > 1 ? (string) $n : ''])); ?>
    <?php if ($totalItems > 0): ?>
    <p class="count"><span><?php echo $totalPages > 1 ? number_format($startItem) . ' to ' . number_format($endItem) . ' of ' . ($isCut ? 'more than ' : '') . number_format($totalItems) . ' items' . ($isCut ? '. Type more to narrow it down.' : '') : ($totalItems === 1 ? '1 item' : number_format($totalItems) . ' items'); ?></span>
        <?php if ($totalItems > 25): ?><span class="per-page">Show <?php foreach ([25, 50, 100] as $size): ?><a href="<?php echo $h(listUrl($currentQuery, ['page' => '', 'show' => (string) $size])); ?>"<?php echo $size === $perPage ? ' aria-current="true"' : ''; ?>><?php echo $size; ?><span class="visually-hidden"> on a page</span></a> <?php endforeach; ?></span><?php endif; ?></p>
    <?php endif; ?>
</main>

<!-- Adjust: say what you took out or put in, without working out the new total -->
<div class="modal fade" id="adjustModal" tabindex="-1" aria-labelledby="adjustTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" method="post" action="actions/adjustStock.php" id="adjustForm">
            <?php echo csrfField(); ?>
            <input type="hidden" name="return" value="<?php echo $h($returnQuery); ?>">
            <input type="hidden" name="sku" id="adjustSku">
            <div class="modal-header"><h2 id="adjustTitle">Adjust stock</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
            <div class="modal-body stack">
                <fieldset class="way">
                    <legend class="visually-hidden">What happened</legend>
                    <label><input type="radio" name="direction" value="out" checked>Took out</label>
                    <label><input type="radio" name="direction" value="in">Put in</label>
                </fieldset>
                <div class="stepper">
                    <button type="button" data-step="-1" data-target="adjustAmount" aria-label="One fewer">&minus;</button>
                    <input type="number" name="amount" id="adjustAmount" aria-label="How many" inputmode="numeric" min="1" max="1000000" step="1" value="1" required>
                    <button type="button" data-step="1" data-target="adjustAmount" aria-label="One more">+</button>
                </div>
                <div id="adjustSpotRow" hidden>
                    <label class="form-label" for="adjustSpot">Which spot</label>
                    <select class="form-select" name="spot" id="adjustSpot"></select>
                </div>
                <div id="adjustBatchRow" hidden>
                    <label class="form-label" for="adjustBatch">Which batch</label>
                    <select class="form-select" name="batch" id="adjustBatch"></select>
                </div>
                <div>
                    <label class="form-label" for="adjustReason">Why</label>
                    <select class="form-select" name="reason" id="adjustReason"><option>Used or sold</option><option>Damaged or lost</option><option>Expired</option><option>Returned</option><option>Count correction</option></select>
                </div>
                <p id="adjustResult" aria-live="polite"></p>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary" id="adjustSave">Save</button></div>
        </form>
    </div>
</div>

<!-- Edit: opens beside the list, so you keep your place -->
<div class="offcanvas offcanvas-end side" tabindex="-1" id="editPanel" aria-labelledby="editTitle">
    <div class="offcanvas-header"><div><h2 id="editTitle">Edit item</h2><p class="muted" id="editSku"></p></div><button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Close"></button></div>
    <div class="offcanvas-body">
        <form class="stack" method="post" action="actions/updateItem.php">
            <?php echo csrfField(); ?>
            <input type="hidden" name="sku" id="editSkuInput">
            <input type="hidden" name="seenStock" id="editSeen">
            <input type="hidden" name="return" value="<?php echo $h($returnQuery); ?>">
            <div>
                <label class="form-label" for="editStock">In stock</label>
                <div class="stepper">
                    <button type="button" data-step="-1" data-target="editStock" aria-label="One fewer">&minus;</button>
                    <input type="number" name="stock" id="editStock" inputmode="numeric" min="0" step="1" required>
                    <button type="button" data-step="1" data-target="editStock" aria-label="One more">+</button>
                </div>
            </div>
            <div>
                <label class="form-label" for="editLow">Warn me at</label>
                <input type="number" class="form-control" name="lowStockWarning" id="editLow" inputmode="numeric" min="0" step="1" required aria-describedby="editSpeed">
                <p class="field-hint" id="editSpeed" hidden><span id="editSpeedText"></span><button type="button" class="link-btn" id="editWarn"></button></p>
            </div>
            <div class="pair">
                <div><label class="form-label" for="editPrice">Selling price</label><div class="input-group"><span class="input-group-text">$</span><input type="number" class="form-control" name="price" id="editPrice" inputmode="decimal" min="0" step="0.01" required></div></div>
                <div><label class="form-label" for="editCost">Cost</label><div class="input-group"><span class="input-group-text">$</span><input type="number" class="form-control" name="cost" id="editCost" inputmode="decimal" min="0" step="0.01" placeholder="Not set" aria-describedby="editCostHint"></div></div>
                <p class="field-hint" id="editCostHint">Cost is what you pay for one. Receiving an order updates it.</p>
            </div>
            <div>
                <label class="form-label" for="editSupplier">Usual supplier</label>
                <input type="text" class="form-control" name="supplier" id="editSupplier" maxlength="190" autocomplete="off" list="supplierList">
                <?php echo $supplierList; ?>
            </div>
            <div>
                <label class="form-label" for="editBarcode">Barcode</label>
                <input type="text" class="form-control" name="barcode" id="editBarcode" maxlength="64" autocomplete="off" data-scan="the barcode on the item" data-scan-fill aria-describedby="editBarcodeHint">
                <p class="field-hint" id="editBarcodeHint">Leave it empty to use the SKU. <a id="editLabel" href="labels.php">Print a label</a></p>
            </div>
            <p><a id="editBatches" href="batches.php">Batches and expiry dates</a></p>
            <div>
                <label class="form-label" for="editStatus">Status</label>
                <select class="form-select" name="status" id="editStatus" required><?php foreach ($statusOptions as $option): ?><option><?php echo $option; ?></option><?php endforeach; ?></select>
            </div>
            <div class="btns"><button type="button" class="btn btn-secondary" data-bs-dismiss="offcanvas">Cancel</button><button type="submit" class="btn btn-primary">Save</button></div>
        </form>
        <div class="away"><button type="submit" form="bulkForm" class="btn-danger-soft" name="single" id="editRemove" value="">Remove this item</button></div>
    </div>
</div>

<!-- Add: the same kind of panel, empty -->
<div class="offcanvas offcanvas-end side" tabindex="-1" id="addPanel" aria-labelledby="addTitle">
    <div class="offcanvas-header"><h2 id="addTitle">Add an item</h2><button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Close"></button></div>
    <div class="offcanvas-body">
        <form class="stack" method="post" action="actions/addItem.php">
            <?php echo csrfField(); ?>
            <input type="hidden" name="return" value="<?php echo $h($returnQuery); ?>">
            <div>
                <label class="form-label" for="addName">Name</label>
                <input type="text" class="form-control" name="Name" id="addName" maxlength="255" required autocomplete="off">
            </div>
            <div class="pair">
                <div><label class="form-label" for="addSku">SKU</label><input type="text" class="form-control" name="SKU" id="addSku" maxlength="50" required autocomplete="off"></div>
                <div><label class="form-label" for="addCategory">Category</label><input type="text" class="form-control" name="Category" id="addCategory" maxlength="100" list="categoryList" required autocomplete="off"></div>
                <datalist id="categoryList"><?php foreach ($categories as $cat): ?><option value="<?php echo $h($cat); ?>"></option><?php endforeach; ?></datalist>
            </div>
            <div class="pair">
                <div><label class="form-label" for="addStock">In stock</label><input type="number" class="form-control" name="Stock" id="addStock" inputmode="numeric" min="0" step="1" value="0" required></div>
                <div><label class="form-label" for="addLow">Warn me at</label><input type="number" class="form-control" name="LowStockWarning" id="addLow" inputmode="numeric" min="0" step="1" value="5" required></div>
            </div>
            <div>
                <label class="form-label" for="addPrice">Selling price</label>
                <div class="input-group"><span class="input-group-text">$</span><input type="number" class="form-control" name="SalesPrice" id="addPrice" inputmode="decimal" min="0" step="0.01" required></div>
            </div>
            <details>
                <summary>Barcode, supplier, cost, status and description</summary>
                <div class="stack">
                    <div><label class="form-label" for="addSupplier">Usual supplier</label><input type="text" class="form-control" name="Supplier" id="addSupplier" maxlength="190" autocomplete="off" list="supplierList"></div>
                    <div><label class="form-label" for="addBarcode">Barcode</label><input type="text" class="form-control" name="Barcode" id="addBarcode" maxlength="64" autocomplete="off" data-scan="the barcode on the item" data-scan-fill></div>
                    <div class="pair">
                        <div><label class="form-label" for="addCost">Cost</label><div class="input-group"><span class="input-group-text">$</span><input type="number" class="form-control" name="CostPrice" id="addCost" inputmode="decimal" min="0" step="0.01"></div></div>
                        <div><label class="form-label" for="addStatus">Status</label><select class="form-select" name="Status" id="addStatus" required><?php foreach ($statusOptions as $option): ?><option><?php echo $option; ?></option><?php endforeach; ?></select></div>
                    </div>
                    <div><label class="form-label" for="addDescription">Description</label><textarea class="form-control" name="Description" id="addDescription" rows="2"></textarea></div>
                </div>
            </details>
            <div class="btns"><button type="submit" class="btn btn-secondary" name="next" value="add">Save, add another</button><button type="submit" class="btn btn-primary">Add</button></div>
        </form>
    </div>
</div>

<!-- Change: the same change to many items -->
<div class="modal fade" id="changeModal" tabindex="-1" aria-labelledby="changeTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-scrollable">
        <form class="modal-content" method="post" action="actions/changeItems.php" id="changeForm">
            <?php echo csrfField(); ?>
            <input type="hidden" name="return" value="<?php echo $h($returnQuery); ?>">
            <div class="modal-header"><div><h2 id="changeTitle">Change items</h2><p class="muted">What you leave empty stays as it is.</p></div><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
            <div class="modal-body stack">
                <?php if ($totalPages > 1): ?><label class="agree"><input type="checkbox" name="all" value="1" id="changeAll"> <span><?php echo $filtersActive ? 'All ' . number_format($totalItems) . ' that match, not only the ticked ones' : 'All ' . number_format($totalItems) . ' items, not only the ticked ones'; ?></span></label><?php endif; ?>
                <div><label class="form-label" for="changeCategory">Category</label><input class="form-control" id="changeCategory" name="category" maxlength="100" list="categoryList" autocomplete="off"></div>
                <div><label class="form-label" for="changeSupplier">Usual supplier</label><input class="form-control" id="changeSupplier" name="supplier" maxlength="190" list="supplierList" autocomplete="off"></div>
                <div class="pair">
                    <div><label class="form-label" for="changeHow">Selling price</label><select class="form-select" id="changeHow" name="how"><option value="set">Set it to $</option><option value="up">Raise by %</option><option value="down">Lower by %</option></select></div>
                    <div><label class="visually-hidden" for="changePrice">How much</label><input type="number" class="form-control" id="changePrice" name="price" inputmode="decimal" min="0" step="0.01"></div>
                </div>
                <div class="pair">
                    <div><label class="form-label" for="changeLow">Warn me at</label><input type="number" class="form-control" id="changeLow" name="low" inputmode="numeric" min="0" max="1000000" step="1"></div>
                    <div><label class="form-label" for="changeStatus">Status</label><select class="form-select" id="changeStatus" name="status"><option value="">Leave it</option><?php foreach ($statusOptions as $option): ?><option><?php echo $option; ?></option><?php endforeach; ?></select></div>
                </div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary">Change them</button></div>
        </form>
    </div>
</div>

<!-- Reorder: turns the ticked items into an incoming order -->
<div class="modal fade" id="restockModal" tabindex="-1" aria-labelledby="restockTitle" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <form class="modal-content" method="post" action="actions/createRestockOrder.php" id="restockForm">
            <?php echo csrfField(); ?>
            <input type="hidden" name="return" value="<?php echo $h($returnQuery); ?>">
            <div class="modal-header">
                <div><h2 id="restockTitle">Reorder</h2><p class="muted">Worked out from what you sell and how long deliveries take. Change any of it.</p>
                <label class="restock-last">Enough for the next <select class="form-select" id="restockLast"><option value="14">2 weeks</option><option value="30" selected>month</option><option value="60">2 months</option><option value="90">3 months</option></select></label></div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <table class="data-table restock-table">
                    <thead><tr><th scope="col">Item</th><th scope="col">Order</th><th scope="col">Cost each</th><th scope="col" class="num">Total</th></tr></thead>
                    <tbody id="restockRows"></tbody>
                </table>
            </div>
            <div class="modal-footer">
                <p class="muted" id="restockSplit" role="status"></p>
                <div class="restock-foot">
                    <div><label class="form-label" for="restockFrom">Who from?</label><input type="text" class="form-control" name="supplier" id="restockFrom" maxlength="190" autocomplete="off" list="supplierList" placeholder="Usual supplier" aria-describedby="restockSplit"></div>
                    <div><label class="form-label" for="expectedDate">Arrives</label><input type="date" class="form-control" name="expectedDate" id="expectedDate" required min="<?php echo localToday(); ?>" value="<?php echo date('Y-m-d', strtotime(localToday() . ' +7 days')); ?>"></div>
                    <p>Total <b id="restockTotal">$0.00</b></p>
                </div>
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Create order</button>
            </div>
        </form>
    </div>
</div>

<?php include 'includes/flash.php'; ?>
<script src="<?php echo asset('js/inventory.js'); ?>"></script>
</body>
</html>
