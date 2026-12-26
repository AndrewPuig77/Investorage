<?php
// exportWarehouseView.php - orders going out; the ones coming in are on orderManagement.php
require_once __DIR__ . '/includes/bootstrap.php';
include 'includes/connection.php';
include 'includes/indexElements.php';
include 'includes/orderList.php';
include 'includes/picking.php';

if (!isset($_SESSION["userID"], $_SESSION["GroupID"])) {
    header("Location: logIn.php");
    exit();
}
$GroupID = $_SESSION["GroupID"];
$canSend = can('send');
$_GET    = array_filter($_GET, 'is_string');
$find    = trim($_GET['find'] ?? '');
$to      = max(0, (int) ($_GET['from'] ?? 0));   // only what went to this customer

$inTotal  = (int) orderRows($conn, "SELECT COUNT(*) AS n FROM Orders o INNER JOIN RoleAccess r ON o.UserID = r.UserID WHERE r.GroupID = ?", "i", [$GroupID])[0]['n'];
$outTotal = (int) orderRows($conn, "SELECT COUNT(*) AS n FROM ExportOrders WHERE GroupID = ?", "i", [$GroupID])[0]['n'];

$from   = "FROM ExportOrders e WHERE e.GroupID = ?";
$types  = "i";
$values = [$GroupID];
if ($to) {
    $from    .= " AND e.ContactID = ?";
    $types   .= "i";
    $values[] = $to;
}
if ($find !== '') {
    $from  .= " AND (e.ExportOrderID LIKE ? OR e.Destination LIKE ? OR EXISTS (
        SELECT 1 FROM ExportOrderItems f LEFT JOIN Inventory i ON i.SKU = f.SKU AND i.GroupID = e.GroupID
        WHERE f.ExportOrderID = e.ExportOrderID AND (f.SKU LIKE ? OR i.Name LIKE ?)))";
    $like   = '%' . addcslashes($find, '\\%_') . '%';
    $types .= "ssss";
    array_push($values, $like, $like, $like, $like);
}
$total      = $find === '' && !$to ? $outTotal : (int) orderRows($conn, "SELECT COUNT(*) AS n $from", $types, $values)[0]['n'];
$totalPages = (int) ceil($total / ORDERS_PER_PAGE);
$page       = min(max(1, (int) ($_GET['page'] ?? 1)), max(1, $totalPages));
$orders     = array_column(orderRows($conn, "
    SELECT e.ExportOrderID, e.ExportDate, e.Destination, e.ExportedBy, e.TotalItems, e.TotalValue $from
    ORDER BY e.ExportDate DESC, e.ExportOrderID LIMIT " . ORDERS_PER_PAGE . " OFFSET " . (($page - 1) * ORDERS_PER_PAGE), $types, $values), null, 'ExportOrderID');

$picks = $page === 1 && $find === '' && !$to ? openPicks($conn, (int) $GroupID) : [];
$contents = [];
if ($orders) {
    $ids = array_map('strval', array_keys($orders));
    $conn->query("SET SESSION group_concat_max_len = 8192");   // room for three long names
    // An export only keeps SKUs; the name is there while the item still is
    $contents = array_column(orderRows($conn, "
        SELECT x.ExportOrderID, COUNT(*) AS items, SUBSTRING_INDEX(GROUP_CONCAT(COALESCE(i.Name, x.SKU) ORDER BY x.id SEPARATOR '\n'), '\n', 3) AS names
        FROM ExportOrderItems x LEFT JOIN Inventory i ON i.SKU = x.SKU AND i.GroupID = ?
        WHERE x.ExportOrderID IN (" . implode(',', array_fill(0, count($ids), '?')) . ") GROUP BY x.ExportOrderID
    ", 'i' . str_repeat('s', count($ids)), [$GroupID, ...$ids]), null, 'ExportOrderID');
}
$conn->close();

$h   = fn($text) => htmlspecialchars((string) $text);
$url = fn(array $changes) => 'exportWarehouseView.php' . (($query = http_build_query(array_filter(array_merge(['find' => $find, 'from' => $to ? (string) $to : ''], $changes), 'strlen'))) ? "?$query" : '');
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <?php echo $head; ?>
  <title>Orders going out | Investorage</title>
  <link rel="stylesheet" href="<?php echo asset('css/orders.css'); ?>">
</head>
<body class="new">
<?php echo $navActive; ?>

<main class="page">
  <header class="page-header">
    <h1 class="titles">Orders</h1>
    <div class="dropdown">
      <button type="button" class="btn btn-secondary dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false">More</button>
      <ul class="dropdown-menu dropdown-menu-end">
        <li><a class="dropdown-item" href="regular.php">Regular orders</a></li>
        <li><a class="dropdown-item" href="returns.php">Returns</a></li>
        <li><a class="dropdown-item" href="contacts.php?kind=customer">Customers</a></li>
        <li data-needs="send"><a class="dropdown-item" href="connections.php">Shopify and QuickBooks</a></li>
      </ul>
    </div>
    <?php if ($canSend): ?><a href="warehouseExport.php" class="btn btn-primary">Send stock</a><?php endif; ?>
  </header>
  <?php echo orderTabs('exportWarehouseView.php', $inTotal, $outTotal); ?>

  <?php if ($picks): ?>
  <section class="to-collect" aria-labelledby="collectTitle">
    <h2 id="collectTitle">To collect</h2>
    <?php if (count($picks) > 1 && can('stock')): ?><form id="together" action="pickList.php" method="get"><button class="btn btn-secondary" id="togetherGo">Collect the ticked orders in one walk</button></form><?php endif; ?>
    <div class="sheet orders">
      <?php foreach ($picks as $pick): $all = (int) $pick['Units']; $got = (int) $pick['Taken']; ?>
      <article class="order pick-row">
        <div><h3><?php if (count($picks) > 1 && can('stock')): ?><input type="checkbox" form="together" name="id[]" value="<?php echo (int) $pick['PickID']; ?>" aria-label="Tick <?php echo own($pick['Destination']); ?>"> <?php endif; echo can('stock') ? '<a href="pickList.php?id=' . (int) $pick['PickID'] . '">' . own($pick['Destination']) . '</a>' : own($pick['Destination']); ?></h3>
          <p><?php echo number_format($pick['Items']), (int) $pick['Items'] === 1 ? ' item, ' : ' items, ', number_format($all), $all === 1 ? ' unit' : ' units'; ?></p></div>
        <div><span class="muted"><?php echo $got ? number_format($got) . ' of ' . number_format($all) . ' collected' : 'Not started'; ?></span><progress max="<?php echo max(1, $all); ?>" value="<?php echo $got; ?>" aria-hidden="true"></progress></div>
        <div class="row-actions" data-needs="stock"><a class="btn" href="pickList.php?id=<?php echo (int) $pick['PickID']; ?>"><?php echo $got ? 'Carry on' : 'Start collecting'; ?></a></div>
      </article>
      <?php endforeach; ?>
    </div>
    <?php if ($outTotal): ?><h2>Sent</h2><?php endif; ?>
  </section>
  <?php endif; ?>

  <?php if ($outTotal): ?>
  <form class="order-find" method="get" role="search">
    <input class="form-control" type="search" name="find" aria-label="Find by place, item or number" placeholder="Find by place, item or number" value="<?php echo $h($find); ?>">
    <?php if ($to): ?><input type="hidden" name="from" value="<?php echo $to; ?>"><?php endif; ?>
    <button class="btn btn-secondary">Find</button>
    <?php if ($to): ?><a href="<?php echo $h($url(['from' => ''])); ?>">Show every customer</a><?php endif; ?>
  </form>
  <?php endif; ?>

  <?php if ($orders): ?>
  <div class="sheet orders">
    <?php foreach ($orders as $id => $order):
        $id     = (string) $id;
        $inside = $contents[$id] ?? ['items' => 0, 'names' => ''];
        $get    = fn($type) => $h('exportWarehouseManagement.php?' . http_build_query(['exportOrderID' => $id, 'type' => $type]));
    ?>
    <article class="order">
      <div>
        <h2><a href="<?php echo $get('web'); ?>"><?php echo own($order['Destination']); ?></a></h2>
        <p><?php echo orderNames($inside['names'], (int) $inside['items']); ?>. Sent by <?php echo $h($order['ExportedBy']); ?>. <?php echo $h($id); ?></p>
      </div>
      <div><span class="pill pill-info">Sent <?php echo dayHere($order['ExportDate']); ?></span></div>
      <div class="money">$<?php echo number_format((float) $order['TotalValue'], 2); ?></div>
      <div class="row-actions">
        <div class="dropdown">
          <button type="button" class="btn-row dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false">More<span class="visually-hidden"> for <?php echo $h($id); ?></span></button>
          <ul class="dropdown-menu dropdown-menu-end">
            <li><a class="dropdown-item" href="<?php echo $get('web'); ?>">See what's in it</a></li>
            <?php if ($canSend): ?><li><a class="dropdown-item" href="warehouseExport.php?<?php echo $h(http_build_query(['again' => $id])); ?>">Send the same again</a></li><?php endif; ?>
            <li data-needs="stock"><a class="dropdown-item" href="takeBack.php?<?php echo $h(http_build_query(['order' => $id])); ?>">Something came back</a></li>
            <li><a class="dropdown-item" href="<?php echo $get('csv'); ?>">Download as spreadsheet</a></li>
            <?php if (can('reports')): ?><li><a class="dropdown-item" href="<?php echo $get('pdf'); ?>" target="_blank">Open as PDF</a></li><?php endif; ?>
            <?php if ($canSend): ?>
            <li><form action="actions/deleteExportOrder.php" method="post" data-confirm="Delete the record of <?php echo $h($id); ?>? Stock that was sent is not added back."><?php echo csrfField(); ?><input type="hidden" name="ExportOrderID" value="<?php echo $h($id); ?>"><button class="dropdown-item danger">Delete the record</button></form></li>
            <?php endif; ?>
          </ul>
        </div>
      </div>
    </article>
    <?php endforeach; ?>
  </div>
  <?php echo pager($page, $totalPages, fn($n) => $url(['page' => $n > 1 ? (string) $n : ''])); ?>
  <p class="order-count"><?php echo $total === 1 ? '1 order' : number_format($total) . ' orders'; ?></p>
  <?php elseif ($outTotal): ?>
  <div class="sheet empty-state"><h2>Nothing matches</h2><a href="exportWarehouseView.php" class="btn btn-secondary">Show every order</a></div>
  <?php else: ?>
  <div class="sheet empty-state"><h2>Nothing sent yet</h2><p>Sending stock to a shop, customer or other place takes it out of your inventory and keeps a record.</p><?php if ($canSend): ?><a href="warehouseExport.php" class="btn">Send stock</a><?php endif; ?></div>
  <?php endif; ?>
</main>

<?php include 'includes/flash.php'; echo ORDER_SCRIPT; ?>
<script>
  // The button works once two are ticked
  (function () {
    const go = document.getElementById('togetherGo'); if (!go) return;
    const boxes = [...document.querySelectorAll('[form=together]')];
    const show = function () { const n = boxes.filter(b => b.checked).length; go.disabled = n < 2 || n > 10; go.textContent = n > 10 ? 'Tick up to 10 orders' : n < 2 ? 'Tick two or more to collect them in one walk' : 'Collect ' + n + ' orders in one walk'; };
    boxes.forEach(b => b.addEventListener('change', show)); window.addEventListener('pageshow', show); show();
  })();
</script>
</body>
</html>
