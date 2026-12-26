<?php
// connections.php - work with Shopify and QuickBooks through the files they import and export
require_once __DIR__ . '/includes/bootstrap.php';
include 'includes/connection.php';
include 'includes/indexElements.php';
include 'includes/quickbooks.php';

if (!isset($_SESSION["userID"], $_SESSION["GroupID"])) {
    header("Location: logIn.php");
    exit();
}
$GroupID = (int) $_SESSION["GroupID"];
$text    = fn($key, $else) => is_string($_GET[$key] ?? null) && trim($_GET[$key]) !== '' ? trim($_GET[$key]) : $else;
$isDay   = fn($day) => ($d = DateTime::createFromFormat('!Y-m-d', $day)) && $d->format('Y-m-d') === $day;
$today   = localToday();
$from    = $isDay($text('from', '')) ? $_GET['from'] : date('Y-m-01', strtotime($today));
$to      = $isDay($text('to', '')) ? $_GET['to'] : $today;
$style   = $text('style', 'us') === 'day' ? 'day' : 'us';
$days    = min(365, max(0, (int) $text('days', '30')));
$account = mb_strimwidth($text('account', 'Inventory Asset'), 0, 100);
$options = compact('from', 'to', 'style', 'days', 'account');

$kind = $_GET['file'] ?? '';
if ($kind === 'invoices' || $kind === 'bills') {
    $ids = qbParts(qbList($conn, $GroupID, $kind, $from, $to))[max(1, (int) $text('part', '1')) - 1] ?? null;
    if ($ids) {
        header('Content-Type: text/csv; charset=utf-8');
        header("Content-Disposition: attachment; filename=\"quickbooks-$kind-$from-to-$to" . (isset($_GET['part']) ? '-part-' . (int) $text('part', '1') : '') . '.csv"');
        qbDownload($conn, $GroupID, $kind, $ids, ['date' => $style === 'us' ? 'm/d/Y' : 'd/m/Y', 'days' => $days, 'account' => $account]);
        exit();
    }
}
$parts  = ['invoices' => qbParts(qbList($conn, $GroupID, 'invoices', $from, $to)), 'bills' => qbParts(qbList($conn, $GroupID, 'bills', $from, $to))];
$conn->close();
$result = $_SESSION['shopify'] ?? null;   // what came of the last file, shown once
unset($_SESSION['shopify']);
$h = fn($text) => htmlspecialchars((string) $text);
$n = fn($number) => number_format((int) $number);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <?php echo $head; ?>
  <title>Shopify and QuickBooks | Investorage</title>
  <link rel="stylesheet" href="<?php echo asset('css/team.css'); ?>">
