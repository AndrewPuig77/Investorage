<?php
// exportWarehouseView.php - orders going out; the ones coming in are on orderManagement.php
require_once __DIR__ . '/includes/bootstrap.php';
include 'includes/connection.php';
include 'includes/indexElements.php';
include 'includes/orderList.php';

if (!isset($_SESSION["userID"], $_SESSION["GroupID"])) {
    header("Location: logIn.php");
    exit();
}
$GroupID = $_SESSION["GroupID"];
$isStaff = ($_SESSION["Role"] ?? '') === 'Staff';
$_GET    = array_filter($_GET, 'is_string');
$find    = trim($_GET['find'] ?? '');

$inTotal  = (int) orderRows($conn, "SELECT COUNT(*) AS n FROM Orders o INNER JOIN RoleAccess r ON o.UserID = r.UserID WHERE r.GroupID = ?", "i", [$GroupID])[0]['n'];
$outTotal = (int) orderRows($conn, "SELECT COUNT(*) AS n FROM ExportOrders WHERE GroupID = ?", "i", [$GroupID])[0]['n'];

$from   = "FROM ExportOrders e WHERE e.GroupID = ?";
$types  = "i";
$values = [$GroupID];
if ($find !== '') {
    $from  .= " AND (e.ExportOrderID LIKE ? OR e.Destination LIKE ? OR EXISTS (
        SELECT 1 FROM ExportOrderItems f LEFT JOIN Inventory i ON i.SKU = f.SKU AND i.GroupID = e.GroupID
        WHERE f.ExportOrderID = e.ExportOrderID AND (f.SKU LIKE ? OR i.Name LIKE ?)))";
    $like   = '%' . addcslashes($find, '\\%_') . '%';
    $types .= "ssss";
    array_push($values, $like, $like, $like, $like);
}
$total      = $find === '' ? $outTotal : (int) orderRows($conn, "SELECT COUNT(*) AS n $from", $types, $values)[0]['n'];
$totalPages = (int) ceil($total / ORDERS_PER_PAGE);
$page       = min(max(1, (int) ($_GET['page'] ?? 1)), max(1, $totalPages));
$orders     = array_column(orderRows($conn, "
    SELECT e.ExportOrderID, e.ExportDate, e.Destination, e.ExportedBy, e.TotalItems, e.TotalValue $from
    ORDER BY e.ExportDate DESC, e.ExportOrderID LIMIT " . ORDERS_PER_PAGE . " OFFSET " . (($page - 1) * ORDERS_PER_PAGE), $types, $values), null, 'ExportOrderID');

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
$url = fn(array $changes) => 'exportWarehouseView.php' . (($query = http_build_query(array_filter(array_merge(['find' => $find], $changes), 'strlen'))) ? "?$query" : '');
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
    <?php if (!$isStaff): ?><a href="warehouseExport.php" class="btn btn-primary">Send stock</a><?php endif; ?>
  </header>
  <?php echo orderTabs('exportWarehouseView.php', $inTotal, $outTotal); ?>

  <?php if ($outTotal): ?>
  <form class="order-find" method="get" role="search">
    <input class="form-control" type="search" name="find" aria-label="Find by place, item or number" placeholder="Find by place, item or number" value="<?php echo $h($find); ?>">
    <button class="btn btn-secondary">Find</button>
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
        <h2><a href="<?php echo $get('web'); ?>"><?php echo $h($order['Destination']); ?></a></h2>
        <p><?php echo $h(orderNames($inside['names'], (int) $inside['items'])); ?>. Sent by <?php echo $h($order['ExportedBy']); ?>. <?php echo $h($id); ?></p>
      </div>
      <div><span class="pill pill-info">Sent <?php echo date(date('Y', strtotime($order['ExportDate'])) === date('Y') ? 'M j' : 'M j, Y', strtotime($order['ExportDate'])); ?></span></div>
      <div class="money">$<?php echo number_format((float) $order['TotalValue'], 2); ?></div>
      <div class="row-actions">
        <div class="dropdown">
          <button type="button" class="btn-row dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false">More<span class="visually-hidden"> for <?php echo $h($id); ?></span></button>
          <ul class="dropdown-menu dropdown-menu-end">
            <li><a class="dropdown-item" href="<?php echo $get('web'); ?>">See what's in it</a></li>
            <li><a class="dropdown-item" href="<?php echo $get('csv'); ?>">Download as spreadsheet</a></li>
            <?php if (!$isStaff): ?>
            <li><a class="dropdown-item" href="<?php echo $get('pdf'); ?>" target="_blank">Open as PDF</a></li>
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
  <div class="sheet empty-state"><h2>Nothing sent yet</h2><p>Sending stock to a shop, customer or other place takes it out of your inventory and keeps a record.</p><?php if (!$isStaff): ?><a href="warehouseExport.php" class="btn">Send stock</a><?php endif; ?></div>
  <?php endif; ?>
</main>

<?php include 'includes/flash.php'; echo ORDER_SCRIPT; ?>
</body>
</html>
