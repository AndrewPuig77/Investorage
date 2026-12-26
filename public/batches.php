<?php
// batches.php - batches and expiry dates: everything in stock, first to expire first, or one item (?item=) to change
require_once __DIR__ . '/includes/bootstrap.php';
include 'includes/connection.php';
include 'includes/indexElements.php';
include 'includes/orderList.php';
include 'includes/batches.php';

if (!isset($_SESSION["userID"], $_SESSION["GroupID"])) {
    header("Location: logIn.php");
    exit();
}
$GroupID = (int) $_SESSION["GroupID"];
$_GET    = array_filter($_GET, 'is_string');
$today   = localToday();
$soon    = date('Y-m-d', strtotime("$today +" . EXPIRES_SOON . ' days'));
$h       = fn($text) => htmlspecialchars((string) $text);
$n       = fn($number) => number_format((int) $number);
$day     = fn($date) => date('M j, Y', strtotime($date));
$pill    = function ($expires) use ($today, $soon, $day) {
    if ($expires === null) return '<span class="muted">No expiry date</span>';
    $days = (int) (new DateTime($today))->diff(new DateTime($expires))->format('%r%a');
    return '<span class="pill ' . ($days < 0 ? 'pill-low' : ($expires <= $soon ? 'pill-watch' : 'pill-info')) . '">' . ($days < 0 ? 'Expired ' : 'Expires ') . $day($expires) . '</span>';
};

$item = null;
if (isset($_GET['item'])) {
    $item = orderRows($conn, "SELECT InventoryID, SKU, Name, Stock FROM Inventory WHERE InventoryID = ? AND GroupID = ?", "ii", [(int) $_GET['item'], $GroupID])[0] ?? null;
    if (!$item) {
        header("Location: batches.php?error=" . urlencode("That item is no longer in your warehouse."));
        exit();
    }
    $batches = itemBatches($conn, $item['InventoryID']);
    $seen    = md5(json_encode([$item['Stock'], $batches]));
    $batches = batchesOf($conn, [$item['InventoryID']])[$item['InventoryID']] ?? [];   // what expired on top
    $loose   = (int) $item['Stock'] - array_sum(array_column($batches, 'Quantity'));
    $sent    = orderRows($conn, "SELECT x.Code, x.Expires, x.Quantity, e.ExportOrderID, e.Destination, e.ExportDate FROM ExportBatches x INNER JOIN ExportOrders e ON e.ExportOrderID = x.ExportOrderID WHERE x.GroupID = ? AND x.SKU = ? ORDER BY e.ExportDate DESC, x.ExportBatchID LIMIT 25", "is", [$GroupID, $item['SKU']]);
} else {
    $show = in_array($_GET['show'] ?? '', ['expired', 'soon'], true) ? $_GET['show'] : '';
    $find = trim($_GET['find'] ?? '');
    $from   = "FROM Batches b INNER JOIN Inventory i ON i.InventoryID = b.InventoryID WHERE b.GroupID = ?";
    $counts = orderRows($conn, "SELECT COUNT(*) AS n, COALESCE(SUM(b.Expires < ?), 0) AS expired, COALESCE(SUM(b.Expires >= ? AND b.Expires <= ?), 0) AS soon $from", "sssi", [$today, $today, $soon, $GroupID])[0];
    $types  = "i";
    $values = [$GroupID];
    if ($show !== '') {
        $from   .= $show === 'expired' ? " AND b.Expires < ?" : " AND b.Expires >= ? AND b.Expires <= ?";
        $types  .= $show === 'expired' ? "s" : "ss";
        $values  = [...$values, $today, ...($show === 'soon' ? [$soon] : [])];
    }
    if ($find !== '') {
        $like    = '%' . addcslashes($find, '\\%_') . '%';
        $from   .= " AND (b.Code LIKE ? OR i.Name LIKE ? OR i.SKU LIKE ?)";
        $types  .= "sss";
        $values  = [...$values, $like, $like, $like];
    }
    $total = (int) orderRows($conn, "SELECT COUNT(*) AS n $from", $types, $values)[0]['n'];
    $pages = (int) ceil($total / ORDERS_PER_PAGE);
    $page  = min(max(1, (int) ($_GET['page'] ?? 1)), max(1, $pages));
    $rows  = orderRows($conn, "SELECT b.Code, b.Expires, b.Quantity, i.InventoryID, i.Name, i.SKU $from ORDER BY b.Expires IS NULL, b.Expires, b.BatchID LIMIT " . ORDERS_PER_PAGE . " OFFSET " . (($page - 1) * ORDERS_PER_PAGE), $types, $values);
    // For a recall: where has this batch gone?
    $sent  = $find === '' ? [] : orderRows($conn, "SELECT x.Code, x.Expires, x.Quantity, x.SKU, e.ExportOrderID, e.Destination, e.ExportDate FROM ExportBatches x INNER JOIN ExportOrders e ON e.ExportOrderID = x.ExportOrderID WHERE x.GroupID = ? AND x.Code LIKE ? ORDER BY e.ExportDate DESC, x.ExportBatchID LIMIT 200", "is", [$GroupID, $like]);
    $url   = fn(array $changes) => 'batches.php' . (($query = http_build_query(array_filter(array_merge(['show' => $show, 'find' => $find], $changes), 'strlen'))) ? "?$query" : '');
}
$conn->close();
$sentList = function () use (&$sent, $h, $n, $day) { ?>
  <ul class="sheet batch-list sent">
    <?php foreach ($sent as $s): ?>
    <li><span><a href="exportWarehouseManagement.php?<?php echo $h(http_build_query(['exportOrderID' => $s['ExportOrderID'], 'type' => 'web'])); ?>"><?php echo own($s['Destination']); ?></a><small><?php echo $h(isset($s['SKU']) ? "{$s['SKU']}, " : ''), $h(batchName($s)); ?></small></span><span class="muted">Sent <?php echo timeHere($s['ExportDate']); ?></span><b><?php echo $n($s['Quantity']); ?></b></li>
    <?php endforeach; ?>
  </ul>
<?php };
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <?php echo $head; ?>
  <title><?php echo $item ? own($item['Name']) . ' batches' : 'Batches and expiry dates'; ?> | Investorage</title>
  <link rel="stylesheet" href="<?php echo asset('css/orders.css'); ?>">
  <link rel="stylesheet" href="<?php echo asset('css/batches.css'); ?>">
