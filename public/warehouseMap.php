<?php
// warehouseMap.php - where things are: the warehouse from above, and a rack from the front
require_once __DIR__ . '/includes/bootstrap.php';
include 'includes/connection.php';
include 'includes/indexElements.php';

if (!isset($_SESSION["userID"], $_SESSION["GroupID"])) {
    header("Location: logIn.php");
    exit();
}
$GroupID = $_SESSION["GroupID"];
$isAdmin = strtolower($_SESSION['Role'] ?? '') === 'admin';
$text    = fn($key) => is_string($_GET[$key] ?? null) ? trim($_GET[$key]) : '';
$q       = $text('q');
$itemSku = $text('item');
$areaID  = (int) $text('area');
$spotID  = (int) $text('spot');

$fetch = function ($sql, $types, ...$params) use ($conn) {
    $stmt = $conn->prepare($sql);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $rows;
};

$areas = array_column($fetch("SELECT * FROM Areas WHERE GroupID = ? ORDER BY GridY, GridX", "i", $GroupID), null, 'AreaID');
$spots = array_column($fetch("
    SELECT s.SpotID, s.AreaID, s.Code, s.Bay, s.Shelf, COUNT(i.InventoryID) AS Items,
           COALESCE(SUM(ss.Quantity), 0) AS Units, MIN(i.Name) AS FirstName,
           COALESCE(SUM(i.Stock <= i.LowStockWarning), 0) AS LowItems
    FROM Spots s
    LEFT JOIN SpotStock ss ON ss.SpotID = s.SpotID
    LEFT JOIN Inventory i ON i.InventoryID = ss.InventoryID
    WHERE s.GroupID = ?
    GROUP BY s.SpotID, s.AreaID, s.Code, s.Bay, s.Shelf
    ORDER BY s.AreaID, s.Bay, s.Shelf
", "i", $GroupID), null, 'SpotID');

// What the search means: a spot's name, an exact SKU (what a scanner types), or words
$matches = [];
if ($itemSku !== '') {
    $matches = $fetch("SELECT InventoryID, SKU, Name, Stock FROM Inventory WHERE GroupID = ? AND SKU = ?", "is", $GroupID, $itemSku);
} elseif ($q !== '') {
    foreach ($spots as $spot) {
        if (strcasecmp($spot['Code'], $q) === 0) {
            $spotID = (int) $spot['SpotID'];
        }
    }
    if (!$spotID) {
        $matches = $fetch("SELECT InventoryID, SKU, Name, Stock FROM Inventory WHERE GroupID = ? AND SKU = ?", "is", $GroupID, $q);
        if (!$matches) {
            $like = '%' . addcslashes($q, '%_\\') . '%';
            $matches = $fetch("SELECT InventoryID, SKU, Name, Stock FROM Inventory WHERE GroupID = ? AND (Name LIKE ? OR SKU LIKE ? OR Category LIKE ?) ORDER BY Name LIMIT 20", "isss", $GroupID, $like, $like, $like);
        }
    }
}

// Where the matches are
$litSpots = [];
$places   = [];
if ($matches) {
    $ids = array_column($matches, 'InventoryID');
    $rows = $fetch("SELECT InventoryID, SpotID, Quantity FROM SpotStock WHERE InventoryID IN (" . implode(',', array_fill(0, count($ids), '?')) . ") ORDER BY Quantity DESC", str_repeat('i', count($ids)), ...$ids);
    foreach ($rows as $row) {
        if (!isset($spots[$row['SpotID']])) continue;
        $places[$row['InventoryID']][] = $row;
        $litSpots[$row['SpotID']] = true;
    }
}
$litAreas = [];
foreach (array_keys($litSpots) as $id) {
    $litAreas[$spots[$id]['AreaID']] = true;
}

// Which area to show from the front
$spot = $spots[$spotID] ?? null;
if ($spot) {
    $areaID = (int) $spot['AreaID'];
} elseif (!isset($areas[$areaID])) {
    $areaID = 0;
    if ($litSpots) {
        $areaID = (int) $spots[array_key_first($litSpots)]['AreaID'];
    }
}
$area      = $areas[$areaID] ?? null;
$areaSpots = [];
$areaStats = [];
foreach ($spots as $s) {
    if ((int) $s['AreaID'] === $areaID) $areaSpots[$s['Bay']][$s['Shelf']] = $s;
    $areaStats[$s['AreaID']]['spots'] = ($areaStats[$s['AreaID']]['spots'] ?? 0) + 1;
    $areaStats[$s['AreaID']]['used']  = ($areaStats[$s['AreaID']]['used'] ?? 0) + ($s['Items'] > 0 ? 1 : 0);
    $areaStats[$s['AreaID']]['low']   = ($areaStats[$s['AreaID']]['low'] ?? 0) + (int) $s['LowItems'];
}
if ($area && $area['Kind'] === 'open' && !$spot) {
    $spot = $areaSpots[1][1] ?? null; // an open area is one spot, so show what's in it
}

$spotItems = $spot ? $fetch("
    SELECT i.SKU, i.Name, i.Stock, i.LowStockWarning, ss.Quantity FROM SpotStock ss
    INNER JOIN Inventory i ON i.InventoryID = ss.InventoryID WHERE ss.SpotID = ? AND i.GroupID = ? ORDER BY i.Name
", "ii", $spot['SpotID'], $GroupID) : [];

$waiting = $fetch("
    SELECT i.SKU, i.Name, i.Stock - COALESCE(SUM(ss.Quantity), 0) AS Waiting
    FROM Inventory i LEFT JOIN SpotStock ss ON ss.InventoryID = i.InventoryID
    WHERE i.GroupID = ?
    GROUP BY i.InventoryID, i.SKU, i.Name, i.Stock
    HAVING Waiting > 0 ORDER BY i.InventoryID DESC LIMIT 200
", "i", $GroupID);
$conn->close();

$e   = fn($value) => htmlspecialchars((string) $value);
$url = function (array $changes) use ($q, $itemSku) {
    return 'warehouseMap.php?' . http_build_query(array_filter(array_merge(['q' => $q, 'item' => $itemSku], $changes)));
};
$placeName = function ($s) use ($areas) {
    $a = $areas[$s['AreaID']];
    return $a['Kind'] === 'rack' ? "{$a['Name']}, bay {$s['Bay']}, shelf {$s['Shelf']}" . ((int) $s['Shelf'] === (int) $a['Shelves'] && $a['Shelves'] > 1 ? ' (top)' : '') : $a['Name'];
};
$moveButton = function ($label, $sku, $name, $from, $fromName, $max) use ($e) {
    return '<button type="button" class="rd-link move-btn" data-sku="' . $e($sku) . '" data-name="' . $e($name) . '" data-from="' . $e($from) . '" data-from-name="' . $e($fromName) . '" data-max="' . (int) $max . '" aria-label="' . $e("$label $name") . '">' . $e($label) . '</button>';
};

// Crop the drawing to the part that is used
if ($areas) {
    $x0 = min(array_column($areas, 'GridX'));
    $y0 = min(array_column($areas, 'GridY'));
    $cols = max(array_map(fn($a) => $a['GridX'] + $a['GridW'], $areas)) - $x0;
    $rows = max(array_map(fn($a) => $a['GridY'] + $a['GridH'], $areas)) - $y0;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php echo $head; ?>
    <title>Warehouse map | Investorage</title>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Barlow:wght@400;600&family=Barlow+Condensed:wght@600;700&display=swap">
    <link rel="stylesheet" href="assets/css/redesign.css">
</head>
<body class="rd">
    <?php echo $navActive; ?>

    <main class="rd-page">
        <header class="map-head">
            <h1>Warehouse map</h1>
            <?php if ($isAdmin && $areas): ?><a class="rd-btn" href="editMap.php">Change the map</a><?php endif; ?>
        </header>

        <?php if (!$areas): ?>
        <section class="map-empty">
            <h2>Draw your warehouse once, then find anything in it</h2>
            <?php if ($isAdmin): ?>
                <p>Add your racks and open areas as boxes, seen from above. Say how many bays and shelves each rack has, and every spot gets a name.</p>
                <a class="rd-btn solid" href="editMap.php">Draw the map</a>
            <?php else: ?>
                <p>Your admin hasn't drawn the map yet. Once they have, you can search for an item here and see which shelf it's on.</p>
            <?php endif; ?>
        </section>
        <?php else: ?>

        <form class="map-search" role="search" method="get" action="warehouseMap.php">
            <label for="q">Find an item or a spot</label>
            <div>
                <input type="search" id="q" name="q" value="<?php echo $e($q !== '' ? $q : ($matches[0]['Name'] ?? '')); ?>" placeholder="Name, SKU or spot, like B-2-3" autocomplete="off">
                <button type="submit" class="rd-btn solid">Find</button>
            </div>
        </form>

        <?php if (($q !== '' || $itemSku !== '') && !$matches && !$spot): ?>
            <p class="map-none" role="status">Nothing in your warehouse matches “<?php echo $e($q !== '' ? $q : $itemSku); ?>”.</p>
        <?php elseif ($matches): ?>
        <ul class="found" aria-label="Where it is">
            <?php foreach ($matches as $m):
                $itemPlaces = $places[$m['InventoryID']] ?? [];
                $unplaced = (int) $m['Stock'] - array_sum(array_column($itemPlaces, 'Quantity'));
            ?>
            <li>
                <div class="found-item"><b><?php echo $e($m['Name']); ?></b> <span><?php echo $e($m['SKU']); ?>, <?php echo number_format((int) $m['Stock']); ?> in stock</span></div>
                <ul>
                    <?php foreach ($itemPlaces as $p): $s = $spots[$p['SpotID']]; ?>
                    <li><a href="<?php echo $e($url(['item' => $m['SKU'], 'q' => '', 'spot' => $s['SpotID']])); ?>"><b><?php echo $e($s['Code']); ?></b></a>
                        <span><?php echo number_format((int) $p['Quantity']); ?> on <?php echo $e($placeName($s)); ?></span>
                        <?php echo $moveButton('Move', $m['SKU'], $m['Name'], $s['SpotID'], $s['Code'], $p['Quantity']); ?></li>
                    <?php endforeach; ?>
                    <?php if ($unplaced > 0): ?>
                    <li><span><?php echo number_format($unplaced); ?> not put away yet</span>
                        <?php echo $moveButton('Put away', $m['SKU'], $m['Name'], '', 'not placed', $unplaced); ?></li>
                    <?php elseif (!$itemPlaces): ?>
                    <li><span>None in stock, so it isn't on a shelf.</span></li>
                    <?php endif; ?>
                </ul>
            </li>
            <?php endforeach; ?>
        </ul>
        <?php endif; ?>

        <div class="map-layout">
            <section aria-labelledby="fromAbove">
                <h2 id="fromAbove">From above</h2>
                <div class="floor" style="aspect-ratio: <?php echo $cols; ?> / <?php echo max($rows, $cols / 3); ?>">
                    <?php foreach ($areas as $a):
                        $stats = $areaStats[$a['AreaID']] ?? ['spots' => 0, 'used' => 0, 'low' => 0];
                        $lit = isset($litAreas[$a['AreaID']]);
                        $label = $a['Name'] . ', ' . ($a['Kind'] === 'rack' ? "{$stats['used']} of {$stats['spots']} spots used" : ($stats['used'] ? 'in use' : 'empty'))
                            . ($stats['low'] ? ", {$stats['low']} low on stock" : '') . ($lit ? ', has what you searched for' : '');
                        $gridRows = max($rows, $cols / 3);
                    ?>
                    <a class="area <?php echo $a['Kind']; ?><?php echo $lit ? ' lit' : ''; ?><?php echo $a['GridH'] > $a['GridW'] * 1.5 ? ' tall' : ''; ?>" href="<?php echo $e($url(['area' => $a['AreaID']])); ?>#front"
                       <?php echo (int) $a['AreaID'] === $areaID ? 'aria-current="true"' : ''; ?> aria-label="<?php echo $e($label); ?>"
                       style="left: <?php echo ($a['GridX'] - $x0) / $cols * 100; ?>%; top: <?php echo ($a['GridY'] - $y0) / $gridRows * 100; ?>%; width: <?php echo $a['GridW'] / $cols * 100; ?>%; height: <?php echo $a['GridH'] / $gridRows * 100; ?>%">
                        <b><?php echo $e($a['Kind'] === 'rack' ? $a['ShortCode'] : $a['Name']); ?></b>
                        <?php if ($stats['low']): ?><i class="low-dot" aria-hidden="true"></i><?php endif; ?>
                    </a>
                    <?php endforeach; ?>
                </div>
                <p class="map-key"><?php if ($litAreas): ?><span class="key lit"></span> has what you searched for<?php endif; ?> <span class="low-dot"></span> something is low on stock</p>
            </section>

            <section aria-labelledby="front" class="front">
                <?php if (!$area): ?>
                    <h2 id="front">From the front</h2>
                    <p>Search for an item, or choose a rack on the map, to see its shelves.</p>
                <?php else: ?>
                    <h2 id="front"><?php echo $e($area['Name']); ?><?php echo $area['Kind'] === 'rack' ? ', from the front' : ''; ?></h2>
                    <?php if ($area['Kind'] === 'rack'): ?>
                    <div class="rack-scroll" tabindex="0" role="group" aria-label="Shelves of <?php echo $e($area['Name']); ?>">
                        <div class="rack" style="--bays: <?php echo (int) $area['Bays']; ?>">
                            <?php for ($shelf = (int) $area['Shelves']; $shelf >= 1; $shelf--): ?>
                                <div class="shelf-no"><span>Shelf</span> <?php echo $shelf; ?></div>
                                <?php for ($bay = 1; $bay <= $area['Bays']; $bay++):
                                    $s = $areaSpots[$bay][$shelf] ?? null;
                                    if (!$s) { echo '<div class="cell"></div>'; continue; }
                                    $lit = isset($litSpots[$s['SpotID']]);
                                    $what = '';
                                    if ($lit) {
                                        foreach ($matches as $m) {
                                            foreach ($places[$m['InventoryID']] ?? [] as $p) {
                                                if ((int) $p['SpotID'] === (int) $s['SpotID'] && $what === '') $what = $m['Name'] . '|' . number_format((int) $p['Quantity']);
                                            }
                                        }
                                    } elseif ($s['Items'] > 0) {
                                        $what = $s['FirstName'] . '|' . ($s['Items'] > 1 ? '+ ' . ($s['Items'] - 1) . ' more' : number_format((int) $s['Units']));
                                    }
                                    [$whatName, $whatCount] = $what === '' ? ['', ''] : [substr($what, 0, strrpos($what, '|')), substr($what, strrpos($what, '|') + 1)];
                                ?>
                                <a class="cell<?php echo $lit ? ' lit' : ''; ?><?php echo $s['Items'] ? ' full' : ''; ?>" href="<?php echo $e($url(['spot' => $s['SpotID']])); ?>#spot"
                                   <?php echo $spot && $spot['SpotID'] === $s['SpotID'] ? 'aria-current="true"' : ''; ?>
                                   aria-label="<?php echo $e("{$s['Code']}, bay $bay, shelf $shelf: " . ($whatName !== '' ? "$whatName, $whatCount" : 'empty')); ?>">
                                    <span class="code"><?php echo $e($s['Code']); ?></span>
                                    <?php if ($whatName !== ''): ?><b><?php echo $e($whatName); ?></b><span><?php echo $e($whatCount); ?></span><?php else: ?><span class="none">Empty</span><?php endif; ?>
                                </a>
                                <?php endfor; ?>
                            <?php endfor; ?>
                            <div></div>
                            <?php for ($bay = 1; $bay <= $area['Bays']; $bay++): ?><div class="bay-no">Bay <?php echo $bay; ?></div><?php endfor; ?>
                        </div>
                    </div>
                    <?php endif; ?>

                    <?php if ($spot): ?>
                    <div class="spot-panel" id="spot">
                        <h3><?php echo $e($spot['Code']); ?></h3>
                        <p class="where"><?php echo $e($placeName($spot)); ?></p>
                        <?php if ($spotItems): ?>
                        <ul>
                            <?php foreach ($spotItems as $i): ?>
                            <li><span class="n"><?php echo number_format((int) $i['Quantity']); ?></span>
                                <span class="what"><a href="<?php echo $e($url(['q' => '', 'item' => $i['SKU'], 'spot' => $spot['SpotID']])); ?>"><?php echo $e($i['Name']); ?></a>
                                <?php if ($i['Stock'] <= $i['LowStockWarning']): ?><em>Low: <?php echo (int) $i['Stock']; ?> left in total</em><?php endif; ?></span>
                                <?php echo $moveButton('Move', $i['SKU'], $i['Name'], $spot['SpotID'], $spot['Code'], $i['Quantity']); ?></li>
                            <?php endforeach; ?>
                        </ul>
                        <?php else: ?><p>Nothing here yet.</p><?php endif; ?>

                        <?php if ($waiting): ?>
                        <form action="actions/moveStock.php" method="post" class="put-here">
                            <?php echo csrfField(); ?>
                            <input type="hidden" name="to" value="<?php echo (int) $spot['SpotID']; ?>">
                            <label>Put here
                                <select name="sku" id="putSku">
                                    <?php foreach ($waiting as $w): ?><option value="<?php echo $e($w['SKU']); ?>" data-max="<?php echo (int) $w['Waiting']; ?>"><?php echo $e($w['Name']); ?> (<?php echo number_format((int) $w['Waiting']); ?> waiting)</option><?php endforeach; ?>
                                </select></label>
                            <label>How many <input type="number" inputmode="numeric" name="amount" id="putAmount" min="1" step="1" value="<?php echo (int) $waiting[0]['Waiting']; ?>" required></label>
                            <button type="submit" class="rd-btn">Put here</button>
                        </form>
                        <?php endif; ?>

                        <?php if ($isAdmin): ?>
                        <details>
                            <summary>Rename this spot</summary>
                            <form action="actions/renameSpot.php" method="post" class="rename">
                                <?php echo csrfField(); ?>
                                <input type="hidden" name="spot" value="<?php echo (int) $spot['SpotID']; ?>">
                                <label>Name on the shelf label <input type="text" name="code" maxlength="40" value="<?php echo $e($spot['Code']); ?>" required></label>
                                <button type="submit" class="rd-btn">Rename</button>
                            </form>
                        </details>
                        <?php endif; ?>
                    </div>
                    <?php elseif ($area['Kind'] === 'rack'): ?>
                        <p>Choose a spot to see everything in it.</p>
                    <?php endif; ?>
                <?php endif; ?>
            </section>
        </div>

        <?php if ($waiting): ?>
        <section class="waiting" aria-labelledby="waitingTitle">
            <h2 id="waitingTitle">Waiting to be put away</h2>
            <ul>
                <?php foreach (array_slice($waiting, 0, 10) as $w): ?>
                <li><span class="n"><?php echo number_format((int) $w['Waiting']); ?></span> <span class="what"><?php echo $e($w['Name']); ?> <small><?php echo $e($w['SKU']); ?></small></span>
                    <?php echo $moveButton('Put away', $w['SKU'], $w['Name'], '', 'not placed', $w['Waiting']); ?></li>
                <?php endforeach; ?>
            </ul>
            <?php if (count($waiting) > 10): ?><p>and <?php echo count($waiting) === 200 ? 'at least ' : ''; ?><?php echo count($waiting) - 10; ?> more items. Search for one to put it away.</p><?php endif; ?>
        </section>
        <?php endif; ?>

        <dialog id="moveDialog" aria-labelledby="moveTitle">
            <form action="actions/moveStock.php" method="post">
                <?php echo csrfField(); ?>
                <input type="hidden" name="sku" id="moveSku">
                <input type="hidden" name="from" id="moveFrom">
                <h2 id="moveTitle"></h2>
                <p id="moveNote"></p>
                <label>Where to
                    <select name="to" id="moveTo" required>
                        <option value="" data-unplaced>Not placed (take it off the map)</option>
                        <?php foreach ($areas as $a): ?>
                        <optgroup label="<?php echo $e($a['Name']); ?>">
                            <?php foreach ($spots as $s): if ($s['AreaID'] !== $a['AreaID']) continue; ?>
                            <option value="<?php echo (int) $s['SpotID']; ?>"><?php echo $e($s['Code']); ?><?php echo $s['Items'] ? '' : ' (empty)'; ?></option>
                            <?php endforeach; ?>
                        </optgroup>
                        <?php endforeach; ?>
                    </select></label>
                <label>How many <input type="number" inputmode="numeric" name="amount" id="moveAmount" min="1" step="1" required></label>
                <div class="dialog-actions">
                    <button type="button" class="rd-btn" id="moveCancel">Cancel</button>
                    <button type="submit" class="rd-btn solid">Move</button>
                </div>
            </form>
        </dialog>
        <?php endif; ?>
    </main>

    <?php include 'includes/flash.php'; ?>
    <script>
    document.addEventListener('DOMContentLoaded', function () {
        const dialog = document.getElementById('moveDialog');
        if (!dialog) return;
        const $ = function (id) { return document.getElementById(id); };
        document.querySelectorAll('.move-btn').forEach(function (button) {
            button.addEventListener('click', function () {
                const d = button.dataset;
                $('moveSku').value = d.sku;
                $('moveFrom').value = d.from;
                $('moveTitle').textContent = (d.from ? 'Move ' : 'Put away ') + d.name;
                $('moveNote').textContent = d.from ? d.max + ' in ' + d.fromName : d.max + ' waiting';
                $('moveAmount').max = d.max;
                $('moveAmount').value = d.max;
                // Never offer the place it is already in
                const options = Array.from($('moveTo').options);
                options.forEach(function (o) { o.hidden = o.disabled = o.value === d.from; });
                $('moveTo').value = (options.find(function (o) { return o.value && !o.disabled && o.textContent.includes('(empty)'); })
                    || options.find(function (o) { return !o.disabled && o.value; }) || options[0]).value;
                dialog.showModal();
                $('moveTo').focus();
            });
        });
        $('moveCancel').addEventListener('click', function () { dialog.close(); });

        const putSku = $('putSku');
        if (putSku) {
            const sync = function () {
                const max = putSku.selectedOptions[0].dataset.max;
                $('putAmount').max = max;
                $('putAmount').value = max;
            };
            putSku.addEventListener('change', sync);
            sync();
        }

        // On a long rack, bring the lit shelf into view
        const rack = document.querySelector('.rack-scroll');
        const cell = document.querySelector('.cell[aria-current], .cell.lit');
        if (rack && cell) rack.scrollLeft = cell.offsetLeft - (rack.clientWidth - cell.offsetWidth) / 2;
    });
    </script>
    <?php echo $footer; ?>
</body>
</html>
