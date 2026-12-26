<?php
// inventoryReport.php - what there is now, and what came, went and changed in a period. includes/report.php has the numbers.
require_once __DIR__ . '/includes/bootstrap.php';
include 'includes/connection.php';
include 'includes/indexElements.php';
include 'includes/picking.php';
include 'includes/history.php';
include 'includes/report.php';

if (!isset($_SESSION["userID"], $_SESSION["GroupID"])) {
    header("Location: logIn.php");
    exit();
}
const CHANGES_SHOWN = 100;
$GroupID = (int) $_SESSION["GroupID"];
$period  = reportPeriod($_GET);
$now     = reportNow($conn, $GroupID);
$flow    = reportFlow($conn, $GroupID, $period);
$changes = reportChanges($conn, $GroupID, $period, CHANGES_SHOWN);
$lowest  = pickRows($conn, "SELECT SKU, Name, Stock, LowStockWarning FROM Inventory WHERE GroupID = ? ORDER BY Stock, InventoryID LIMIT 15", "i", $GroupID);
$conn->close();

$h     = fn($text) => htmlspecialchars((string) $text);
$n     = fn($number) => number_format((float) $number);
$item  = fn($sku, $name) => '<a href="item.php?' . $h(http_build_query(['sku' => $sku])) . '">' . own($name) . '</a>';
$dates = $period['key'] === 'custom' ? ['date_from' => $period['from'], 'date_to' => $period['to']] : ['filter' => $period['key']];
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <?php echo $head; ?>
  <title>Reports | Investorage</title>
  <link rel="stylesheet" href="<?php echo asset('css/reports.css'); ?>">
</head>
<body class="new">
<?php echo $navActive; ?>

<main class="page reports">
  <header class="page-header"><div class="titles"><h1>Reports</h1></div>
    <form action="generateInventoryReportPDF.php" method="post" target="_blank"><?php echo csrfField(); foreach ($dates as $key => $value): ?><input type="hidden" name="<?php echo $key; ?>" value="<?php echo $h($value); ?>"><?php endforeach; ?><button class="btn btn-secondary">Download PDF</button></form>
  </header>

  <section aria-labelledby="nowTitle"><h2 id="nowTitle">Right now</h2>
    <dl class="figures">
      <div><dt>Items</dt><dd><?php echo $n($now['items']); ?></dd></div>
      <div><dt>Units</dt><dd><?php echo $n($now['units']); ?></dd></div>
      <div><dt>Worth</dt><dd>$<?php echo $n($now['value']); ?></dd></div>
      <div><dt>Running low</dt><dd><?php echo $now['low'] > 0 ? '<a href="searchInventory.php?stock=low">' . $n($now['low']) . '</a>' : '0'; ?></dd></div>
    </dl></section>

  <section aria-labelledby="flowTitle">
    <div class="period"><h2 id="flowTitle"><?php echo $h($period['label']); ?></h2>
      <nav class="picks" aria-label="Period"><?php foreach (REPORT_PERIODS as $key => [$label]): ?><a href="?filter=<?php echo $key; ?>"<?php echo $key === $period['key'] ? ' aria-current="true"' : ''; ?>><?php echo $label; ?></a><?php endforeach; ?></nav>
      <details<?php echo $period['key'] === 'custom' ? ' open' : ''; ?>><summary class="btn-row">Other dates</summary>
        <form method="get"><div><label class="form-label" for="dateFrom">From</label><input type="date" class="form-control" id="dateFrom" name="date_from" value="<?php echo $h($period['from']); ?>" required></div>
          <div><label class="form-label" for="dateTo">To</label><input type="date" class="form-control" id="dateTo" name="date_to" value="<?php echo $h($period['to']); ?>" required></div><button class="btn">Show</button></form></details></div>
    <div class="flow">
      <?php foreach (['in' => ['Received', 'order', 'orderManagement.php?status=complete'], 'out' => ['Sent', 'order', 'exportWarehouseView.php'], 'back' => ['Came back', 'return', 'returns.php']] as $way => [$title, $what, $href]): $f = $flow[$way]; ?>
      <div class="sheet"><h3><a href="<?php echo $href; ?>"><?php echo $title; ?></a></h3><p class="big"><?php echo $n($f['units']), (int) $f['units'] === 1 ? ' unit' : ' units'; ?></p>
        <p class="muted"><?php echo $n($f['n']), " $what", (int) $f['n'] === 1 ? '' : 's', isset($f['value']) ? ', $' . $n($f['value']) : ($f['bad'] > 0 ? ', ' . $n($f['bad']) . ' damaged' : ''); ?></p></div>
      <?php endforeach; ?>
    </div></section>

  <div class="report-two">
    <section aria-labelledby="changesTitle"><h2 id="changesTitle">What changed</h2>
      <?php if ($changes): ?>
      <ol class="sheet changed"><?php foreach ($changes as $row): $was = trim((string) $row['OldValue']); ?>
        <li><b><?php echo CHANGE_NAMES[$row['ChangeType']] ?? $h($row['ChangeType']); ?></b><div><p><?php echo $row['Name'] !== null ? $item($row['SKU'], $row['Name']) : $h($row['SKU']); ?></p><p class="muted"><?php echo $h(changeText($row['ChangeType'], $row['NewValue'])); if ($was !== '' && $row['ChangeType'] !== 'add') echo '. Before: ', $h($was); ?></p></div><span class="muted"><?php echo own($row['userName']); ?><br><?php echo dayHere($row['CreatedAt']), timeHere($row['CreatedAt'], ', H:i'); ?></span></li><?php endforeach; ?></ol>
      <?php if (count($changes) === CHANGES_SHOWN): ?><p class="muted">These are the last <?php echo CHANGES_SHOWN; ?>. An item's own page has all of its changes.</p><?php endif; ?>
      <?php else: ?><p class="muted">Nothing changed in this time.</p><?php endif; ?></section>
    <section aria-labelledby="lowTitle"><h2 id="lowTitle">Lowest stock</h2>
      <?php if ($lowest): ?>
      <ul class="sheet lowest"><?php foreach ($lowest as $row): $low = (int) $row['Stock'] <= (int) $row['LowStockWarning']; ?><li><?php echo $item($row['SKU'], $row['Name']); ?><span<?php echo $low ? ' class="pill pill-low"' : ''; ?>><?php echo $n($row['Stock']), $low ? ' left' : ''; ?></span></li><?php endforeach; ?></ul>
      <a href="searchInventory.php?sort=Stock&amp;order=ASC">See all of your inventory</a>
      <?php else: ?><p class="muted">No items yet. <a href="searchInventory.php?add=1">Add an item</a></p><?php endif; ?></section>
  </div>
</main>
</body>
</html>
