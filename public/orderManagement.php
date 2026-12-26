<?php
// orderManagement.php - orders coming in; the ones going out are on exportWarehouseView.php
require_once __DIR__ . '/includes/bootstrap.php';
include 'includes/connection.php';
include 'includes/indexElements.php';
include 'includes/orderList.php';

if (!isset($_SESSION["userID"], $_SESSION["GroupID"])) {
    header("Location: logIn.php");
    exit();
}
$GroupID      = $_SESSION["GroupID"];
$anyOrder     = can('anyOrder');
$_GET         = array_filter($_GET, 'is_string');
$statusFilter = in_array($_GET['status'] ?? '', ['pending', 'complete'], true) ? $_GET['status'] : '';
$find         = trim($_GET['find'] ?? '');
$supplier     = max(0, (int) ($_GET['from'] ?? 0));   // only what came from this supplier

// Orders placed by anyone in this warehouse
$from   = "FROM Orders o INNER JOIN RoleAccess r ON o.UserID = r.UserID LEFT JOIN Contacts c ON c.ContactID = o.ContactID WHERE r.GroupID = ?";
$counts = array_column(orderRows($conn, "SELECT o.OrderStatus, COUNT(*) AS n $from GROUP BY o.OrderStatus", "i", [$GroupID]), 'n', 'OrderStatus');
$inTotal  = array_sum($counts);
$outTotal = (int) orderRows($conn, "SELECT COUNT(*) AS n FROM ExportOrders WHERE GroupID = ?", "i", [$GroupID])[0]['n'];

$types  = "i";
$values = [$GroupID];
if ($statusFilter !== '') {
    $from    .= " AND o.OrderStatus = ?";
    $types   .= "s";
    $values[] = $statusFilter;
}
if ($supplier) {
    $from    .= " AND o.ContactID = ?";
    $types   .= "i";
    $values[] = $supplier;
}
if ($find !== '') {
    $from  .= " AND (o.OrderID LIKE ? OR c.Name LIKE ? OR EXISTS (SELECT 1 FROM OrderItems f WHERE f.OrderID = o.OrderID AND (f.Name LIKE ? OR f.SKU LIKE ?)))";
    $like   = '%' . addcslashes($find, '\\%_') . '%';
    $types .= "ssss";
    array_push($values, $like, $like, $like, $like);
}
$total      = (int) orderRows($conn, "SELECT COUNT(*) AS n $from", $types, $values)[0]['n'];
$totalPages = (int) ceil($total / ORDERS_PER_PAGE);
$page       = min(max(1, (int) ($_GET['page'] ?? 1)), max(1, $totalPages));