</head>
<body class="new">
<?php echo $navActive; ?>
<main class="page">
<?php if ($item): ?>
  <header class="page-header"><div class="titles">
    <a class="back-link" href="batches.php"><i class="fas fa-arrow-left" aria-hidden="true"></i> Batches and expiry dates</a>
    <h1><?php echo own($item['Name']); ?></h1>
  </div></header>
  <p class="muted"><?php echo $h($item['SKU']); ?>, <?php echo $n($item['Stock']); ?> in stock</p>
  <div class="batch-page">
    <section aria-labelledby="nowTitle">
      <h2 id="nowTitle">In stock</h2>
      <?php if ($item['Stock'] < 1): ?><p class="muted">There is none in stock, so there is nothing to put in a batch.</p><?php else: ?>
      <form action="actions/saveBatches.php" method="post" id="batchForm" class="sheet" data-stock="<?php echo (int) $item['Stock']; ?>">
        <?php echo csrfField(); ?><input type="hidden" name="item" value="<?php echo (int) $item['InventoryID']; ?>"><input type="hidden" name="seen" value="<?php echo $seen; ?>">
        <ol id="batchRows">
          <?php foreach ([...$batches, ['Code' => '', 'Expires' => null, 'Quantity' => '']] as $i => $b): ?>
          <li class="batch-row<?php echo $b['Quantity'] !== '' && isExpired($b) ? ' expired' : ''; ?>">
            <label>Batch number<input class="form-control" name="batch[<?php echo $i; ?>][code]" maxlength="60" autocomplete="off" value="<?php echo own($b['Code']); ?>"></label>
            <label>Expires<input class="form-control" type="date" name="batch[<?php echo $i; ?>][expires]" min="2000-01-01" max="2199-12-31" value="<?php echo $h($b['Expires']); ?>"></label>
            <label>How many<input class="form-control" type="number" inputmode="numeric" min="0" step="1" name="batch[<?php echo $i; ?>][qty]" value="<?php echo $h($b['Quantity']); ?>"></label>
          </li>
          <?php endforeach; ?>
        </ol>
        <div class="batch-foot"><button type="button" class="btn-row" id="addRow" data-needs="stock">Another batch</button>
          <p id="left" role="status"><?php echo $loose ? $n($loose) . ' not in a batch' : 'All of it is in a batch'; ?></p>
          <button class="btn btn-primary" data-needs="stock">Save</button></div>
      </form>
      <p class="muted">Set a batch to 0 to take it off the list. This doesn't change your stock: when something expired is thrown away, use Adjust in <a href="searchInventory.php?<?php echo $h(http_build_query(['search' => $item['SKU']])); ?>">Inventory</a>.</p>
      <?php endif; ?>
    </section>
    <section aria-labelledby="sentTitle"><h2 id="sentTitle">Where it went</h2><?php if ($sent) $sentList(); else echo '<p class="muted">None of its batches have been sent yet.</p>'; ?></section>
  </div>
