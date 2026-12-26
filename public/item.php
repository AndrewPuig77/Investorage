<?php
// item.php - one item (?sku= or a scanned ?code=): how much, where, big buttons to change it, and everything that happened to it
require_once __DIR__ . '/includes/bootstrap.php';
include 'includes/connection.php';
include 'includes/indexElements.php';
include 'includes/spots.php';
include 'includes/codes.php';
include 'includes/batches.php';
include 'includes/sales.php';
include 'includes/suggest.php';
include 'includes/history.php';
include 'includes/photos.php';

if (!isset($_SESSION["userID"], $_SESSION["GroupID"])) {
    header("Location: logIn.php");
    exit();
}
$GroupID = (int) $_SESSION["GroupID"];
$_GET    = array_filter($_GET, 'is_string');
$sku     = trim($_GET['sku'] ?? '');
$code    = trim($_GET['code'] ?? '');
$rows    = function ($sql, $types, ...$values) use ($conn) {
    $stmt = $conn->prepare($sql);
    $stmt->bind_param($types, ...$values);
    $stmt->execute();
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
};
if ($code !== '') {
    $found = $rows("SELECT SKU FROM Inventory WHERE GroupID = ? AND InventoryID IN (" . idsByCode($conn, $GroupID, $code) . ") LIMIT 2", "i", $GroupID);
    // Not a code of one item: maybe a name, a word or a shelf, which the list can search for
    header("Location: " . (count($found) === 1 ? (isset($_GET['back']) && can('stock') ? 'takeBack.php?' : 'item.php?') . http_build_query(['sku' => $found[0]['SKU']]) : 'searchInventory.php?' . http_build_query(['search' => $code])));
    exit();
}
$item = $sku === '' ? null : $rows("SELECT i.*, c.Name AS Supplier FROM Inventory i LEFT JOIN Contacts c ON c.ContactID = i.SupplierID AND c.GroupID = i.GroupID AND c.Removed = 0 WHERE i.SKU = ? AND i.GroupID = ?", "si", $sku, $GroupID)[0] ?? null;
if (!$item) {
    header("Location: searchInventory.php?error=" . urlencode($sku === '' ? 'Choose an item first.' : "There is no item $sku in your warehouse any more."));
    exit();
}
$id    = (int) $item['InventoryID'];
$sku   = $item['SKU'];
$stock = (int) $item['Stock'];
$low   = (int) $item['LowStockWarning'];

$prefixes = buildingPrefixes($conn, $GroupID);
$spots    = array_map(fn($s) => ['id' => (int) $s['SpotID'], 'code' => ($prefixes[$s['BuildingID']] ?? '') . $s['Code'], 'qty' => (int) $s['Quantity']],
    $rows("SELECT s.SpotID, s.BuildingID, s.Code, ss.Quantity FROM SpotStock ss INNER JOIN Spots s ON s.SpotID = ss.SpotID WHERE ss.InventoryID = ? ORDER BY ss.Quantity DESC, s.SpotID", "i", $id));