// What needs doing first: waiting orders by the day they are due, then what has arrived, newest first
$orders = array_column(orderRows($conn, "
    SELECT o.OrderID, o.OrderDate, o.OrderStatus, o.ExpectedDeliveryDate, o.DateCompleted, o.TotalAmount, o.UserID, o.OrderType, c.Name AS Supplier, r.userName $from
    ORDER BY o.OrderStatus = 'pending' DESC,
             CASE WHEN o.OrderStatus = 'pending' THEN o.ExpectedDeliveryDate IS NULL END,
             CASE WHEN o.OrderStatus = 'pending' THEN o.ExpectedDeliveryDate END,
             COALESCE(o.DateCompleted, o.OrderDate) DESC, o.OrderID
    LIMIT " . ORDERS_PER_PAGE . " OFFSET " . (($page - 1) * ORDERS_PER_PAGE), $types, $values), null, 'OrderID');

$contents = [];
if ($orders) {
    $ids = array_map('strval', array_keys($orders));
    $conn->query("SET SESSION group_concat_max_len = 8192");   // room for three long names
    $contents = array_column(orderRows($conn, "
        SELECT OrderID, COUNT(*) AS items, COALESCE(SUM(Quantity), 0) AS units, SUBSTRING_INDEX(GROUP_CONCAT(Name ORDER BY id SEPARATOR '\n'), '\n', 3) AS names
        FROM OrderItems WHERE OrderID IN (" . implode(',', array_fill(0, count($ids), '?')) . ") GROUP BY OrderID
    ", str_repeat('s', count($ids)), $ids), null, 'OrderID');
}
$conn->close();

// When it is due or came, as [text, pill]
$today = new DateTime(localToday());
$when = function ($order) use ($today) {
    $day = fn($value) => date(date('Y', strtotime($value)) === date('Y') ? 'M j' : 'M j, Y', strtotime($value));
    if ($order['OrderStatus'] !== 'pending') {
        return [$order['DateCompleted'] ? 'Received ' . dayHere($order['DateCompleted']) : 'Received', 'pill-ok'];
    }
    if (!$order['ExpectedDeliveryDate']) {
        return ['No date yet', 'pill-info'];
    }
    $days = (int) $today->diff((new DateTime($order['ExpectedDeliveryDate']))->setTime(0, 0))->format('%r%a');
    return match (true) {
        $days < -1  => [number_format(-$days) . ' days late', 'pill-low'],
        $days === -1 => ['1 day late', 'pill-low'],
        $days === 0 => ['Due today', 'pill-watch'],
        $days === 1 => ['Due tomorrow', 'pill-info'],
        default     => ['Due ' . $day($order['ExpectedDeliveryDate']), 'pill-info'],
    };
};
$h   = fn($text) => htmlspecialchars((string) $text);
$url = fn(array $changes) => 'orderManagement.php' . (($query = http_build_query(array_filter(array_merge(['status' => $statusFilter, 'find' => $find, 'from' => $supplier ? (string) $supplier : ''], $changes), 'strlen'))) ? "?$query" : '');
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <?php echo $head; ?>
  <title>Orders | Investorage</title>
  <link rel="stylesheet" href="<?php echo asset('css/orders.css'); ?>">
</head>
<body class="new">
<?php echo $navActive; ?>

<main class="page">
  <header class="page-header">
    <h1 class="titles">Orders</h1>
    <a href="regular.php" class="btn btn-secondary">Regular orders</a>
    <a href="contacts.php?kind=supplier" class="btn btn-secondary">Suppliers</a>
    <a href="newOrder.php" class="btn btn-primary" data-needs="orders">Add an order</a>
  </header>
  <?php echo orderTabs('orderManagement.php', $inTotal, $outTotal); ?>

  <?php if ($inTotal): ?>
  <form class="order-find" method="get" role="search">
    <input class="form-control" type="search" name="find" aria-label="Find an order by item, supplier or number" placeholder="Find by item, supplier or number" value="<?php echo $h($find); ?>">
    <?php if ($statusFilter): ?><input type="hidden" name="status" value="<?php echo $statusFilter; ?>"><?php endif; ?>
    <?php if ($supplier): ?><input type="hidden" name="from" value="<?php echo $supplier; ?>"><?php endif; ?>
    <button class="btn btn-secondary">Find</button>
    <div class="picks" role="group" aria-label="Show">
      <?php foreach (['' => 'All', 'pending' => 'On the way', 'complete' => 'Received'] as $value => $label): ?><a href="<?php echo $h($url(['status' => $value])); ?>"<?php echo $statusFilter === $value ? ' aria-current="true"' : ''; ?>><?php echo $label; ?></a><?php endforeach; ?>
    </div>
    <?php if ($supplier): ?><a href="<?php echo $h($url(['from' => ''])); ?>">Show every supplier</a><?php endif; ?>
  </form>
  <?php endif; ?>

  <?php if ($orders): ?>
  <div class="sheet orders">
    <?php foreach ($orders as $id => $order):
        $id      = (string) $id;
        $isPending = $order['OrderStatus'] === 'pending';
        $canOpen = $anyOrder || (int) $order['UserID'] === (int) $_SESSION['userID'];   // staff open and change only their own
        $inside  = $contents[$id] ?? ['items' => 0, 'units' => 0, 'names' => ''];
        $title   = orderNames($inside['names'], (int) $inside['items']);
        [$text, $pill] = $when($order);
        $get     = fn($type) => $h('exportOrder.php?' . http_build_query(['orderID' => $id, 'type' => $type]));
    ?>
    <article class="order">
      <div>
        <h2><?php echo $canOpen ? '<a href="' . $get('web') . "\">$title</a>" : $title; ?></h2>
        <p><?php echo number_format($inside['units']), (int) $inside['units'] === 1 ? ' unit' : ' units'; ?><?php if ($order['Supplier'] !== null): ?> from <?php echo own($order['Supplier']); ?><?php endif; ?>, ordered <?php echo date('M j', strtotime($order['OrderDate'])); ?> by <?php echo own($order['userName']); ?>. <?php echo $h($id), ['part' => '. Part of a delivery', 'rest' => $isPending ? '. The rest of a delivery' : '. The last part of a delivery'][$order['OrderType'] ?? ''] ?? ''; ?></p>
      </div>
      <div><span class="pill <?php echo $pill; ?>"><?php echo $text; ?></span></div>
      <div class="money">$<?php echo number_format((float) $order['TotalAmount'], 2); ?></div>
      <div class="row-actions">
        <?php if ($isPending): ?><a href="receiveOrder.php?orderID=<?php echo $h(urlencode($id)); ?>" class="btn-row primary" data-needs="stock">Check it in<span class="visually-hidden">, <?php echo $h($id); ?></span></a><?php endif; ?>
        <?php if ($canOpen): ?>
        <div class="dropdown">
          <button type="button" class="btn-row dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false">More<span class="visually-hidden"> for <?php echo $h($id); ?></span></button>
          <ul class="dropdown-menu dropdown-menu-end">
            <li><a class="dropdown-item" href="<?php echo $get('web'); ?>">See what's in it</a></li>
            <?php if ($isPending && can('orders')): ?><li><a class="dropdown-item" href="editOrder.php?orderID=<?php echo $h(urlencode($id)); ?>">Change it</a></li><?php endif; ?>
            <?php if (can('orders')): ?><li><a class="dropdown-item" href="newOrder.php?<?php echo $h(http_build_query(['again' => $id])); ?>">Order the same again</a></li><?php endif; ?>
            <li><a class="dropdown-item" href="<?php echo $get('csv'); ?>">Download as spreadsheet</a></li>
            <li><a class="dropdown-item" href="<?php echo $get('pdf'); ?>" target="_blank">Open as PDF</a></li>
            <?php if (can('orders')): ?><li><form action="actions/removeOrder.php" method="post" data-confirm="Delete order <?php echo $h($id); ?>? This can't be undone.<?php echo $isPending ? '' : ' Stock that came in stays.'; ?>"><?php echo csrfField(); ?><input type="hidden" name="orderID" value="<?php echo $h($id); ?>"><button class="dropdown-item danger">Delete</button></form></li><?php endif; ?>
          </ul>
        </div>
        <?php endif; ?>
      </div>
    </article>
    <?php endforeach; ?>
  </div>
  <?php echo pager($page, $totalPages, fn($n) => $url(['page' => $n > 1 ? (string) $n : ''])); ?>
  <p class="order-count"><?php echo $total === 1 ? '1 order' : number_format($total) . ' orders'; ?></p>
  <?php elseif ($inTotal): ?>
  <div class="sheet empty-state"><h2><?php echo $find !== '' ? 'Nothing matches' : ($statusFilter === 'pending' ? 'Nothing on the way' : 'Nothing received yet'); ?></h2><a href="orderManagement.php" class="btn btn-secondary">Show every order</a></div>
  <?php else: ?>
  <div class="sheet empty-state"><h2>No orders yet</h2><p>Type in what you ordered, or tick items in your inventory and choose Reorder. The items join your stock when you check the delivery in.</p><a href="newOrder.php" class="btn" data-needs="orders">Add an order</a> <a href="searchInventory.php" class="btn btn-secondary">Go to inventory</a></div>
  <?php endif; ?>
</main>

<?php include 'includes/flash.php'; echo ORDER_SCRIPT; ?>
</body>
</html>
