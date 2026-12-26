<?php
// warehouseMap.php - where things are: the whole site, one building, and a rack from the front.
// Every view is a plain link; assets/js/warehouse.js swaps the parts in place and draws the 3D.
require_once __DIR__ . '/includes/bootstrap.php';
include 'includes/connection.php';
include 'includes/indexElements.php';
include 'includes/spots.php';
include 'includes/codes.php';
include 'includes/scene.php';
include 'includes/sales.php';

if (!isset($_SESSION["userID"], $_SESSION["GroupID"])) {
    header("Location: logIn.php");
    exit();
}
const BAYS_AT_ONCE = 16;   // a longer rack is shown in parts

$GroupID    = (int) $_SESSION["GroupID"];
$text       = fn($key) => is_string($_GET[$key] ?? null) ? trim($_GET[$key]) : '';
$q          = $text('q');
$itemSku    = $text('item');
$areaID     = (int) $text('area');
$spotID     = (int) $text('spot');
$buildingID = (int) $text('building');
$show       = in_array($text('show'), ['empty', 'busy'], true) ? $text('show') : '';   // colours the shelves
$have       = $text('have');   // the building the browser has already drawn

$fetch = function ($sql, $types, ...$params) use ($conn) {
    $stmt = $conn->prepare($sql);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $rows;
};

$buildings = array_column($fetch("SELECT * FROM Buildings WHERE GroupID = ? ORDER BY BuildingID", "i", $GroupID), null, 'BuildingID');
$areas     = array_column($fetch("SELECT * FROM Areas WHERE GroupID = ? ORDER BY LENGTH(ShortCode), ShortCode, Name", "i", $GroupID), null, 'AreaID');
$prefixes  = buildingPrefixes($conn, $GroupID);
$spotName  = fn($s) => ($prefixes[$s['BuildingID']] ?? '') . $s['Code'];

