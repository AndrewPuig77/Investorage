<?php
// returns.php - everything customers sent back, the newest first
require_once __DIR__ . '/includes/bootstrap.php';
include 'includes/connection.php';
include 'includes/indexElements.php';
include 'includes/picking.php';
include 'includes/photos.php';
include 'includes/pager.php';

if (!isset($_SESSION["userID"], $_SESSION["GroupID"])) {
    header("Location: logIn.php");
    exit();
}
const RETURNS_SHOWN = 25;
$GroupID = (int) $_SESSION["GroupID"];
$_GET    = array_filter($_GET, 'is_string');
$state   = in_array($_GET['state'] ?? '', ['good', 'damaged'], true) ? $_GET['state'] : '';
$find    = trim($_GET['find'] ?? '');
$where   = "r.GroupID = ?" . ($state ? " AND r.State = '$state'" : '');
$types   = 'i';
$values  = [$GroupID];
if ($find !== '') {
    $where .= " AND (r.Name LIKE ? OR r.SKU LIKE ? OR r.ExportOrderID LIKE ? OR c.Name LIKE ? OR e.Destination LIKE ?)";
    $like   = '%' . addcslashes($find, '\\%_') . '%';
    $types .= 'sssss';
    array_push($values, $like, $like, $like, $like, $like);
}
$from  = "FROM Returns r LEFT JOIN Contacts c ON c.ContactID = r.ContactID LEFT JOIN ExportOrders e ON e.ExportOrderID = r.ExportOrderID AND e.GroupID = r.GroupID LEFT JOIN RoleAccess u ON u.UserID = r.UserID WHERE $where";
$total = (int) pickRows($conn, "SELECT COUNT(*) AS n $from", $types, ...$values)[0]['n'];
$pages = (int) ceil($total / RETURNS_SHOWN);
$page  = min(max(1, (int) ($_GET['page'] ?? 1)), max(1, $pages));
$rows  = pickRows($conn, "SELECT r.*, COALESCE(e.Destination, c.Name) AS Customer, e.ExportOrderID AS OrderThere, u.userName $from ORDER BY r.ReturnID DESC LIMIT " . RETURNS_SHOWN . " OFFSET " . (($page - 1) * RETURNS_SHOWN), $types, ...$values);
$any    = $total || (bool) pickRows($conn, "SELECT 1 FROM Returns WHERE GroupID = ? LIMIT 1", "i", $GroupID);
$photos = photosOf($conn, $GroupID, 'return', array_column($rows, 'PhotoKey'));
$conn->close();
$h   = fn($text) => htmlspecialchars((string) $text);
$url = fn(array $changes) => 'returns.php' . (($q = http_build_query(array_filter(array_merge(['state' => $state, 'find' => $find], $changes), 'strlen'))) ? "?$q" : '');
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <?php echo $head; ?>
  <title>Returns | Investorage</title>
  <link rel="stylesheet" href="<?php echo asset('css/orders.css'); ?>">
  <link rel="stylesheet" href="<?php echo asset('css/returns.css'); ?>">
</head>
<body class="new">
<?php echo $navActive; ?>

<main class="page">
  <header class="page-header"><div class="titles">
    <a class="back-link" href="exportWarehouseView.php"><i class="fas fa-arrow-left" aria-hidden="true"></i> Orders</a>
    <h1>Returns</h1></div>
  </header>
  <div class="panel panel-pad start-return" data-needs="stock">
    <form action="exportWarehouseView.php" method="get" role="search"><label class="form-label" for="which">Something came back? Find the order it was on</label><div><input class="form-control" type="search" id="which" name="find" placeholder="Customer, item or order number"><button class="btn">Find the order</button></div></form>
    <form action="item.php" method="get"><label class="form-label" for="code">Don't know the order? Scan the item</label><div><input class="form-control" type="search" id="code" name="code" autocomplete="off" data-scan="what came back" required><input type="hidden" name="back" value="1"></div></form>
  </div>
  <?php if ($any): ?>
  <form class="order-find" method="get" role="search">
    <input class="form-control" type="search" name="find" aria-label="Find a return" placeholder="Find by item, customer or order" value="<?php echo $h($find); ?>"><?php if ($state): ?><input type="hidden" name="state" value="<?php echo $state; ?>"><?php endif; ?><button class="btn btn-secondary">Find</button>
    <div class="picks" role="group" aria-label="Show"><?php foreach (['' => 'All', 'good' => 'Good', 'damaged' => 'Damaged'] as $value => $label): ?><a href="<?php echo $h($url(['state' => $value])); ?>"<?php echo $state === $value ? ' aria-current="true"' : ''; ?>><?php echo $label; ?></a><?php endforeach; ?></div>
  </form>
  <?php endif; ?>
  <?php if ($rows): ?>
  <div class="sheet">
    <?php foreach ($rows as $row): ?>
    <article class="return">
      <div><h2><a href="item.php?<?php echo $h(http_build_query(['sku' => $row['SKU']])); ?>"><?php echo number_format($row['Quantity']), ' ', own($row['Name']); ?></a></h2>
        <p class="muted"><?php echo $h($row['Reason']); ?><?php if ($row['Customer'] !== null): ?>, from <?php echo own($row['Customer']); endif; ?>. Taken back by <?php echo $h($row['userName'] ?? 'someone who left'); ?> on <?php echo dayHere($row['CreatedAt']); ?>.<?php if ($row['OrderThere'] !== null): ?> <a href="exportWarehouseManagement.php?<?php echo $h(http_build_query(['exportOrderID' => $row['OrderThere'], 'type' => 'web'])); ?>">See the order</a><?php endif; ?></p>
        <?php if ($row['Note'] !== ''): ?><p><?php echo nl2br(own($row['Note'])); ?></p><?php endif; ?></div>
      <?php if (!empty($photos[$row['PhotoKey']])): echo photoStrip('return', $row['PhotoKey'], $photos[$row['PhotoKey']], $row['Name'], false); endif; ?>
      <span class="pill <?php echo $row['State'] === 'good' ? 'pill-ok">Back in stock' : 'pill-low">Damaged'; ?></span>
    </article>
    <?php endforeach; ?>
  </div>
  <?php echo pager($page, $pages, fn($n) => $url(['page' => $n > 1 ? (string) $n : ''])); ?>
  <?php elseif ($any): ?>
  <div class="sheet empty-state"><h2>Nothing matches</h2><a class="btn btn-secondary" href="returns.php">Show every return</a></div>
  <?php else: ?>
  <div class="sheet empty-state"><h2>Nothing has come back yet</h2><p>When it does, you'll see here what, why and in what state.</p></div>
  <?php endif; ?>
</main>
<?php include 'includes/flash.php'; ?>
</body>
</html>
