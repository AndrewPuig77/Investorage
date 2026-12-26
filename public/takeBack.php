<?php
// takeBack.php - something a customer sent back, from an order that was sent (?order=) or a single item (?sku=)
require_once __DIR__ . '/includes/bootstrap.php';
include 'includes/connection.php';
include 'includes/indexElements.php';
include 'includes/picking.php';
include 'includes/photos.php';
include 'includes/returns.php';
include 'includes/contacts.php';

if (!isset($_SESSION["userID"], $_SESSION["GroupID"])) {
    header("Location: logIn.php");
    exit();
}
$GroupID = (int) $_SESSION["GroupID"];
$_GET    = array_filter($_GET, 'is_string');
$orderID = $_GET['order'] ?? '';
$sku     = $_GET['sku'] ?? '';
$order   = null;
if ($orderID !== '') {
    $order = pickRows($conn, "SELECT ExportOrderID, Destination, ExportDate FROM ExportOrders WHERE ExportOrderID = ? AND GroupID = ?", "si", $orderID, $GroupID)[0] ?? null;
    $lines = $order ? returnable($conn, $GroupID, $orderID) : [];
} else {
    $lines = $sku === '' ? [] : pickRows($conn, "SELECT SKU, Name, 1 AS Here FROM Inventory WHERE SKU = ? AND GroupID = ?", "si", $sku, $GroupID);
}
if (!$lines) {
    header("Location: returns.php?error=" . urlencode($orderID !== '' ? 'That order is no longer in your list.' : 'Choose what came back first.'));
    exit();
}
$customers = $order ? '' : contactOptions($conn, $GroupID, 'customer', 'customers');
$conn->close();
$key = bin2hex(random_bytes(16));   // the photos are saved before the return is
$h   = fn($text) => htmlspecialchars((string) $text);
$left = $order ? array_sum(array_map(fn($line) => max(0, $line['Sent'] - $line['Back']), $lines)) : null;
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <?php echo $head; ?>
  <title>Take something back | Investorage</title>
  <link rel="stylesheet" href="<?php echo asset('css/returns.css'); ?>">
</head>
<body class="new">
<?php echo $navActive; ?>

<main class="page">
  <header class="page-header"><div class="titles">
    <a class="back-link" href="<?php echo $order ? 'exportWarehouseManagement.php?' . $h(http_build_query(['exportOrderID' => $orderID, 'type' => 'web'])) : 'returns.php'; ?>"><i class="fas fa-arrow-left" aria-hidden="true"></i> <?php echo $order ? 'The order' : 'Returns'; ?></a>
    <h1>What came back<?php echo $order ? ' from ' . own($order['Destination']) : ''; ?>?</h1>
    <?php if ($order): ?><p class="muted">Sent <?php echo timeHere($order['ExportDate']); ?>. <?php echo $h($orderID); ?></p><?php endif; ?>
  </div></header>

  <?php if ($left === 0): ?>
  <div class="sheet empty-state"><h2>All of it is back already</h2><a class="btn btn-secondary" href="returns.php">See the returns</a></div>
  <?php else: ?>
  <form class="take-back" action="actions/saveReturn.php" method="post">
    <?php echo csrfField(); ?><input type="hidden" name="order" value="<?php echo $h($orderID); ?>"><input type="hidden" name="photos" value="<?php echo $key; ?>">
    <ul class="sheet back-lines">
      <?php foreach ($lines as $n => $line): $most = $order ? $line['Sent'] - $line['Back'] : 1000000; $name = $line['Name'] ?? $line['SKU']; if ($most < 1) continue; ?>
      <li>
        <input type="hidden" name="sku[<?php echo $n; ?>]" value="<?php echo $h($line['SKU']); ?>">
        <div><h2><?php echo own($name); ?></h2><p class="muted"><?php echo $h($line['SKU']); ?><?php echo $order ? '. ' . number_format($line['Sent']) . ' sent' . ($line['Back'] ? ', ' . number_format($line['Back']) . ' back already' : '') : ''; ?><?php echo $line['Here'] ? '' : '. No longer in your inventory'; ?></p></div>
        <?php if ($line['Here']): ?><div class="good"><label for="good<?php echo $n; ?>">As good as new</label><div class="stepper"><button type="button" data-step="-1" aria-label="One fewer">&minus;</button><input type="number" id="good<?php echo $n; ?>" name="good[<?php echo $n; ?>]" inputmode="numeric" min="0" max="<?php echo $most; ?>" step="1" value="<?php echo $order ? 0 : 1; ?>"><button type="button" data-step="1" aria-label="One more">+</button></div></div><?php endif; ?>
        <div class="damaged"><label for="bad<?php echo $n; ?>">Damaged</label><div class="stepper"><button type="button" data-step="-1" aria-label="One fewer">&minus;</button><input type="number" id="bad<?php echo $n; ?>" name="damaged[<?php echo $n; ?>]" inputmode="numeric" min="0" max="<?php echo $most; ?>" step="1" value="0"><button type="button" data-step="1" aria-label="One more">+</button></div></div>
      </li>
      <?php endforeach; ?>
    </ul>
    <p class="muted">What is as good as new goes back into your stock. What is damaged is only written down.</p>
    <div class="panel panel-pad back-about">
      <?php if (!$order): ?><div><label class="form-label" for="from">Who from, if you know</label><input class="form-control" id="from" name="from" maxlength="190" list="customers" autocomplete="off"><?php echo $customers; ?></div><?php endif; ?>
      <div><label class="form-label" for="reason">Why did it come back?</label><select class="form-select" id="reason" name="reason"><?php foreach (RETURN_REASONS as $reason): ?><option><?php echo $reason; ?></option><?php endforeach; ?></select></div>
      <div><label class="form-label" for="note">Note, if there is more to say</label><textarea class="form-control" id="note" name="note" rows="2" maxlength="500"></textarea></div>
      <div><p class="form-label">Photos of the damage</p><?php echo photoStrip('return', $key, [], 'what came back'); ?></div>
    </div>
    <button class="btn btn-primary btn-lg">Save the return</button>
  </form>
  <?php endif; ?>
</main>
<?php include 'includes/flash.php'; ?>
<script src="<?php echo asset('js/photos.js'); ?>"></script>
<script>
  document.querySelectorAll('[data-step]').forEach(function (b) { b.addEventListener('click', function () { const i = b.parentElement.querySelector('input'); i.value = Math.min(+i.max, Math.max(0, (parseInt(i.value, 10) || 0) + +b.dataset.step)); }); });
  (function () { let sent = false; document.querySelectorAll('.take-back').forEach(function (f) { f.addEventListener('submit', function (e) { if (e.target !== f) return; if (sent) e.preventDefault(); sent = true; }); }); addEventListener('pageshow', function () { sent = false; }); })();
</script>
</body>
</html>
