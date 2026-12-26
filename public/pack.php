<?php
// pack.php - checking a collected order while it goes in the box: scan each thing, and it says when it is all there
require_once __DIR__ . '/includes/bootstrap.php';
include 'includes/connection.php';
include 'includes/indexElements.php';
include 'includes/codes.php';
include 'includes/picking.php';

if (!isset($_SESSION["userID"], $_SESSION["GroupID"])) {
    header("Location: logIn.php");
    exit();
}
$GroupID = (int) $_SESSION["GroupID"];
$pickID  = is_string($_GET['id'] ?? null) ? (int) $_GET['id'] : 0;
$list    = pickRows($conn, "SELECT Destination FROM PickLists WHERE PickID = ? AND GroupID = ?", "ii", $pickID, $GroupID)[0] ?? null;
if (!$list) {
    header("Location: exportWarehouseView.php?error=" . urlencode('That pick list was sent or cancelled.'));
    exit();
}
$items = pickRows($conn, "SELECT p.InventoryID, p.SKU, p.Name, p.Quantity, p.Packed, i.Barcode, COALESCE(SUM(t.Quantity), 0) AS Taken FROM PickItems p LEFT JOIN Inventory i ON i.InventoryID = p.InventoryID AND i.GroupID = ?
    LEFT JOIN PickTakes t ON t.PickID = p.PickID AND t.InventoryID = p.InventoryID WHERE p.PickID = ? GROUP BY p.InventoryID, p.SKU, p.Name, p.Quantity, p.Packed, i.Barcode ORDER BY p.Name, p.InventoryID", "ii", $GroupID, $pickID);
$conn->close();
$got    = array_filter($items, fn($item) => $item['Taken'] > 0);
$short  = array_filter($items, fn($item) => $item['Taken'] < $item['Quantity']);
$inBox  = array_filter($got, fn($item) => $item['Packed'] >= $item['Taken']);
$ready  = $got && count($inBox) === count($got);
$h = fn($text) => htmlspecialchars((string) $text);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <?php echo $head; ?>
  <title>Pack for <?php echo own($list['Destination']); ?> | Investorage</title>
  <link rel="stylesheet" href="<?php echo asset('css/work.css'); ?>">
</head>
<body class="new">
<?php echo $navActive; ?>

<main class="page work">
  <header class="page-header"><div class="titles">
    <a class="back-link" href="pickList.php?id=<?php echo $pickID; ?>"><i class="fas fa-arrow-left" aria-hidden="true"></i> The pick list</a>
    <h1>Pack for <?php echo own($list['Destination']); ?></h1>
    <p class="muted">Scan each thing as it goes in the box.</p>
  </div></header>

  <?php if (!$got): ?>
  <div class="sheet empty-state"><h2>Nothing collected yet</h2><p>Collect the order first.</p><a class="btn" href="pickList.php?id=<?php echo $pickID; ?>">Go and collect it</a></div>
  <?php else: ?>
  <form class="scan-any" id="packScan">
    <label for="packCode">Scan it, or type its SKU</label>
    <input class="form-control" type="search" id="packCode" autocomplete="off" autocapitalize="off" spellcheck="false" data-scan="something going in the box" data-scan-many>
  </form>
  <p class="said-big" id="packSaid" role="status"><?php echo $ready ? 'It\'s all in the box.' : ''; ?></p>
  <ul class="sheet box" id="box" data-pick="<?php echo $pickID; ?>">
    <?php foreach ($got as $item): $full = $item['Packed'] >= $item['Taken']; ?>
    <li<?php echo $full ? ' class="full"' : ''; ?> data-item="<?php echo (int) $item['InventoryID']; ?>" data-need="<?php echo (int) $item['Taken']; ?>" data-in="<?php echo min((int) $item['Packed'], (int) $item['Taken']); ?>" data-name="<?php echo own($item['Name']); ?>" data-codes="<?php echo $h(json_encode(array_values(array_unique([$item['SKU'], ...((string) $item['Barcode'] !== '' ? codeParams($item['Barcode']) : [])])), JSON_INVALID_UTF8_SUBSTITUTE)); ?>">
      <div><h2><?php echo own($item['Name']); ?></h2><p class="muted"><?php echo $h($item['SKU']); ?></p></div>
      <span class="tally"><span class="in"><?php echo number_format(min($item['Packed'], $item['Taken'])); ?></span> of <?php echo number_format($item['Taken']); ?></span>
      <form action="actions/packItem.php" method="post"><?php echo csrfField(); ?><input type="hidden" name="pick" value="<?php echo $pickID; ?>"><input type="hidden" name="item" value="<?php echo (int) $item['InventoryID']; ?>"><button class="btn-row" name="in" value="<?php echo $full ? 0 : (int) $item['Taken']; ?>"><?php echo $full ? 'Take out' : 'All in'; ?><span class="visually-hidden">: <?php echo own($item['Name']); ?></span></button></form>
    </li>
    <?php endforeach; ?>
  </ul>
  <?php if ($short): ?><p class="alert alert-warning"><?php echo count($short) === 1 ? 'One item isn\'t' : count($short) . ' items aren\'t'; ?> complete: <?php echo $h(implode(', ', array_map(fn($item) => $item['Name'] . ' (' . number_format($item['Quantity'] - $item['Taken']) . ' missing)', array_slice($short, 0, 5)))); ?>.</p><?php endif; ?>
  <form class="send-now" action="actions/finishPick.php" method="post" id="sendBox" data-confirm="<?php echo $ready ? '' : 'Not everything has been checked. Send it anyway?'; ?>">
    <?php echo csrfField(); ?><input type="hidden" name="pick" value="<?php echo $pickID; ?>">
    <button class="btn btn-primary btn-lg">Send to <?php echo $h(mb_strimwidth($list['Destination'], 0, 40, '…')); ?></button>
  </form>
  <?php endif; ?>
</main>
<?php include 'includes/flash.php'; ?>
<script src="<?php echo asset('js/pack.js'); ?>"></script>
</body>
</html>