</head>
<body class="new">
<?php echo $navActive; ?>
<main class="page">
  <header class="page-header"><div class="titles"><a class="back-link" href="exportWarehouseView.php"><i class="fas fa-arrow-left" aria-hidden="true"></i> Orders</a><h1>Shopify and QuickBooks</h1></div></header>
  <?php if ($result): ?>
  <div class="alert <?php echo $result['made'] ? 'alert-success' : 'alert-danger'; ?>" role="status">
    <?php if ($result['made']): ?><b><?php echo $n($result['made']), $result['made'] === 1 ? ' pick list is' : ' pick lists are'; ?> ready.</b> <a href="exportWarehouseView.php">Start collecting</a><?php else: ?><b>No new pick lists.</b><?php endif; ?>
    <?php if ($result['known']): ?><p><?php echo $n($result['known']), $result['known'] === 1 ? ' order was' : ' orders were'; ?> already here.</p><?php endif; ?>
    <?php if ($result['done']): ?><p><?php echo $n($result['done']), $result['done'] === 1 ? ' order was' : ' orders were'; ?> already sent or cancelled in Shopify, or needs no shipping.</p><?php endif; ?>
    <?php if ($result['left']): ?><p>Left out, <?php echo $n($result['leftCount']); ?>:</p><ul><?php foreach ($result['left'] as $line): ?><li><?php echo $h($line); ?></li><?php endforeach; ?></ul><?php if ($result['leftCount'] > count($result['left'])): ?><p>and <?php echo $n($result['leftCount'] - count($result['left'])); ?> more</p><?php endif; endif; ?>
  </div>
  <?php endif; ?>
  <div class="account">
    <form class="panel panel-pad" action="actions/shopify.php" method="post" enctype="multipart/form-data">
      <h2>Collect Shopify orders</h2><?php echo csrfField(); ?>
      <p>In Shopify, open <b>Orders</b> and choose <b>Export</b>. Every order that still has to go out becomes a pick list. Orders that are already here are skipped, so you can upload the same file again.</p>
      <div><label class="form-label" for="orders">Orders file from Shopify</label><input class="form-control" type="file" id="orders" name="file" accept=".csv,text/csv" required></div>
      <label class="agree"><input type="checkbox" name="unpaid" value="1"> Also the ones that aren't paid yet</label>
      <button class="btn btn-primary" name="do" value="orders">Make pick lists</button>
    </form>
    <form class="panel panel-pad" action="actions/shopify.php" method="post" enctype="multipart/form-data">
      <h2>Update stock in Shopify</h2><?php echo csrfField(); ?>
      <p>In Shopify, open <b>Inventory</b> and choose <b>Export</b>. You get the same file back with your stock filled in, matched by SKU. Then choose <b>Import</b> in Shopify.</p>
      <div><label class="form-label" for="stock">Inventory file from Shopify</label><input class="form-control" type="file" id="stock" name="file" accept=".csv,text/csv" required></div>
      <div><label class="form-label" for="location">Location in Shopify</label><input class="form-control" id="location" name="location" maxlength="100" placeholder="Only if you have more than one" autocomplete="off"></div>
      <button class="btn btn-primary" name="do" value="stock">Fill in my stock</button>
    </form>
    <form class="panel panel-pad" method="get" id="quickbooks">
      <h2>Files for QuickBooks Online</h2>
      <p>What you sent as invoices, and what you received as bills. In QuickBooks, open <b>Settings</b>, then <b>Import data</b>.</p>
      <div class="two"><div><label class="form-label" for="from">From</label><input class="form-control" type="date" id="from" name="from" value="<?php echo $from; ?>"></div>
        <div><label class="form-label" for="to">Up to</label><input class="form-control" type="date" id="to" name="to" value="<?php echo $to; ?>"></div></div>
      <div class="two"><div><label class="form-label" for="days">Due after how many days</label><input class="form-control" type="number" id="days" name="days" min="0" max="365" value="<?php echo $days; ?>"></div>
        <div><label class="form-label" for="style">Dates in QuickBooks</label><select class="form-select" id="style" name="style"><option value="us">Month first</option><option value="day"<?php echo $style === 'day' ? ' selected' : ''; ?>>Day first</option></select></div></div>
      <div><label class="form-label" for="account">Account for bills</label><input class="form-control" id="account" name="account" maxlength="100" value="<?php echo $h($account); ?>" aria-describedby="accountHint"><p class="field-hint" id="accountHint">Use a name that is in your QuickBooks chart of accounts.</p></div>
      <button class="btn btn-secondary">Use these</button>
      <?php foreach (['invoices' => 'invoice', 'bills' => 'bill'] as $kind => $one): $total = array_sum(array_map('count', $parts[$kind])); ?>
      <div class="files"><?php if (!$total): ?><span class="muted">No <?php echo $kind; ?> between these days</span><?php endif; foreach ($parts[$kind] as $i => $part): ?><a class="btn btn-primary" href="connections.php?<?php echo $h(http_build_query($options + ['file' => $kind] + (count($parts[$kind]) > 1 ? ['part' => $i + 1] : []))); ?>">Download <?php echo count($parts[$kind]) > 1 ? "$kind, part " . ($i + 1) : $n($total) . ' ' . ($total === 1 ? $one : $kind); ?></a><?php endforeach; ?></div>
      <?php endforeach; ?>
    </form>
  </div>
</main>
<?php include 'includes/flash.php'; ?>
</body>
</html>
