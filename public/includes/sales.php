<?php
// How fast items go out and how long suppliers take, to work out how much to order

const SPEED_DAYS = 90;   // looks back this far
const USUAL_WAIT = 7;    // days until a delivery comes, when nobody knows yet

// What went out per day of each of these SKUs: [small-letter SKU => units a day]. Counts what was sent and
// what was adjusted as "used or sold". Something new counts from its first sale, but from two weeks at least.
function dailySales($conn, $GroupID, array $skus) {
    if (!$skus) {
        return [];
    }
    $skus  = array_values($skus);
    $marks = implode(',', array_fill(0, count($skus), '?'));
    $stmt  = $conn->prepare("
        SELECT SKU, SUM(units) AS units, DATEDIFF(NOW(), MIN(day)) AS days FROM (
            SELECT oi.SKU, oi.QuantityExported AS units, o.ExportDate AS day FROM ExportOrderItems oi
            INNER JOIN ExportOrders o ON o.ExportOrderID = oi.ExportOrderID
            WHERE oi.SKU IN ($marks) AND o.GroupID = ? AND o.ExportDate > NOW() - INTERVAL " . SPEED_DAYS . " DAY
            UNION ALL
            SELECT l.SKU, SUBSTRING_INDEX(SUBSTRING_INDEX(l.NewValue, 'took out ', -1), ',', 1) + 0, l.CreatedAt FROM inventory_log l
            INNER JOIN RoleAccess r ON r.UserID = l.User_Id
            WHERE l.SKU IN ($marks) AND r.GroupID = ? AND l.ChangeType = 'adjust' AND l.NewValue LIKE '%(took out %, used or sold%' AND l.CreatedAt > NOW() - INTERVAL " . SPEED_DAYS . " DAY
        ) gone GROUP BY SKU");
    $types = str_repeat('s', count($skus)) . 'i';
    $stmt->bind_param($types . $types, ...[...$skus, $GroupID, ...$skus, $GroupID]);
    $stmt->execute();
    $speeds = [];
    foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $row) {
        $speeds[mb_strtolower($row['SKU'])] = round($row['units'] / min(SPEED_DAYS, max(14, (int) $row['days'])), 4);
    }
    $stmt->close();
    return $speeds;
}

// Days between ordering and arriving, by supplier: what someone filled in, or the average of the last year.
// Suppliers nobody knows it of are left out.
function deliveryDays($conn, array $contactIDs) {
    $ids = implode(',', array_unique(array_filter(array_map('intval', $contactIDs))));
    if ($ids === '') {
        return [];
    }
    $days = [];
    foreach ($conn->query("SELECT ContactID, AVG(GREATEST(0, DATEDIFF(DateCompleted, OrderDate))) AS days FROM Orders
        WHERE ContactID IN ($ids) AND OrderStatus = 'complete' AND DateCompleted IS NOT NULL AND OrderDate > NOW() - INTERVAL 1 YEAR GROUP BY ContactID") as $row) {
        $days[$row['ContactID']] = (int) ceil($row['days']);
    }
    foreach ($conn->query("SELECT ContactID, LeadDays FROM Contacts WHERE ContactID IN ($ids) AND LeadDays IS NOT NULL") as $row) {
        $days[$row['ContactID']] = (int) $row['LeadDays'];
    }
    return $days;
}

// How often someone goes to each spot to collect something, from the orders of the last while: [[SpotID, AreaID, Bay, Shelf,
// times, level 1 to 4], ...], the busiest first. An item in several spots counts for a part of each. $buildingID 0 is all of them.
function busySpots($conn, $GroupID, $buildingID = 0) {
    $stmt = $conn->prepare("
        SELECT s.SpotID, s.AreaID, s.Bay, s.Shelf, s.BuildingID, s.Code, SUM(t.Times / (SELECT COUNT(*) FROM SpotStock x WHERE x.InventoryID = i.InventoryID)) AS Times
        FROM (SELECT oi.SKU, COUNT(*) AS Times FROM ExportOrders o INNER JOIN ExportOrderItems oi ON oi.ExportOrderID = o.ExportOrderID
              WHERE o.GroupID = ? AND o.ExportDate > NOW() - INTERVAL " . SPEED_DAYS . " DAY GROUP BY oi.SKU) t
        INNER JOIN Inventory i ON i.SKU = t.SKU AND i.GroupID = ?
        INNER JOIN SpotStock ss ON ss.InventoryID = i.InventoryID INNER JOIN Spots s ON s.SpotID = ss.SpotID
        WHERE ? IN (0, s.BuildingID) GROUP BY s.SpotID, s.AreaID, s.Bay, s.Shelf, s.BuildingID, s.Code ORDER BY Times DESC, s.SpotID");
    $stmt->bind_param("iii", $GroupID, $GroupID, $buildingID);
    $stmt->execute();
    $spots = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return withLevels($spots);
}

// Adds Level to rows sorted by Times: the top tenth is 4, then 3 up to three in ten, 2 up to six in ten, and 1. The same Times is the same level,
// and a few trips are never "many".
function withLevels(array $rows) {
    $all = count($rows);
    foreach ($rows as $n => &$row) {
        $same = $n && ceil($rows[$n - 1]['Times']) === ceil($row['Times']);
        $row['Level'] = $same ? $rows[$n - 1]['Level'] : min((int) ceil($row['Times']), 4 - ($n >= $all * .1) - ($n >= $all * .3) - ($n >= $all * .6));
    }
    unset($row);
    return $rows;
}

// "about 12 a week"
function speedText($perDay) {
    return match (true) {
        $perDay >= 1.5     => 'about ' . number_format(round($perDay)) . ' a day',
        $perDay * 7 >= 1.5 => 'about ' . number_format(round($perDay * 7)) . ' a week',
        default            => 'about ' . max(1, (int) round($perDay * 30)) . ' a month',
    };
}