// How full each rack is
$used = array_column($fetch("
    SELECT s.AreaID, COUNT(DISTINCT s.SpotID) AS Used FROM Spots s
    INNER JOIN SpotStock ss ON ss.SpotID = s.SpotID
    WHERE s.GroupID = ? GROUP BY s.AreaID
", "i", $GroupID), null, 'AreaID');

// What the search means: a spot's name, an exact SKU (what a scanner types), or words
$findSpot   = "SELECT SpotID, AreaID, BuildingID, Code, Bay, Shelf FROM Spots WHERE GroupID = ? AND";
$matches    = [];
$spotHits   = [];
$areaHits   = [];
$findItem   = "SELECT InventoryID, SKU, Name, Stock FROM Inventory WHERE GroupID = ? AND";
if ($itemSku !== '') {
    $matches = $fetch("$findItem SKU = ?", "is", $GroupID, $itemSku);
} elseif ($q !== '') {
    $spotHits = findSpots($conn, $GroupID, $q);
    if (!$spotHits) {
        $matches = $fetch("$findItem InventoryID IN (" . idsByCode($conn, $GroupID, $q) . ")", "i", $GroupID);
    }
    if (!$spotHits && !$matches) {
        $like     = '%' . addcslashes($q, '%_\\') . '%';
        $matches  = $fetch("$findItem (Name LIKE ? OR SKU LIKE ? OR Category LIKE ?) ORDER BY Name LIMIT 20", "isss", $GroupID, $like, $like, $like);
        $areaHits = array_slice(array_filter($areas, fn($a) => mb_stripos($a['Name'], $q) !== false || strcasecmp($a['ShortCode'] ?? '', $q) === 0), 0, 10);
    }
    if (count($spotHits) === 1 && !$spotID) {
        $spotID = (int) $spotHits[0]['SpotID'];
    }
}

// Where the matches are, the fullest spot first
$places = [];
$lit    = $spotHits;
if ($matches) {
    $ids  = array_column($matches, 'InventoryID');
    $rows = $fetch("
        SELECT ss.InventoryID, ss.Quantity, s.SpotID, s.AreaID, s.BuildingID, s.Code, s.Bay, s.Shelf
        FROM SpotStock ss INNER JOIN Spots s ON s.SpotID = ss.SpotID
        WHERE ss.InventoryID IN (" . implode(',', array_fill(0, count($ids), '?')) . ") ORDER BY ss.Quantity DESC
    ", str_repeat('i', count($ids)), ...$ids);
    foreach ($rows as $row) {
        $places[$row['InventoryID']][] = $row;
        $lit[] = $row;
    }
}
$litSpots     = array_flip(array_column($lit, 'SpotID'));
$litBuildings = array_count_values(array_column($lit, 'BuildingID'));

// Which building and rack to show
$spot = $spotID ? ($fetch("$findSpot SpotID = ?", "ii", $GroupID, $spotID)[0] ?? null) : null;
if ($spot) {
    $areaID = (int) $spot['AreaID'];
}
if (!isset($areas[$areaID])) {
    $areaID = 0;
    // One place for the search: go straight to it
    $searching = $q !== '' || $itemSku !== '';
    $here      = array_values(array_filter($lit, fn($s) => !$buildingID || (int) $s['BuildingID'] === $buildingID));
    if ($searching && $here && (count($litBuildings) === 1 || $buildingID) && count(array_unique(array_column($here, 'AreaID'))) === 1) {
        $areaID = (int) $here[0]['AreaID'];
    } elseif ($searching && !$lit && count($areaHits) === 1) {
        $areaID = (int) reset($areaHits)['AreaID'];
    } elseif ($searching && count($litBuildings) === 1) {
        $buildingID = (int) array_key_first($litBuildings);
    }
}
$area = $areas[$areaID] ?? null;
if ($area) {
    $buildingID = (int) $area['BuildingID'];
}
if (!isset($buildings[$buildingID])) {
    $buildingID = count($buildings) === 1 ? (int) array_key_first($buildings) : 0;
}
$building = $buildings[$buildingID] ?? null;

// The part of the rack to show, with the picked or found spot in it
$bayFrom   = 1;
$areaSpots = [];
$bayTo     = $area ? (int) $area['Bays'] : 0;
if ($area && $area['Kind'] === 'open' && !$spot) {
    $spot = $fetch("$findSpot AreaID = ?", "ii", $GroupID, $areaID)[0] ?? null;   // an open area is one spot
}
if ($area && $area['Kind'] === 'rack') {
    $want = (int) $text('bay');
    if (!$want) {
        $inRack = array_values(array_filter($lit, fn($s) => (int) $s['AreaID'] === $areaID));
        $want   = (int) ($spot['Bay'] ?? $inRack[0]['Bay'] ?? 1);
    }
    if ($area['Bays'] > BAYS_AT_ONCE) {
        $bayFrom = intdiv(max(1, min($want, (int) $area['Bays'])) - 1, BAYS_AT_ONCE) * BAYS_AT_ONCE + 1;
        $bayTo   = min((int) $area['Bays'], $bayFrom + BAYS_AT_ONCE - 1);
    }
    foreach ($fetch("
        SELECT s.SpotID, s.AreaID, s.BuildingID, s.Code, s.Bay, s.Shelf, COUNT(i.InventoryID) AS Items, COALESCE(SUM(ss.Quantity), 0) AS Units,
               MIN(i.Name) AS FirstName, COALESCE(MAX(i.Stock <= i.LowStockWarning), 0) AS Low
        FROM Spots s
        LEFT JOIN SpotStock ss ON ss.SpotID = s.SpotID
        LEFT JOIN Inventory i ON i.InventoryID = ss.InventoryID
        WHERE s.AreaID = ? AND s.Bay BETWEEN ? AND ?
        GROUP BY s.SpotID, s.AreaID, s.BuildingID, s.Code, s.Bay, s.Shelf
    ", "iii", $areaID, $bayFrom, $bayTo) as $s) {
        $areaSpots[$s['Bay']][$s['Shelf']] = $s;
    }
}
$spotItems = $spot ? $fetch("
    SELECT i.SKU, i.Name, i.Stock, i.LowStockWarning, ss.Quantity FROM SpotStock ss
    INNER JOIN Inventory i ON i.InventoryID = ss.InventoryID WHERE ss.SpotID = ? AND i.GroupID = ? ORDER BY i.Name
", "ii", $spot['SpotID'], $GroupID) : [];

// The index is already in the order of InventoryID, so this stops as soon as it has enough
$waiting = $areas ? $fetch("
    SELECT i.SKU, i.Name, i.Stock - COALESCE((SELECT SUM(ss.Quantity) FROM SpotStock ss WHERE ss.InventoryID = i.InventoryID), 0) AS Waiting
    FROM Inventory i FORCE INDEX (idx_group) WHERE i.GroupID = ?
    HAVING Waiting > 0 ORDER BY i.InventoryID DESC LIMIT 200
", "i", $GroupID) : [];

// What the 3D needs. Clicking around inside one building only sends what is picked.
$scene = [
    'building' => $building ? $buildingID : null,
    'pick'     => ['area' => $areaID ?: null, 'spot' => $spot && (int) $spot['AreaID'] === $areaID ? [(int) $spot['Bay'], (int) $spot['Shelf']] : null,
                   'lit' => array_map(fn($s) => [(int) $s['AreaID'], (int) $s['Bay'], (int) $s['Shelf']], $lit)],
];
$busy = $show === 'busy' ? busySpots($conn, $GroupID, $buildingID) : [];
if ($buildings && $have !== ($building ? (string) $buildingID : 'site') . $show) {
    $scene += mapScene($conn, $buildings, $areas, $buildingID, $litBuildings) + ['show' => $show, 'heat' => []];
    if ($show && !$building) {   // all of the site: a colour for each rack
        $racks = [];
        foreach ($busy as $s) $racks[$s['AreaID']] = ($racks[$s['AreaID']] ?? 0) + $s['Times'];
        arsort($racks);
        $scene['heat'] = $show === 'busy' ? array_map(fn($r) => [$r['id'], $r['Level']], withLevels(array_map(fn($id, $times) => ['id' => $id, 'Times' => $times], array_keys($racks), $racks)))
            : array_values(array_map(fn($a) => [(int) $a['AreaID'], (int) ceil(4 * (1 - min(1, ($used[$a['AreaID']]['Used'] ?? 0) / max(1, $a['Bays'] * $a['Shelves']))))], array_filter($areas, fn($a) => $a['Kind'] === 'rack')));
    } elseif ($show === 'busy') {
        $scene['heat'] = array_map(fn($s) => [(int) $s['AreaID'], (int) $s['Bay'], (int) $s['Shelf'], $s['Level']], $busy);
    }
}
$busyAt = array_column($busy, null, 'SpotID');
$conn->close();

$e     = fn($value) => htmlspecialchars((string) $value);
$n     = fn($value) => number_format((int) $value);
$url   = fn(array $changes) => $e('warehouseMap.php?' . http_build_query(array_filter(array_merge(['q' => $q, 'item' => $itemSku, 'show' => $show], $changes))));
$plain = fn(array $changes) => $e('warehouseMap.php?' . http_build_query($changes + ($show ? ['show' => $show] : [])));   // without the search
$many  = count($buildings) > 1;

// The zone a rack stands in, by its middle
$zoneOf = function ($a) use ($areas) {
    foreach ($areas as $z) {
        $x = $a['PosX'] + $a['Width'] / 2 - $z['PosX'];
        $y = $a['PosY'] + $a['Depth'] / 2 - $z['PosY'];
        if ($z['Kind'] === 'zone' && $z['BuildingID'] === $a['BuildingID'] && $x >= 0 && $y >= 0 && $x <= $z['Width'] && $y <= $z['Depth']) return $z['Name'];
    }
    return null;
};
$placeName = function ($s) use ($areas, $buildings, $many, $zoneOf) {
    $a = $areas[$s['AreaID']];
    $parts = [$a['Name']];
    if ($a['Kind'] === 'rack') {
        $parts[] = "bay {$s['Bay']}";
        $parts[] = "shelf {$s['Shelf']}" . ((int) $s['Shelf'] === (int) $a['Shelves'] && $a['Shelves'] > 1 ? ' (top)' : '');
    }
    if ($zone = $zoneOf($a)) $parts[] = $zone;
    if ($many) $parts[] = $buildings[$a['BuildingID']]['Name'];
    return implode(', ', $parts);
};
$moveButton = fn($label, $sku, $name, $from, $fromName, $max) => '<button type="button" class="btn-row move-btn" data-needs="stock" data-sku="' . $e($sku) . '" data-name="' . $e($name) . '" data-from="' . $e($from) . '" data-from-name="' . $e($fromName) . '" data-max="' . (int) $max . '" aria-label="' . $e("$label $name") . '">' . $e($label) . '</button>';

// "12 racks, 40% full"
$summary = function ($list) use ($used, $n) {
    $racks = array_filter($list, fn($a) => $a['Kind'] === 'rack');
    $spots = array_sum(array_map(fn($a) => $a['Bays'] * $a['Shelves'], $racks));
    $full  = array_sum(array_map(fn($a) => $used[$a['AreaID']]['Used'] ?? 0, $racks));
    return count($racks) === 1 ? "1 rack, $full of $spots spots used" : $n(count($racks)) . ' racks, ' . $n($full) . ' of ' . $n($spots) . ' spots used';
};
$here = $building ? array_filter($areas, fn($a) => (int) $a['BuildingID'] === $buildingID) : $areas;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php echo $head; ?>
    <title><?php echo $building && $many ? 'Map: ' . own($building['Name']) : 'Warehouse map'; ?> | Investorage</title>
    <link rel="stylesheet" href="<?php echo asset('css/map.css'); ?>">
</head>
<body class="new">
    <?php echo $navActive; ?>

    <?php if (!$areas && !$building || !$buildings): ?>
    <main class="page">
        <h1>Draw your warehouse once, then find anything in it</h1>
        <?php if (can('map')): ?>
            <p class="map-intro">Draw your building, add your racks at their real size, and say how many bays and shelves each one has. Every spot gets a name. You can have as many buildings as you need.</p>
            <p><a class="btn btn-primary btn-lg" href="editMap.php">Draw the map</a></p>
        <?php else: ?>
            <p class="map-intro">Nobody has drawn the map yet. Once they have, you can search for an item here and see which shelf it's on.</p>
        <?php endif; ?>
    </main>
    <?php else: ?>
    <main class="map" id="map">
        <div class="map-side" id="side">
            <div class="map-title">
                <h1><?php echo $building ? own($building['Name']) : 'Your site'; ?></h1>
                <?php if (can('map')): ?><a class="edit-link" href="editMap.php<?php echo $building ? '?building=' . $buildingID : ''; ?>">Change the map</a><?php endif; ?>
            </div>
            <p class="muted"><?php echo $building ? $summary($here) : count($buildings) . ' buildings, ' . $summary($areas); ?></p>
            <?php if ($building && $many): ?><a class="up" href="<?php echo $url(['building' => 0]); ?>" data-go>All buildings</a><?php endif; ?>

            <form class="map-search" role="search" method="get" action="warehouseMap.php">
                <label for="q">Find an item or a spot</label>
                <div>
                    <input class="form-control" type="search" id="q" name="q" value="<?php echo $e($q !== '' ? $q : ($matches[0]['Name'] ?? '')); ?>" placeholder="Name, SKU or spot" autocomplete="off" data-scan="an item or a shelf label">
                    <button type="submit" class="btn">Find</button><?php if ($show): ?><input type="hidden" name="show" value="<?php echo $show; ?>"><?php endif; ?>
                </div>
            </form>
            <?php $stay = array_filter(['spot' => $spotID, 'area' => $areaID, 'building' => $buildingID]); ?>
            <div class="map-show"><span id="showLabel">Color the shelves by</span>
                <div class="picks" role="group" aria-labelledby="showLabel"><?php foreach (['' => 'Stock', 'empty' => 'Empty', 'busy' => 'Busy'] as $value => $label): ?><a href="<?php echo $url(['show' => $value] + $stay); ?>" data-go data-show="<?php echo $value; ?>"<?php echo $show === $value ? ' aria-current="true"' : ''; ?>><?php echo $label; ?></a><?php endforeach; ?></div>
                <?php if ($show === 'busy'): ?><p class="scale"><span>Few trips</span><i class="heat-1"></i><i class="heat-2"></i><i class="heat-3"></i><i class="heat-4"></i><span>Many</span></p>
                <?php elseif ($show): ?><p class="scale"><i class="free"></i><span>Room for something</span></p><?php endif; ?>
            </div>

            <?php if (($q !== '' || $itemSku !== '') && !$matches && !$spotHits && !$areaHits && !$spot): ?>
                <p class="map-none" role="status">Nothing in your warehouse matches “<?php echo $e($q !== '' ? $q : $itemSku); ?>”.</p>
            <?php elseif ($matches || $areaHits || count($spotHits) > 1): ?>
            <ul class="found" aria-label="Where it is">
                <?php foreach ($matches as $m):
                    $itemPlaces = $places[$m['InventoryID']] ?? [];
                    $unplaced = (int) $m['Stock'] - array_sum(array_column($itemPlaces, 'Quantity'));
                ?>
                <li>
                    <b><?php echo own($m['Name']); ?></b> <span class="muted"><?php echo $e($m['SKU']); ?>, <?php echo $n($m['Stock']); ?> in stock</span>
                    <ul>
                        <?php foreach (array_slice($itemPlaces, 0, 12) as $p): ?>
                        <li><a class="spot" href="<?php echo $plain(['item' => $m['SKU'], 'spot' => $p['SpotID']]); ?>" data-go><?php echo $e($spotName($p)); ?></a>
                            <span><?php echo $n($p['Quantity']); ?> there</span>
                            <?php echo $moveButton('Move', $m['SKU'], $m['Name'], $p['SpotID'], $spotName($p), $p['Quantity']); ?></li>
                        <?php endforeach; ?>
                        <?php if (count($itemPlaces) > 12): ?><li class="muted">and <?php echo count($itemPlaces) - 12; ?> more spots, lit up on the map</li><?php endif; ?>
                        <?php if ($unplaced > 0): ?>
                        <li><span><?php echo $n($unplaced); ?> not put away yet</span>
                            <?php echo $moveButton('Put away', $m['SKU'], $m['Name'], '', 'not placed', $unplaced); ?></li>
                        <?php elseif (!$itemPlaces): ?>
                        <li class="muted">None in stock, so it isn't on a shelf.</li>
                        <?php endif; ?>
                    </ul>
                </li>
                <?php endforeach; ?>
                <?php foreach (count($spotHits) > 1 ? $spotHits : [] as $s): ?>
                <li><a class="spot" href="<?php echo $plain(['spot' => $s['SpotID']]); ?>" data-go><?php echo $e($spotName($s)); ?></a> <span class="muted"><?php echo $e($placeName($s)); ?></span></li>
                <?php endforeach; ?>
                <?php foreach ($areaHits as $a): ?>
                <li><a href="<?php echo $plain(['area' => $a['AreaID']]); ?>" data-go><b><?php echo own($a['Name']); ?></b></a><?php if ($many): ?> <span class="muted"><?php echo own($buildings[$a['BuildingID']]['Name']); ?></span><?php endif; ?></li>
                <?php endforeach; ?>
            </ul>
            <?php elseif ($show === 'busy'): ?>
            <section class="waiting" aria-labelledby="busyTitle">
                <h2 id="busyTitle"><?php echo $busy ? 'Most trips in ' . SPEED_DAYS . ' days' : 'Nothing was sent in ' . SPEED_DAYS . ' days'; ?></h2>
                <?php if ($busy): ?><ol>
                    <?php foreach (array_slice($busy, 0, 5) as $s): ?><li><a class="spot" href="<?php echo $plain(['spot' => $s['SpotID']]); ?>" data-go><?php echo $e($spotName($s)); ?></a><span><?php echo $n(ceil($s['Times'])), ceil($s['Times']) == 1 ? ' trip' : ' trips'; ?></span></li><?php endforeach; ?>
                </ol><p class="muted">Keep these at arm's height and close to where you pack.</p><?php else: ?><p class="muted">Once you send orders, you'll see here which shelves people go to most.</p><?php endif; ?>
            </section>
            <?php elseif ($show === 'empty' && ($free = array_filter(array_map(fn($a) => $a['Kind'] === 'rack' ? $a['Bays'] * $a['Shelves'] - ($used[$a['AreaID']]['Used'] ?? 0) : 0, $here)))): arsort($free); ?>
            <section class="waiting" aria-labelledby="freeTitle">
                <h2 id="freeTitle">Most room</h2>
                <ol><?php foreach (array_slice($free, 0, 5, true) as $id => $spots): ?><li><a href="<?php echo $plain(['area' => $id]); ?>" data-go><?php echo $e($areas[$id]['Name']), $many && !$building ? ', ' . $e($buildings[$areas[$id]['BuildingID']]['Name']) : ''; ?></a><span><?php echo $n($spots); ?> free</span></li><?php endforeach; ?></ol>
            </section>
            <?php elseif ($waiting && !$show): ?>
            <section class="waiting" aria-labelledby="waitingTitle">
                <h2 id="waitingTitle">Waiting to be put away</h2>
                <ul>
                    <?php foreach (array_slice($waiting, 0, 3) as $w): ?>
                    <li><span><b><?php echo $n($w['Waiting']); ?></b> <?php echo own($w['Name']); ?></span>
                        <?php echo $moveButton('Put away', $w['SKU'], $w['Name'], '', 'not placed', $w['Waiting']); ?></li>
                    <?php endforeach; ?>
                </ul>
                <?php if (count($waiting) > 3): ?><p class="muted">and <?php echo count($waiting) === 200 ? 'at least ' : ''; ?><?php echo count($waiting) - 3; ?> more. Search for one to put it away.</p><?php endif; ?>
            </section>
            <?php endif; ?>

            <?php if (!$building): ?>
            <ul class="places" aria-label="Buildings">
                <?php foreach ($buildings as $b): ?>
                <li><a href="<?php echo $url(['building' => $b['BuildingID']]); ?>" data-go><b><?php echo own($b['Name']); ?></b>
                    <span class="muted"><?php echo $summary(array_filter($areas, fn($a) => $a['BuildingID'] === $b['BuildingID'])); ?></span></a></li>
                <?php endforeach; ?>
            </ul>
            <?php elseif ($here): ?>
            <form class="jump" method="get" action="warehouseMap.php">
                <label for="jump">Go to a rack</label>
                <select class="form-select" id="jump" name="area">
                    <option value="">Choose one</option>
                    <?php foreach ($here as $a): ?><option value="<?php echo (int) $a['AreaID']; ?>"<?php echo (int) $a['AreaID'] === $areaID ? ' selected' : ''; ?>><?php echo own($a['Name']); ?></option><?php endforeach; ?>
                </select>
                <noscript><button class="btn btn-secondary">Go</button></noscript>
            </form>
            <?php endif; ?>
        </div>

        <div class="map-view" id="view">
            <canvas id="scene" aria-hidden="true"></canvas><canvas id="names" aria-hidden="true"></canvas>
            <div class="plan" id="plan">
                <?php   // The same map as links, for browsers without 3D
                $boxes = $building ? $here : $buildings;
                $width = $building ? $building['Width'] : max(array_map(fn($b) => $b['SiteX'] + $b['Width'], $buildings));
                $depth = $building ? $building['Depth'] : max(array_map(fn($b) => $b['SiteY'] + $b['Depth'], $buildings));
                ?>
                <div style="aspect-ratio: <?php echo $width; ?> / <?php echo $depth; ?>">
                    <?php foreach ($boxes as $id => $box):
                        [$x, $y] = $building ? [$box['PosX'], $box['PosY']] : [$box['SiteX'], $box['SiteY']]; ?>
                    <a class="<?php echo $building ? $box['Kind'] : 'open'; ?>" href="<?php echo $url([$building ? 'area' : 'building' => $id]); ?>"<?php echo $building && $id === $areaID ? ' aria-current="true"' : ''; ?> title="<?php echo own($box['Name']); ?>"
                       style="left: <?php echo $x / $width * 100; ?>%; top: <?php echo $y / $depth * 100; ?>%; width: <?php echo $box['Width'] / $width * 100; ?>%; height: <?php echo $box['Depth'] / $depth * 100; ?>%"><?php echo own($building && $box['Kind'] === 'rack' ? $box['ShortCode'] : $box['Name']); ?></a>
                    <?php endforeach; ?>
                </div>
            </div>
            <div class="map-tools" id="tools" role="group" aria-label="View" hidden>
                <button type="button" data-do="in" aria-label="Zoom in">+</button>
                <button type="button" data-do="out" aria-label="Zoom out">&minus;</button>
                <button type="button" data-do="right" aria-label="Turn"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M19 5v5h-5M18.5 10a7.5 7.5 0 1 0 .6 5"/></svg></button>
                <button type="button" data-do="all">See it all</button>
                <button type="button" data-do="flat" aria-pressed="false">From above</button>
            </div>
        </div>

        <section class="map-panel" id="panel" aria-label="What is in it"<?php echo $area ? '' : ' hidden'; ?>>
            <?php if ($area): ?>
            <div class="panel-top"><h2><?php echo own($area['Name']); ?></h2><a href="<?php echo $url(['building' => $buildingID]); ?>" data-go data-close>Close</a></div>
            <?php $zone = $area['Kind'] === 'zone' ? null : $zoneOf($area); ?>
            <?php if ($area['Kind'] === 'zone'):
                $inside = array_filter($here, fn($a) => $a['Kind'] !== 'zone' && $zoneOf($a) === $area['Name']); ?>
                <p class="muted"><?php echo $summary($inside); ?></p>
                <ul class="in"><?php foreach ($inside as $a): ?><li><a href="<?php echo $url(['area' => $a['AreaID']]); ?>" data-go><?php echo own($a['Name']); ?></a><span><?php echo $n($used[$a['AreaID']]['Used'] ?? 0), ' of ', $n($a['Bays'] * $a['Shelves']); ?></span></li><?php endforeach; ?></ul>
            <?php elseif ($area['Kind'] === 'rack'): ?>
                <p class="muted"><?php echo $n($used[$areaID]['Used'] ?? 0), ' of ', $n($area['Bays'] * $area['Shelves']), ' spots used', $zone ? ', ' . $e($zone) : ''; ?></p>
                <?php if ($area['Bays'] > BAYS_AT_ONCE): ?>
                <nav class="bays" aria-label="Bays">
                    <?php if ($bayFrom > 1): ?><a href="<?php echo $url(['area' => $areaID, 'bay' => $bayFrom - 1]); ?>" data-go>Before</a><?php else: ?><span></span><?php endif; ?>
                    <b>Bays <?php echo $bayFrom, ' to ', $bayTo, ' of ', (int) $area['Bays']; ?></b>
                    <?php if ($bayTo < $area['Bays']): ?><a href="<?php echo $url(['area' => $areaID, 'bay' => $bayTo + 1]); ?>" data-go>After</a><?php else: ?><span></span><?php endif; ?>
                </nav>
                <?php endif; ?>
                <div class="rack-scroll" tabindex="0" role="group" aria-label="Shelves of <?php echo own($area['Name']); ?>, from the front">
                    <div class="rack" style="--bays: <?php echo $bayTo - $bayFrom + 1; ?>">
                        <?php for ($shelf = (int) $area['Shelves']; $shelf >= 1; $shelf--): ?>
                            <div class="shelf-no"><?php echo $shelf; ?></div>
                            <?php for ($bay = $bayFrom; $bay <= $bayTo; $bay++):
                                $s = $areaSpots[$bay][$shelf] ?? null;
                                if (!$s) { echo '<div class="cell"></div>'; continue; }
                                $what = $s['Items'] > 1 ? $s['Items'] . ' items' : $s['FirstName'];
                                $heat = $show === 'busy' ? ($busyAt[$s['SpotID']] ?? null) : null;
                                if ($heat) $what = $n(ceil($heat['Times'])) . (ceil($heat['Times']) == 1 ? ' trip' : ' trips');
                            ?><a class="cell<?php echo isset($litSpots[$s['SpotID']]) ? ' lit' : '', $s['Items'] ? ' full' : '', $s['Low'] && !$show ? ' low' : '', $show ? ' plain' : '', $heat ? ' heat-' . $heat['Level'] : '', $show === 'empty' && !$s['Items'] ? ' free' : ''; ?>" href="<?php echo $url(['spot' => $s['SpotID']]); ?>" data-go data-at="<?php echo "$bay/$shelf"; ?>"<?php echo $spot && $spot['SpotID'] === $s['SpotID'] ? ' aria-current="true"' : ''; ?>><b><?php echo own($s['Code']); ?></b><span><?php echo $s['Items'] ? ($what === $s['FirstName'] ? own($what) : $e($what)) . '<span class="visually-hidden">, ' . $n($s['Units']) . ($s['Low'] ? ', low on stock' : '') . '</span>' : ($show === 'empty' ? 'Empty' : '<span class="visually-hidden">Empty</span>'); ?></span></a><?php endfor; ?>
                        <?php endfor; ?>
                        <div class="corner"></div>
                        <?php for ($bay = $bayFrom; $bay <= $bayTo; $bay++): ?><div class="bay-no"><?php echo $bay; ?></div><?php endfor; ?>
                    </div>
                </div>
                <p><a href="labels.php?area=<?php echo $areaID; ?>">Print shelf labels</a></p>
                <?php if (!$spot): ?><p class="muted">Shelves go up, bays go across. Choose a spot to see what's in it.</p><?php endif; ?>
            <?php endif; ?>

            <?php if ($spot): ?>
            <div class="spot-panel" id="spot">
                <h3><?php echo $e($spotName($spot)); ?></h3>
                <p class="muted"><?php echo $e($placeName($spot)); ?></p>
                <?php if ($spotItems): ?>
                <ul class="in">
                    <?php foreach ($spotItems as $i): ?>
                    <li><span><b><?php echo $n($i['Quantity']); ?></b> <a href="<?php echo $plain(['item' => $i['SKU'], 'spot' => $spot['SpotID']]); ?>" data-go><?php echo own($i['Name']); ?></a>
                        <?php if ($i['Stock'] <= $i['LowStockWarning']): ?><span class="pill pill-low"><?php echo $n($i['Stock']); ?> left in total</span><?php endif; ?></span>
                        <?php echo $moveButton('Move', $i['SKU'], $i['Name'], $spot['SpotID'], $spotName($spot), $i['Quantity']); ?></li>
                    <?php endforeach; ?>
                </ul>
                <?php else: ?><p>Nothing here yet.</p><?php endif; ?>

                <?php if ($waiting && can('stock')): ?>
                <details>
                <summary>Put something here</summary>
                <form action="actions/moveStock.php" method="post" class="put-here">
                    <?php echo csrfField(); ?>
                    <input type="hidden" name="to" value="<?php echo (int) $spot['SpotID']; ?>">
                    <label>Item
                        <select class="form-select" name="sku" id="putSku">
                            <?php foreach ($waiting as $w): ?><option value="<?php echo $e($w['SKU']); ?>" data-max="<?php echo (int) $w['Waiting']; ?>"><?php echo own($w['Name']); ?> (<?php echo $n($w['Waiting']); ?> waiting)</option><?php endforeach; ?>
                        </select></label>
                    <label>How many <input class="form-control" type="number" inputmode="numeric" name="amount" id="putAmount" min="1" step="1" value="<?php echo (int) $waiting[0]['Waiting']; ?>" required></label>
                    <button type="submit" class="btn">Put here</button>
                </form>
                </details>
                <?php endif; ?>

                <?php if (can('map')): ?>
                <details>
                    <summary>Rename this spot</summary>
                    <form action="actions/renameSpot.php" method="post" class="rename">
                        <?php echo csrfField(); ?>
                        <input type="hidden" name="spot" value="<?php echo (int) $spot['SpotID']; ?>">
                        <label>Name on the shelf label <input class="form-control" type="text" name="code" maxlength="40" value="<?php echo own($spot['Code']); ?>" required></label>
                        <button type="submit" class="btn btn-secondary">Rename</button>
                    </form>
                </details>
                <?php endif; ?>
            </div>
            <?php endif; ?>
            <?php endif; ?>
        </section>
        <p class="visually-hidden" id="said" role="status"></p>
        <script type="application/json" id="mapData"><?php echo json_encode($scene, JSON_HEX_TAG | JSON_HEX_AMP); ?></script>
    </main>

    <dialog id="moveDialog" aria-labelledby="moveTitle">
        <form action="actions/moveStock.php" method="post">
            <?php echo csrfField(); ?>
            <input type="hidden" name="sku" id="moveSku">
            <input type="hidden" name="from" id="moveFrom">
            <h2 id="moveTitle"></h2>
            <p class="muted" id="moveNote"></p>
            <label>Which spot? Type it or scan its label
                <input class="form-control" type="text" name="toName" id="moveTo" list="spotList" autocomplete="off" autocapitalize="characters" maxlength="60" required data-scan="the shelf label" data-scan-fill></label>
            <datalist id="spotList"></datalist>
            <p class="muted" id="moveHint" role="status"></p>
            <label>How many <input class="form-control" type="number" inputmode="numeric" name="amount" id="moveAmount" min="1" step="1" required></label>
            <div class="dialog-actions">
                <button type="submit" class="btn btn-secondary" name="off" value="1" id="moveOff" formnovalidate>Take off the map</button>
                <button type="button" class="btn btn-secondary" id="moveCancel">Cancel</button>
                <button type="submit" class="btn btn-primary" id="moveGo">Move</button>
            </div>
        </form>
    </dialog>
    <script src="<?php echo asset('js/three.min.js'); ?>"></script>
    <script src="<?php echo asset('js/sitemodel.js'); ?>"></script>
    <script src="<?php echo asset('js/warehouse.js'); ?>"></script>
    <?php endif; ?>
    <?php include 'includes/flash.php'; ?>
</body>
</html>