<?php else: ?>
  <header class="page-header"><div class="titles">
    <a class="back-link" href="searchInventory.php"><i class="fas fa-arrow-left" aria-hidden="true"></i> Inventory</a>
    <h1>Batches and expiry dates</h1>
  </div></header>
  <?php if ($counts['n'] || $find !== ''): ?>
  <form class="order-find" method="get" role="search">
    <input class="form-control" type="search" name="find" aria-label="Find a batch or an item" placeholder="Find a batch or an item" value="<?php echo $h($find); ?>">
    <?php if ($show): ?><input type="hidden" name="show" value="<?php echo $show; ?>"><?php endif; ?>
    <button class="btn btn-secondary">Find</button>
    <div class="picks" role="group" aria-label="Show"><?php foreach (['' => 'All', 'expired' => 'Expired ' . $n($counts['expired']), 'soon' => 'Next ' . EXPIRES_SOON . ' days ' . $n($counts['soon'])] as $value => $label): ?><a href="<?php echo $h($url(['show' => $value])); ?>"<?php echo $show === $value ? ' aria-current="true"' : ''; ?>><?php echo $label; ?></a><?php endforeach; ?></div>
  </form>
  <?php endif; ?>
  <?php if ($rows): ?>
  <ul class="sheet batch-list">
    <?php foreach ($rows as $b): ?>
    <li><span><a href="batches.php?item=<?php echo (int) $b['InventoryID']; ?>"><?php echo own($b['Name']); ?></a><small><?php echo $h($b['SKU'] . ($b['Code'] !== '' ? ", batch {$b['Code']}" : '')); ?></small></span><span><?php echo $pill($b['Expires']); ?></span><b><?php echo $n($b['Quantity']), ' ', (int) $b['Quantity'] === 1 ? 'unit' : 'units'; ?></b></li>
    <?php endforeach; ?>
  </ul>
  <?php echo pager($page, $pages, fn($p) => $url(['page' => $p > 1 ? (string) $p : ''])); ?>
  <?php elseif ($counts['n'] || $find !== ''): ?>
  <div class="sheet empty-state"><h2><?php echo $find !== '' ? ($sent ? 'None of it in stock' : 'Nothing matches') : ($show === 'expired' ? 'Nothing has expired' : 'Nothing expires soon'); ?></h2><a class="btn btn-secondary" href="batches.php">Show every batch</a></div>
  <?php else: ?>
  <div class="sheet empty-state"><h2>No batches yet</h2><p>When you check a delivery in, choose Batch or expiry date. For stock you already have, open an item with Edit in Inventory. What expires first is then sent first, and you can see where every batch went.</p><a class="btn" href="searchInventory.php">Go to inventory</a></div>
  <?php endif; ?>
  <?php if ($sent): ?><section aria-labelledby="sentTitle"><h2 id="sentTitle">Already sent</h2><?php $sentList(); ?></section><?php endif; ?>
<?php endif; ?>
</main>
<?php include 'includes/flash.php'; ?>
<?php if ($item): ?>
<script>
(function () {
  const form = document.getElementById('batchForm'); if (!form) return;
  const rows = document.getElementById('batchRows'), left = document.getElementById('left'), stock = +form.dataset.stock;
  function sum() {
    let used = 0; rows.querySelectorAll('input[type=number]').forEach(i => { used += parseInt(i.value, 10) || 0; });
    const rest = stock - used; left.classList.toggle('bad', rest < 0);
    left.textContent = rest < 0 ? (-rest).toLocaleString('en-US') + ' more than there are' : rest ? rest.toLocaleString('en-US') + ' not in a batch' : 'All of it is in a batch';
  }
  let count = rows.children.length;
  document.getElementById('addRow').addEventListener('click', () => {
    const row = rows.lastElementChild.cloneNode(true); row.classList.remove('expired');
    row.querySelectorAll('input').forEach(i => { i.value = ''; i.name = i.name.replace(/\[\d+\]/, '[' + count + ']'); }); count++;
    rows.append(row); row.querySelector('input').focus();
  });
  form.addEventListener('input', sum);
})();
</script>
<?php endif; ?>
</body>
</html>
