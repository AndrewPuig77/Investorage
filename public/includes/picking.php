<?php
// A pick list: what is left to collect, from which spots, and in what order to walk. Needs spots.php and route.php.

function pickRows($conn, $sql, $types, ...$values) {
    $stmt = $conn->prepare($sql);
    if ($types !== '') $stmt->bind_param($types, ...$values);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $rows;
}

// Several lists can be collected in one walk
const PICKS_AT_ONCE = 10;

// The PickIDs in "12" or "12,15" or a list of them, each once
function pickIDs($value) {
    $ids = array_filter(is_array($value) ? $value : explode(',', is_string($value) ? $value : ''), 'is_string');
    return array_slice(array_values(array_unique(array_filter(array_map('intval', $ids), fn($id) => $id > 0))), 0, PICKS_AT_ONCE);
}

// Everything the pick list page shows, or null when none of the lists is there (sent, cancelled, or someone else's)
function pickPlan($conn, $GroupID, array $pickIDs) {
    $in    = implode(',', array_map('intval', $pickIDs)) ?: '0';
    $lists = array_column(pickRows($conn, "SELECT p.*, r.userName, w.userName AS WhoName FROM PickLists p LEFT JOIN RoleAccess r ON r.UserID = p.UserID LEFT JOIN RoleAccess w ON w.UserID = p.AssignedTo AND w.GroupID = p.GroupID
        WHERE p.PickID IN ($in) AND p.GroupID = ? ORDER BY FIELD(p.PickID, $in)", "i", $GroupID), null, 'PickID');
    if (!$lists) {
        return null;
    }
    $in = implode(',', array_keys($lists));
    $items = array_column(pickRows($conn, "
        SELECT p.InventoryID, MIN(p.SKU) AS SKU, MIN(p.Name) AS Name, SUM(p.Quantity) AS Quantity, MIN(i.Stock) AS Stock, MIN(i.Barcode) AS Barcode, MIN(i.InventoryID) IS NOT NULL AS Exists_ FROM PickItems p
        LEFT JOIN Inventory i ON i.InventoryID = p.InventoryID AND i.GroupID = ? WHERE p.PickID IN ($in) GROUP BY p.InventoryID ORDER BY MIN(p.Name), p.InventoryID", "i", $GroupID), null, 'InventoryID');
    // Which list needs how many more of what
    $need = [];
    foreach (pickRows($conn, "SELECT p.PickID, p.InventoryID, p.Quantity - COALESCE((SELECT SUM(t.Quantity) FROM PickTakes t WHERE t.PickID = p.PickID AND t.InventoryID = p.InventoryID), 0) AS n
        FROM PickItems p WHERE p.PickID IN ($in) ORDER BY FIELD(p.PickID, $in)", "") as $row) {
        if ($row['n'] > 0) $need[(int) $row['InventoryID']][(int) $row['PickID']] = (int) $row['n'];
    }
    $areas     = array_column(pickRows($conn, "SELECT * FROM Areas WHERE GroupID = ?", "i", $GroupID), null, 'AreaID');
    $buildings = array_column(pickRows($conn, "SELECT * FROM Buildings WHERE GroupID = ? ORDER BY BuildingID", "i", $GroupID), null, 'BuildingID');
    $prefixes  = buildingPrefixes($conn, $GroupID);
    $spotNames = [];
    $spot = function ($row) use ($areas, $prefixes, &$spotNames) {
        $area = $areas[$row['AreaID']] ?? null;
        return ['id' => (int) $row['SpotID'], 'code' => ($prefixes[$row['BuildingID']] ?? '') . $row['Code'], 'short' => $row['Code'], 'building' => (int) $row['BuildingID'], 'area' => (int) $row['AreaID'],
            'bay' => (int) $row['Bay'], 'shelf' => (int) $row['Shelf'], 'place' => !$area ? '' : $area['Name'] . ($area['Kind'] === 'rack' ? ", bay {$row['Bay']}, shelf {$row['Shelf']}" : '')];
    };
    $none = ['id' => 0, 'code' => '', 'short' => '', 'building' => 0, 'area' => 0, 'bay' => 0, 'shelf' => 0, 'place' => ''];

    // What was taken so far, the latest last
    $done = [];
    $been = [];
    $taken = [];
    foreach (pickRows($conn, "
        SELECT t.InventoryID, t.SpotID AS TakenFrom, t.Quantity, s.* FROM (SELECT InventoryID, SpotID, SUM(Quantity) AS Quantity, MAX(TakenAt) AS TakenAt FROM PickTakes WHERE PickID IN ($in) GROUP BY InventoryID, SpotID) t LEFT JOIN Spots s ON s.SpotID = t.SpotID
        ORDER BY t.TakenAt, t.InventoryID, t.SpotID", "") as $row) {
        $id = (int) $row['InventoryID'];
        $taken[$id] = ($taken[$id] ?? 0) + (int) $row['Quantity'];
        $done[] = ['item' => $id, 'spot' => $row['SpotID'] === null ? ['id' => (int) $row['TakenFrom']] + $none : $spot($row), 'qty' => (int) $row['Quantity']];
    }

    // Someone who was at a spot and still needs more took all there was, so it isn't offered again
    foreach (pickRows($conn, "SELECT PickID, InventoryID, SpotID FROM PickTakes WHERE PickID IN ($in)", "") as $row) {
        if (isset($need[$row['InventoryID']][$row['PickID']])) $been[(int) $row['InventoryID']][(int) $row['SpotID']] = true;
    }

    // Where the rest is. What was already taken, for these lists or others, isn't on the shelf any more.
    $left = [];
    foreach ($items as $id => $item) {
        $rest = (int) $item['Quantity'] - ($taken[$id] ?? 0);
        if ($rest > 0) $left[$id] = $rest;
    }
    $free = [];
    if ($left) {
        $marks = implode(',', array_fill(0, count($left), '?'));
        $ids   = array_keys($left);
        $types = str_repeat('i', count($ids));
        $gone  = [];
        foreach (pickRows($conn, "SELECT InventoryID, SpotID, SUM(Quantity) AS n FROM PickTakes WHERE InventoryID IN ($marks) GROUP BY InventoryID, SpotID", $types, ...$ids) as $row) {
            $gone[$row['InventoryID']][$row['SpotID']] = (int) $row['n'];
        }
        $placed = [];
        foreach (pickRows($conn, "SELECT ss.InventoryID, ss.Quantity, s.* FROM SpotStock ss INNER JOIN Spots s ON s.SpotID = ss.SpotID WHERE s.GroupID = ? AND ss.InventoryID IN ($marks)", "i$types", $GroupID, ...$ids) as $row) {
            $id = (int) $row['InventoryID'];
            $placed[$id] = ($placed[$id] ?? 0) + (int) $row['Quantity'];
            $there = (int) $row['Quantity'] - ($gone[$id][$row['SpotID']] ?? 0);
            if ($there > 0 && !isset($been[$id][(int) $row['SpotID']])) $free[$id][] = ['spot' => $spot($row), 'there' => $there];
        }
        // Stay in the building that has most of the list, and in the one someone is already in
        $score = [];
        foreach ($done as $take) $score[$take['spot']['building']] = ($score[$take['spot']['building']] ?? 0) + 1;
        if ($done) $score[end($done)['spot']['building']] += count($items);
        foreach ($free as $spots) foreach (array_unique(array_map(fn($f) => $f['spot']['building'], $spots)) as $b) $score[$b] = ($score[$b] ?? 0) + 1;
        foreach ($left as $id => $rest) {
            $loose = (int) ($items[$id]['Stock'] ?? 0) - ($placed[$id] ?? 0) - ($gone[$id][0] ?? 0);
            if ($loose > 0 && !isset($been[$id][0])) $free[$id][] = ['spot' => $none, 'there' => $loose];
        }
    }
    $stops = [];
    $short = [];
    foreach ($left as $id => $rest) {
        while ($rest > 0 && !empty($free[$id])) {
            // One spot with enough beats several; the emptiest of those, then the fullest
            usort($free[$id], fn($a, $b) => [$a['spot']['id'] === 0, -($score[$a['spot']['building']] ?? 0), $a['there'] < $rest, $a['there'] < $rest ? -$a['there'] : $a['there'], $a['spot']['id']]
                <=> [$b['spot']['id'] === 0, -($score[$b['spot']['building']] ?? 0), $b['there'] < $rest, $b['there'] < $rest ? -$b['there'] : $b['there'], $b['spot']['id']]);
            $f = array_shift($free[$id]);
            $qty = min($rest, $f['there']);
            $stops[] = ['item' => $id, 'spot' => $f['spot'], 'qty' => $qty];
            $rest -= $qty;
        }
        if ($rest > 0) $short[$id] = $rest;
    }

    // The walk, building by building, carrying on from the last spot
    $here = $done ? end($done)['spot'] : $none;
    $byBuilding = [];
    foreach ($stops as $n => $stop) $byBuilding[$stop['spot']['building']][$n] = $stop;
    uksort($byBuilding, fn($a, $b) => [$a === 0, $a !== $here['building'], -count($byBuilding[$a]), $a] <=> [$b === 0, $b !== $here['building'], -count($byBuilding[$b]), $b]);
    $ordered = [];
    $route = null;
    $length = 0;
    foreach ($byBuilding as $b => $some) {
        if (!$b || !isset($buildings[$b])) {
            $ordered = array_merge($ordered, array_values($some));
            continue;
        }
        [$w, $d] = [(int) $buildings[$b]['Width'], (int) $buildings[$b]['Depth']];
        $mine  = array_filter($areas, fn($a) => (int) $a['BuildingID'] === $b);
        $racks = array_filter($mine, fn($a) => $a['Kind'] === 'rack');
        $end   = routeStart($mine, $w, $d);
        $start = $here['building'] === $b && isset($areas[$here['area']]) ? standAt($areas[$here['area']], $here['bay'], $racks, $w, $d) : $end;
        $walk  = walkRoute($racks, $w, $d, $start, $end, array_map(fn($s) => standAt($areas[$s['spot']['area']], $s['spot']['bay'], $racks, $w, $d), $some));
        foreach ($walk['order'] as $n) $ordered[] = $some[$n];
        $length += $walk['length'];
        $route = $route ?? ['building' => $b, 'legs' => $walk['legs'], 'back' => $walk['back'], 'sure' => $walk['sure'], 'at' => $start,
            'spots' => array_map(fn($n) => $some[$n]['spot'], $walk['order'])];
    }
    return ['lists' => $lists, 'need' => $need, 'items' => $items, 'stops' => $ordered, 'done' => $done, 'short' => $short, 'taken' => $taken, 'route' => $route, 'length' => $length,
        'buildings' => $buildings, 'areas' => $areas];
}

// Open lists with how far along each one is
function openPicks($conn, $GroupID, $limit = 50) {
    return pickRows($conn, "
        SELECT p.PickID, p.Destination, p.CreatedAt, p.AssignedTo, w.userName AS WhoName, COUNT(*) AS Items, SUM(i.Quantity) AS Units,
               (SELECT COALESCE(SUM(t.Quantity), 0) FROM PickTakes t WHERE t.PickID = p.PickID) AS Taken
        FROM PickLists p INNER JOIN PickItems i ON i.PickID = p.PickID LEFT JOIN RoleAccess w ON w.UserID = p.AssignedTo AND w.GroupID = p.GroupID
        WHERE p.GroupID = ? GROUP BY p.PickID, p.Destination, p.CreatedAt, p.AssignedTo, w.userName ORDER BY p.CreatedAt, p.PickID LIMIT " . (int) $limit, "i", $GroupID);
}

// Which batches to take, the first to expire first: "Take batch L1, expires Jan 3, 2027 first."
// $already were taken for this list before. Needs batches.php.
function pickBatches($conn, $inventoryID, $quantity, $already = 0) {
    $batches = itemBatches($conn, $inventoryID);
    $parts   = [];
    foreach ($batches as $batch) {
        if (isExpired($batch)) continue;
        $there   = max(0, $batch['Quantity'] - $already);
        $already = max(0, $already - $batch['Quantity']);
        $take    = min($quantity, $there);
        if ($take < 1) continue;
        $quantity -= $take;
        $parts[] = number_format($take) . ' from ' . lcfirst(batchName(['Code' => $batch['Code']] + $batch));
    }
    $text = $parts ? 'Take ' . implode('; then ', $parts) . '.' : '';
    return trim($text . (array_filter($batches, 'isExpired') ? ' Leave what has expired.' : ''));
}
