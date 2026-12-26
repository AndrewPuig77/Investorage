<?php
// startCount.php - makes a stock count: a rack, a category, what wasn't counted the longest, ticked items, or everything
require_once __DIR__ . '/../includes/bootstrap.php';
include '../includes/connection.php';
include '../includes/picking.php';
include '../includes/jobs.php';

if (!isset($_SESSION["userID"], $_SESSION["GroupID"])) {
    header("Location: ../logIn.php");
    exit();
}
const COUNT_MOST = 5000;
$User_Id = (int) $_SESSION["userID"];
$GroupID = (int) $_SESSION["GroupID"];
$text    = fn($key) => is_string($_POST[$key] ?? null) ? trim($_POST[$key]) : '';
$what    = $text('what');

function backToCounts($error) {
    header("Location: ../stockCounts.php?error=" . urlencode($error));
    exit();
}
$rows = function ($sql, $types, ...$values) use ($conn) {
    $stmt = $conn->prepare($sql);
    $stmt->bind_param($types, ...$values);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $rows;
};

$where  = '';       // which items, or which area
$types  = '';
$values = [];
$loose  = true;     // also what isn't in a spot
switch ($what) {
    case 'area':
        $area = $rows("SELECT a.AreaID, a.Name, b.Name AS Building, (SELECT COUNT(*) FROM Buildings WHERE GroupID = a.GroupID) AS Many FROM Areas a INNER JOIN Buildings b ON b.BuildingID = a.BuildingID WHERE a.AreaID = ? AND a.GroupID = ? AND a.Kind <> 'zone'", 'ii', (int) $text('area'), $GroupID)[0] ?? null;
        if (!$area) backToCounts('Choose a rack to count.');
        $name  = $area['Name'] . ($area['Many'] > 1 ? ", {$area['Building']}" : '');
        $where = ' AND s.AreaID = ?';
        [$types, $values, $loose] = ['i', [$area['AreaID']], false];
        break;
    case 'category':
        $name = $text('category');
        if ($name === '') backToCounts('Choose a category to count.');
        $where = ' AND i.Category = ?';
        [$types, $values] = ['s', [$name]];
        break;
    case 'regular':   // the count that comes round by itself; the first to start it sets the next date
        $regular = regularCount($conn, $GroupID);
        if (!$regular || !$regular['due']) backToCounts($regular ? 'Someone started that count already.' : 'The regular count is off.');
    case 'old':
        $n = $what === 'regular' ? $regular['items'] : max(1, min(200, (int) $text('number')));
        // Never counted comes first
        $ids = array_column($rows("SELECT InventoryID FROM Inventory WHERE GroupID = ? ORDER BY CountedAt, InventoryID LIMIT $n", 'i', $GroupID), 'InventoryID');
        if (!$ids) backToCounts('There is nothing to count yet.');
        $name  = count($ids) . ' items not counted lately';
        $where = ' AND i.InventoryID IN (' . implode(',', array_map('intval', $ids)) . ')';
        break;
    case 'items':
        $skus = array_slice(array_values(array_unique(array_filter((array) ($_POST['selected'] ?? []), 'is_string'))), 0, 500);
        if (!$skus) backToCounts('Tick the items to count first.');
        $where = ' AND i.SKU IN (' . implode(',', array_fill(0, count($skus), '?')) . ')';
        [$types, $values] = [str_repeat('s', count($skus)), $skus];
        $name  = count($skus) === 1 ? ($rows("SELECT Name FROM Inventory WHERE GroupID = ? AND SKU = ?", 'is', $GroupID, $skus[0])[0]['Name'] ?? 'One item') : count($skus) . ' items';
        break;
    case 'all':
        $name = 'Everything';
        break;
    default:
        backToCounts('Choose what to count.');
}
$name = mb_substr($name, 0, 120);

$inSpots = "FROM SpotStock ss INNER JOIN Spots s ON s.SpotID = ss.SpotID INNER JOIN Inventory i ON i.InventoryID = ss.InventoryID WHERE i.GroupID = ?$where";
$notPut  = "FROM Inventory i WHERE i.GroupID = ?$where AND (i.Stock > (SELECT COALESCE(SUM(p.Quantity), 0) FROM SpotStock p WHERE p.InventoryID = i.InventoryID) OR NOT EXISTS (SELECT 1 FROM SpotStock p WHERE p.InventoryID = i.InventoryID))";
$places  = (int) $rows("SELECT COUNT(*) AS n $inSpots", "i$types", $GroupID, ...$values)[0]['n']
         + ($loose ? (int) $rows("SELECT COUNT(*) AS n $notPut", "i$types", $GroupID, ...$values)[0]['n'] : 0);
if (!$places) {
    backToCounts($what === 'area' ? "$name is empty, so there is nothing to count." : 'Nothing matches that, so there is nothing to count.');
}
if ($places > COUNT_MOST) {
    backToCounts('That is ' . number_format($places) . ' places to count. Take a smaller part, up to ' . number_format(COUNT_MOST) . ' at a time.');
}

$conn->begin_transaction();
if ($what === 'regular') {
    $name  = $regular['name'];
    $today = localToday();
    $next  = date('Y-m-d', strtotime("$today +{$regular['every']} days"));
    $claim = $conn->prepare("UPDATE WarehouseGroups SET CountNextOn = ? WHERE GroupID = ? AND (CountNextOn IS NULL OR CountNextOn <= ?)");
    $claim->bind_param("sis", $next, $GroupID, $today);
    $claim->execute();
    if (!$claim->affected_rows) backToCounts('Someone started that count already.');
}
$add = $conn->prepare("INSERT INTO StockCounts (GroupID, Name, UserID) VALUES (?, ?, ?)");
$add->bind_param("isi", $GroupID, $name, $User_Id);
$add->execute();
$countID = $add->insert_id;
foreach ($loose ? ["ss.SpotID $inSpots", "0 $notPut"] : ["ss.SpotID $inSpots"] as $part) {
    $fill = $conn->prepare("INSERT INTO CountLines (CountID, InventoryID, SpotID) SELECT ?, i.InventoryID, $part");
    $fill->bind_param("ii$types", $countID, $GroupID, ...$values);
    $fill->execute();
}
$conn->commit();
header("Location: ../stockCount.php?id=$countID");
exit();