$loose    = $stock - array_sum(array_column($spots, 'qty'));
$places   = [...$spots, ...($loose > 0 || !$spots ? [['id' => '', 'code' => 'Not put away', 'qty' => $loose]] : [])];
$hasMap   = (bool) $rows("SELECT 1 FROM Spots WHERE GroupID = ? LIMIT 1", "i", $GroupID);
$batches  = itemBatches($conn, $id);
$promised = (int) $rows("SELECT COALESCE(SUM(Quantity), 0) AS n FROM PickItems WHERE InventoryID = ?", "i", $id)[0]['n'];
$coming   = $rows("SELECT o.OrderID, o.UserID, o.ExpectedDeliveryDate, SUM(oi.Quantity) AS units FROM OrderItems oi INNER JOIN Orders o ON o.OrderID = oi.OrderID AND o.OrderStatus = 'pending'
    INNER JOIN RoleAccess r ON r.UserID = o.UserID AND r.GroupID = ? WHERE oi.SKU = ? GROUP BY o.OrderID, o.UserID, o.ExpectedDeliveryDate ORDER BY o.ExpectedDeliveryDate IS NULL, o.ExpectedDeliveryDate LIMIT 5", "is", $GroupID, $sku);
$perDay   = dailySales($conn, $GroupID, [$sku])[mb_strtolower($sku)] ?? 0;
$suggested = can('stock') && $hasMap ? suggestSpots($conn, $GroupID, $id, $item['Category']) : [];

$kind    = isset(CHANGE_KINDS[$_GET['kind'] ?? '']) ? $_GET['kind'] : '';
$before  = max(0, (int) ($_GET['before'] ?? 0));
$history = itemHistory($conn, $GroupID, $sku, $kind, $before);
$more    = count($history) > 25;
$photos  = photosOf($conn, $GroupID, 'item', [$sku])[$sku] ?? [];
$history = array_slice($history, 0, 25);
$conn->close();

$h    = fn($text) => htmlspecialchars((string) $text);
$url  = fn($query) => $h('item.php?' . http_build_query(['sku' => $sku] + $query));
$day  = fn($value) => date(date('Y', strtotime($value)) === date('Y') ? 'M j' : 'M j, Y', strtotime($value));
$days = $perDay ? (int) floor(max(0, $stock - $promised) / $perDay) : null;
$do   = in_array($_GET['do'] ?? '', ['move', 'count', 'in', 'out'], true) ? $_GET['do'] : '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <?php echo $head; ?>
  <title><?php echo own($item['Name']); ?> | Investorage</title>
  <link rel="stylesheet" href="<?php echo asset('css/item.css'); ?>">
</head>
<body class="new">
<?php echo $navActive; ?>

<main class="page item-page" data-do="<?php echo $do; ?>">
  <header class="page-header">
    <div class="titles">
      <a class="back-link" href="searchInventory.php"><i class="fas fa-arrow-left" aria-hidden="true"></i> Inventory</a>
      <h1><?php echo own($item['Name']); ?></h1>
      <p class="muted"><?php echo own(implode(', ', array_filter([$sku, $item['Category']], fn($part) => (string) $part !== ''))); ?></p>
    </div>
    <form class="next-item" action="item.php" method="get" role="search">
      <input class="form-control" type="search" name="code" aria-label="Another item" placeholder="Another item" autocomplete="off" data-scan="the next item" required>
    </form>
  </header>

  <div class="item-grid">
    <div class="item-main">
      <section class="item-stock" aria-label="How much there is">
        <p class="big"><b><?php echo number_format($stock); ?></b> in stock <?php if ($stock <= $low + 10): ?><span class="pill <?php echo $stock <= $low ? 'pill-low">Low' : 'pill-watch">Getting low'; ?></span><?php endif; ?></p>
        <?php if ($promised): ?><p><?php echo number_format($promised); ?> of them <?php echo $promised === 1 ? 'is' : 'are'; ?> promised to orders being collected.</p><?php endif; ?>
        <ul class="places">
          <?php foreach ($places as $place): ?>
          <li><?php if ($place['id'] === ''): ?><span><?php echo $place['code']; ?></span><?php else: ?><a class="spot" href="warehouseMap.php?<?php echo $h(http_build_query(['item' => $sku])); ?>"><?php echo own($place['code']); ?><span class="visually-hidden">, show it on the map</span></a><?php endif; ?> <b><?php echo number_format($place['qty']); ?></b></li>
          <?php endforeach; ?>
        </ul>
      </section>

      <section class="item-do" data-needs="stock" aria-label="Change it">
        <div class="big-buttons" role="group" aria-label="What do you want to do?">
          <?php if ($hasMap && $stock): ?><button type="button" data-open="move" aria-expanded="false" aria-controls="do-move">Move</button><?php endif; ?>
          <button type="button" data-open="count" aria-expanded="false" aria-controls="do-count">Count</button>
          <button type="button" data-open="out" aria-expanded="false" aria-controls="do-out"<?php echo $stock ? '' : ' disabled'; ?>>Take out</button>
          <button type="button" data-open="in" aria-expanded="false" aria-controls="do-in">Put in</button>
        </div>

        <?php if ($hasMap && $stock): ?>
        <form class="panel panel-pad do-form" id="do-move" action="actions/moveStock.php" method="post">
          <?php echo csrfField(); ?><input type="hidden" name="sku" value="<?php echo $h($sku); ?>"><input type="hidden" name="back" value="item">
          <h2>Move it</h2>
          <div><label class="form-label" for="moveFrom">From</label><select class="form-select" id="moveFrom" name="from"><?php foreach (array_reverse($places) as $place): if ($place['qty'] > 0): ?><option value="<?php echo $place['id']; ?>" data-qty="<?php echo $place['qty']; ?>"><?php echo own($place['code']), ' (', number_format($place['qty']), ')'; ?></option><?php endif; endforeach; ?></select></div>
          <div><label class="form-label" for="moveTo">To</label><input class="form-control" id="moveTo" name="toName" maxlength="60" required autocomplete="off" placeholder="Scan or type the shelf" data-scan="the shelf's label" data-scan-fill>
            <?php if ($suggested): ?><p class="hints"><span class="muted">Good places:</span> <?php foreach ($suggested as $spot): ?><button type="button" class="hint" data-fill="moveTo" data-value="<?php echo own($spot['code']); ?>"><b><?php echo own($spot['code']); ?></b> <?php echo $h($spot['why']); ?></button> <?php endforeach; ?></p><?php endif; ?></div>
          <div><label class="form-label" for="moveAmount">How many</label><div class="stepper"><button type="button" data-step="-1" aria-label="One fewer">&minus;</button><input type="number" id="moveAmount" name="amount" inputmode="numeric" min="1" step="1" required><button type="button" data-step="1" aria-label="One more">+</button><button type="button" class="all" data-all>All</button></div></div>
          <button class="btn btn-primary">Move</button>
        </form>
        <?php endif; ?>

        <form class="panel panel-pad do-form" id="do-count" action="actions/adjustStock.php" method="post">
          <?php echo csrfField(); ?><input type="hidden" name="sku" value="<?php echo $h($sku); ?>"><input type="hidden" name="return" value="<?php echo $h(http_build_query(['item' => $sku])); ?>"><input type="hidden" name="direction" value="set"><input type="hidden" name="reason" value="Count correction">
          <h2>Count it</h2>
          <?php if (count($places) > 1 || $spots): ?><div><label class="form-label" for="countSpot">Where</label><select class="form-select" id="countSpot" name="spot"><?php foreach ($places as $place): ?><option value="<?php echo $place['id']; ?>"><?php echo own($place['code']); ?></option><?php endforeach; ?></select></div><?php endif; ?>
          <div><label class="form-label" for="countAmount">How many are there now?</label><div class="stepper"><button type="button" data-step="-1" aria-label="One fewer">&minus;</button><input type="number" id="countAmount" name="amount" inputmode="numeric" min="0" step="1" required><button type="button" data-step="1" aria-label="One more">+</button></div></div>
          <button class="btn btn-primary">Save the count</button>
        </form>

        <?php foreach (['out' => ['Take out', ['Used or sold', 'Damaged or lost', 'Expired', 'Count correction']], 'in' => ['Put in', ['Returned', 'Count correction']]] as $way => [$label, $reasons]): ?>
        <form class="panel panel-pad do-form" id="do-<?php echo $way; ?>" action="actions/adjustStock.php" method="post">
          <?php echo csrfField(); ?><input type="hidden" name="sku" value="<?php echo $h($sku); ?>"><input type="hidden" name="return" value="<?php echo $h(http_build_query(['item' => $sku])); ?>"><input type="hidden" name="direction" value="<?php echo $way; ?>">
          <h2><?php echo $label; ?></h2>
          <div><label class="form-label" for="<?php echo $way; ?>Amount">How many</label><div class="stepper"><button type="button" data-step="-1" aria-label="One fewer">&minus;</button><input type="number" id="<?php echo $way; ?>Amount" name="amount" inputmode="numeric" min="1" step="1" value="1" required><button type="button" data-step="1" aria-label="One more">+</button></div></div>
          <?php if ($spots): ?><div><label class="form-label" for="<?php echo $way; ?>Spot">Where</label><select class="form-select" id="<?php echo $way; ?>Spot" name="spot"><?php foreach ($places as $place): ?><option value="<?php echo $place['id']; ?>"><?php echo own($place['code']), ' (', number_format($place['qty']), ')'; ?></option><?php endforeach; if ($way === 'in' && $loose <= 0): ?><option value="">Not put away</option><?php endif; ?></select></div><?php endif; ?>
          <?php if ($batches): ?><div><label class="form-label" for="<?php echo $way; ?>Batch">Which batch</label><select class="form-select" id="<?php echo $way; ?>Batch" name="batch"><option value=""><?php echo $way === 'out' ? 'The one to use first' : 'Not in a batch'; ?></option><?php foreach ($batches as $batch): ?><option value="<?php echo (int) $batch['BatchID']; ?>"><?php echo $h(batchName($batch)), ' (', number_format($batch['Quantity']), ')', isExpired($batch) ? ', expired' : ''; ?></option><?php endforeach; ?></select></div><?php endif; ?>
          <div><label class="form-label" for="<?php echo $way; ?>Reason">Why</label><select class="form-select" id="<?php echo $way; ?>Reason" name="reason"><?php foreach ($reasons as $reason): ?><option><?php echo $reason; ?></option><?php endforeach; ?></select></div>
          <button class="btn btn-primary"><?php echo $label; ?></button>
        </form>
        <?php endforeach; ?>
      </section>

      <section class="item-history" id="history" aria-labelledby="historyTitle">
        <h2 id="historyTitle">What happened to it</h2>
        <nav class="history-kinds" aria-label="Show"><a href="<?php echo $url([]); ?>#history"<?php echo $kind === '' ? ' aria-current="true"' : ''; ?>>Everything</a><?php foreach (CHANGE_KINDS as $key => [$label]): ?><a href="<?php echo $url(['kind' => $key]); ?>#history"<?php echo $kind === $key ? ' aria-current="true"' : ''; ?>><?php echo $label; ?></a><?php endforeach; ?></nav>
        <?php if ($history): ?>
        <ol class="sheet timeline">
          <?php foreach ($history as $row): $was = trim((string) $row['OldValue']); ?>
          <li><b><?php echo CHANGE_NAMES[$row['ChangeType']] ?? $h($row['ChangeType']); ?></b><div><p><?php echo $h(changeText($row['ChangeType'], $row['NewValue'])); ?></p><?php if ($was !== '' && $row['ChangeType'] !== 'add'): ?><p class="muted">Before: <?php echo $h($was); ?></p><?php endif; ?></div><span class="muted"><?php echo own($row['userName']); ?><br><time datetime="<?php echo timeHere($row['CreatedAt'], 'c'); ?>"><?php echo dayHere($row['CreatedAt']), timeHere($row['CreatedAt'], ', H:i'); ?></time></span></li>
          <?php endforeach; ?>
        </ol>
        <p class="more"><?php if ($before): ?><a href="<?php echo $url(array_filter(['kind' => $kind])); ?>#history">Newest</a><?php endif; if ($more): ?><a href="<?php echo $url(array_filter(['kind' => $kind]) + ['before' => end($history)['LogID']]); ?>#history">Older</a><?php endif; ?></p>
        <?php else: ?><p class="muted"><?php echo $before ? 'That is all of it.' : ($kind ? 'Nothing like that yet.' : 'Nothing yet.'); ?></p><?php endif; ?>
      </section>
    </div>

    <aside class="item-side" aria-label="Details">
      <?php if ($photos || can('stock')) echo photoStrip('item', $sku, $photos, $item['Name'], can('stock')); ?>
      <dl class="panel panel-pad facts">
        <div><dt>Sells</dt><dd><?php echo $perDay ? $h(speedText($perDay)) : 'nothing in 3 months'; ?><?php if ($days !== null && $stock): ?><small>Enough for about <?php echo $days === 1 ? '1 day' : number_format($days) . ' days'; ?></small><?php endif; ?></dd></div>
        <div><dt>Warns at</dt><dd><?php echo number_format($low); ?></dd></div>
        <div><dt>Price</dt><dd>$<?php echo number_format((float) $item['SalesPrice'], 2); ?><?php if ($item['CostPrice'] !== null): ?><small>Costs $<?php echo number_format((float) $item['CostPrice'], 2); ?></small><?php endif; ?></dd></div>
        <?php if ($item['Supplier']): ?><div><dt>Usual supplier</dt><dd><a href="contact.php?id=<?php echo (int) $item['SupplierID']; ?>"><?php echo own($item['Supplier']); ?></a></dd></div><?php endif; ?>
        <?php if ((string) $item['Barcode'] !== ''): ?><div><dt>Barcode</dt><dd><?php echo $h($item['Barcode']); ?></dd></div><?php endif; ?>
        <?php if (!in_array($item['Status'] ?? '', ['', 'In-Stock'], true)): ?><div><dt>Status</dt><dd><?php echo $h($item['Status']); ?></dd></div><?php endif; ?>
        <div><dt>Last counted</dt><dd><?php echo $item['CountedAt'] ? dayHere($item['CountedAt']) : 'never'; ?></dd></div>
        <?php if (trim((string) $item['Description']) !== ''): ?><div><dt>About it</dt><dd><?php echo nl2br(own($item['Description'])); ?></dd></div><?php endif; ?>
      </dl>
      <?php if ($coming): ?>
      <section><h2>On the way</h2><ul class="sheet small-list"><?php foreach ($coming as $order): ?><li><b><?php echo number_format($order['units']); ?></b> <?php echo $order['ExpectedDeliveryDate'] ? 'expected ' . $day($order['ExpectedDeliveryDate']) : 'with no date yet'; ?><?php if (can('stock')): ?> <a href="receiveOrder.php?<?php echo $h(http_build_query(['orderID' => $order['OrderID']])); ?>">Check it in</a><?php endif; ?></li><?php endforeach; ?></ul></section>
      <?php endif; if ($batches): ?>
      <section><h2>Batches</h2><ul class="sheet small-list"><?php foreach (array_slice($batches, 0, 6) as $batch): ?><li><b><?php echo number_format($batch['Quantity']); ?></b> <?php echo $h(batchName($batch)); ?><?php if (isExpired($batch)): ?> <span class="pill pill-low">Expired</span><?php endif; ?></li><?php endforeach; ?></ul><p><a href="batches.php?item=<?php echo $id; ?>">Change the batches</a></p></section>
      <?php endif; ?>
      <p class="item-links"><a data-needs="items" class="btn btn-secondary btn-sm" href="searchInventory.php?<?php echo $h(http_build_query(['search' => $sku, 'edit' => $sku])); ?>">Edit it</a> <a class="btn btn-secondary btn-sm" href="labels.php?<?php echo $h(http_build_query(['sku' => [$sku]])); ?>">Print a label</a> <a data-needs="stock" class="btn btn-secondary btn-sm" href="takeBack.php?<?php echo $h(http_build_query(['sku' => $sku])); ?>">Take one back</a></p>
    </aside>
  </div>
</main>
<?php $returnQuery = http_build_query(['item' => $sku]); include 'includes/flash.php'; ?>
<script src="<?php echo asset('js/item.js'); ?>"></script>
<script src="<?php echo asset('js/vision.js'); ?>"></script>
<script src="<?php echo asset('js/photos.js'); ?>"></script>
</body>
</html>
