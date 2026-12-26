<?php
// regular.php - orders that come back every so often, coming in or going out. Nothing is ordered until someone says yes.
// ?order=ID&way=in|out makes one from an order.
require_once __DIR__ . '/includes/bootstrap.php';
include 'includes/connection.php';
include 'includes/indexElements.php';
include 'includes/picking.php';
include 'includes/orderAccess.php';
include 'includes/repeat.php';

if (!isset($_SESSION["userID"], $_SESSION["GroupID"])) {
    header("Location: logIn.php");
    exit();
}
$GroupID = (int) $_SESSION["GroupID"];
$_GET    = array_filter($_GET, 'is_string');
$way     = ($_GET['way'] ?? '') === 'out' ? 'out' : 'in';
$orderID = $_GET['order'] ?? '';
$new     = $orderID !== '' && can(REGULAR_NEEDS[$way]) ? orderToRepeat($conn, $GroupID, $way, $orderID) : null;
if ($orderID !== '' && (!$new || !$new['lines'])) {
    header("Location: regular.php?error=" . urlencode('That order can\'t be repeated.'));
    exit();
}
$rows  = array_map(fn($row) => regularOrder($conn, $GroupID, $row['RegularID']), pickRows($conn, "SELECT RegularID FROM RegularOrders WHERE GroupID = ? ORDER BY NextOn, RegularID LIMIT 200", "i", $GroupID));
$names = [];
$skus  = array_values(array_unique(array_merge([], ...array_map(fn($row) => array_map(fn($line) => (string) $line['sku'], $row['lines']), $rows))));
foreach (array_chunk($skus, 1000) as $some) {
    foreach (pickRows($conn, "SELECT SKU, Name FROM Inventory WHERE GroupID = ? AND SKU IN (" . implode(',', array_fill(0, count($some), '?')) . ")", 'i' . str_repeat('s', count($some)), $GroupID, ...$some) as $item) $names[mb_strtolower($item['SKU'])] = $item['Name'];
}
$conn->close();
$h      = fn($text) => htmlspecialchars((string) $text);
$today  = localToday();
$day    = fn($date) => $date === $today ? 'today' : date(date('Y', strtotime($date)) === substr($today, 0, 4) ? 'M j' : 'M j, Y', strtotime($date));
$whom   = fn($row) => $row['name'] === '' ? '' : ($row['way'] === 'in' ? ' from ' : ' to ') . $row['name'];
$choose = fn($every) => implode('', array_map(fn($value, $label) => '<option value="' . $value . '"' . ($value === $every ? ' selected' : '') . ">$label</option>", array_keys(REGULAR_EVERY), REGULAR_EVERY));
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <?php echo $head; ?>
  <title>Regular orders | Investorage</title>
  <link rel="stylesheet" href="<?php echo asset('css/regular.css'); ?>">
</head>
<body class="new">
<?php echo $navActive; ?>

<main class="page">
  <header class="page-header"><div class="titles">
    <a class="back-link" href="orderManagement.php"><i class="fas fa-arrow-left" aria-hidden="true"></i> Orders</a>
    <h1>Regular orders</h1><p class="muted">When the day comes, your dashboard asks if you want it. Nothing is ordered or sent by itself.</p></div>
  </header>

  <?php if ($new): ?>
  <form class="panel panel-pad new-regular" action="actions/saveRegular.php" method="post">
    <?php echo csrfField(); ?><input type="hidden" name="do" value="add"><input type="hidden" name="way" value="<?php echo $way; ?>"><input type="hidden" name="order" value="<?php echo $h($orderID); ?>">
    <h2><?php echo $way === 'in' ? 'Order this again' : 'Send this again', $h($whom($new + ['way' => $way])); ?></h2>
    <p><?php echo $h(implode(', ', array_map(fn($line) => number_format($line['qty']) . ' ' . $line['name'], array_slice($new['lines'], 0, 5)))), count($new['lines']) > 5 ? ' and ' . (count($new['lines']) - 5) . ' more' : ''; ?></p>
    <div class="when">
      <div><label class="form-label" for="every">How often?</label><select class="form-select" id="every" name="every"><?php echo $choose('1 month'); ?></select></div>
      <div><label class="form-label" for="next">Next time</label><input class="form-control" type="date" id="next" name="next" min="<?php echo $today; ?>" value="<?php echo nextRegular($today, '1 month'); ?>" required></div>
      <button class="btn btn-primary">Save</button><a class="btn btn-secondary" href="regular.php">Cancel</a>
    </div>
  </form>
  <?php endif; ?>

  <?php if ($rows): ?>
  <ul class="sheet regulars">
    <?php foreach ($rows as $row): $due = $row['next'] <= $today; $may = can(REGULAR_NEEDS[$row['way']]); $id = $row['id']; ?>
    <li>
      <div>
        <h2><?php echo $row['way'] === 'in' ? 'Order' : 'Send', $h($whom($row)); ?></h2>
        <p class="muted"><?php echo REGULAR_EVERY[$row['every']] ?? '', ', ', $due ? '<b class="due">' . ($row['next'] === $today ? 'today' : 'since ' . $day($row['next'])) . '</b>' : 'next on ' . $day($row['next']); ?></p>
        <p><?php echo $h(implode(', ', array_map(fn($line) => number_format($line['qty']) . ' ' . ($names[mb_strtolower($line['sku'])] ?? $line['name'] . ($row['way'] === 'out' ? ' (no longer in your inventory)' : '')), array_slice($row['lines'], 0, 5)))), count($row['lines']) > 5 ? ' and ' . (count($row['lines']) - 5) . ' more' : ''; ?></p>
      </div>
      <?php if ($may): ?>
      <div class="do">
        <a class="btn <?php echo $due ? 'btn-primary' : 'btn-secondary'; ?>" href="<?php echo REGULAR_PAGE[$row['way']]; ?>?regular=<?php echo $id; ?>"><?php echo $row['way'] === 'in' ? 'Order it now' : 'Send it now'; ?></a>
        <form action="actions/saveRegular.php" method="post"><?php echo csrfField(); ?><input type="hidden" name="id" value="<?php echo $id; ?>"><button class="btn btn-secondary" name="do" value="skip">Skip <?php echo $due ? 'this time' : 'the next one'; ?></button></form>
      </div>
      <details>
        <summary>Change it</summary>
        <form action="actions/saveRegular.php" method="post">
          <?php echo csrfField(); ?><input type="hidden" name="id" value="<?php echo $id; ?>">
          <div class="when">
            <div><label class="form-label" for="every<?php echo $id; ?>">How often?</label><select class="form-select" id="every<?php echo $id; ?>" name="every"><?php echo $choose($row['every']); ?></select></div>
            <div><label class="form-label" for="next<?php echo $id; ?>">Next time</label><input class="form-control" type="date" id="next<?php echo $id; ?>" name="next" value="<?php echo $row['next']; ?>" required></div>
          </div>
          <ul class="amounts"><?php foreach ($row['lines'] as $n => $line): ?><li><label for="q<?php echo "$id-$n"; ?>"><?php echo $h($names[mb_strtolower($line['sku'])] ?? $line['name']); ?></label><input class="form-control" type="number" inputmode="numeric" id="q<?php echo "$id-$n"; ?>" name="qty[<?php echo $n; ?>]" min="0" max="1000000" step="1" value="<?php echo (int) $line['qty']; ?>"></li><?php endforeach; ?></ul>
          <p class="muted">0 takes an item off.</p>
          <div class="when"><button class="btn" name="do" value="change">Save</button><button class="btn-danger-soft" name="do" value="remove" formnovalidate>Stop repeating it</button></div>
        </form>
      </details>
      <?php endif; ?>
    </li>
    <?php endforeach; ?>
  </ul>
  <?php elseif (!$new): ?>
  <div class="sheet empty-state"><h2>Nothing repeats yet</h2><p>Open an order you placed or sent before and choose Repeat it regularly.</p><a class="btn btn-secondary" href="orderManagement.php">See the orders</a></div>
  <?php endif; ?>
</main>
<?php include 'includes/flash.php'; ?>
</body>
</html>
