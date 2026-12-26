<?php
// week.php - the last 7 days on one page, and what to do about it
require_once __DIR__ . '/includes/bootstrap.php';
include 'includes/connection.php';
include 'includes/indexElements.php';
include 'includes/picking.php';
include 'includes/sales.php';
include 'includes/week.php';

if (!isset($_SESSION["userID"], $_SESSION["GroupID"])) {
    header("Location: logIn.php");
    exit();
}
$GroupID = (int) $_SESSION["GroupID"];
$now     = periodNumbers($conn, $GroupID, 7, 7);
$before  = periodNumbers($conn, $GroupID, 14, 7);
$top     = topSellers($conn, $GroupID, 7);
$out     = runningOut($conn, $GroupID);
$still   = notMoving($conn, $GroupID);
$late    = pickRows($conn, "SELECT o.OrderID, o.UserID, o.ExpectedDeliveryDate, c.Name AS Supplier FROM Orders o INNER JOIN RoleAccess r ON r.UserID = o.UserID LEFT JOIN Contacts c ON c.ContactID = o.ContactID
    WHERE r.GroupID = ? AND o.OrderStatus = 'pending' AND o.ExpectedDeliveryDate < ? ORDER BY o.ExpectedDeliveryDate LIMIT 10", "is", $GroupID, localToday());
$conn->close();
$h     = fn($text) => htmlspecialchars((string) $text);
$n     = fn($number) => number_format($number);
$item  = fn($row) => '<a href="item.php?' . $h(http_build_query(['sku' => $row['SKU']])) . '">' . own($row['Name']) . '</a>';
$than  = function ($new, $old, $money = false) use ($n) {   // "12 more than the week before"
    $gap = $new - $old;
    return abs($gap) < .5 ? 'The same as the week before' : ($money ? '$' : '') . $n(abs($gap)) . ($gap > 0 ? ' more' : ' less') . ' than the week before';
};
$groups = [];   // one order for each supplier
foreach ($out as $row) $groups[$row['SupplierID'] ?? 0][] = $row;
$tz = new DateTimeZone(userZone());
$figures = [
    ['Sent', $n($now['units']) . ($now['units'] === 1 ? ' unit' : ' units'), $than($now['units'], $before['units'])],
    ['Worth', '$' . $n($now['value']), $than($now['value'], $before['value'], true)],
    ['Orders sent', $n($now['orders']), $than($now['orders'], $before['orders'])],
    ['Deliveries', $n($now['deliveries']), $now['spent'] ? 'For $' . $n($now['spent']) : 'None came in'],
    ['Came back', $n($now['returned']) . ($now['returned'] === 1 ? ' unit' : ' units'), $now['damaged'] ? $n($now['damaged']) . ' damaged' : 'None damaged'],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <?php echo $head; ?>
  <title>Your week | Investorage</title>
  <link rel="stylesheet" href="<?php echo asset('css/week.css'); ?>">
</head>
<body class="new">
<?php echo $navActive; ?>

<main class="page week">
  <header class="page-header"><div class="titles">
    <a class="back-link" href="activeHome.php"><i class="fas fa-arrow-left" aria-hidden="true"></i> Dashboard</a>
    <h1>Your week</h1><p class="muted"><?php echo (new DateTime('-6 days', $tz))->format('M j'), ' to ', (new DateTime('now', $tz))->format('M j'); ?></p></div>
    <button type="button" class="btn btn-secondary" onclick="print()">Print it</button>
  </header>

  <dl class="week-figures"><?php foreach ($figures as [$name, $value, $note]): ?><div><dt><?php echo $name; ?></dt><dd><?php echo $value; ?></dd><dd class="muted"><?php echo $note; ?></dd></div><?php endforeach; ?></dl>

  <section aria-labelledby="outTitle">
    <h2 id="outTitle">Order these now</h2>
    <?php if ($out): ?>
    <p class="muted">At the speed they sell, they run out before a new delivery can get here.</p>
    <?php foreach ($groups as $id => $rows): $add = []; foreach ($rows as $row) $add[$row['SKU']] = $row['order']; ?>
    <div class="sheet run-out">
      <div class="who"><h3><?php echo $id ? $h($rows[0]['Supplier']) : 'No usual supplier'; ?></h3>
        <a data-needs="orders" class="btn btn-secondary" href="newOrder.php?<?php echo $h(http_build_query(['from' => $id ?: '', 'add' => array_slice($add, 0, 40, true)])); ?>">Order <?php echo count($rows) === 1 ? 'it' : (count($rows) > 40 ? 'the first 40' : 'these ' . count($rows)); ?><span class="visually-hidden"> from <?php echo $id ? $h($rows[0]['Supplier']) : 'someone'; ?></span></a></div>
      <ul><?php foreach (array_slice($rows, 0, 10) as $row): ?><li><b><?php echo $item($row); ?></b><span><?php echo $n($row['Stock']); ?> left, <?php echo $row['left'] < 1 ? 'gone today' : 'gone in ' . $row['left'] . ($row['left'] === 1 ? ' day' : ' days'); ?></span><span class="muted"><?php echo $row['wait'], $row['wait'] === 1 ? ' day' : ' days'; ?> to arrive</span></li><?php endforeach; ?></ul>
      <?php if (count($rows) > 10): ?><p class="muted more">and <?php echo count($rows) - 10; ?> more</p><?php endif; ?>
    </div>
    <?php endforeach; ?>
    <?php else: ?><p class="muted">Nothing will run out before a new delivery could come.</p><?php endif; ?>
  </section>

  <div class="week-three">
    <section aria-labelledby="topTitle"><h2 id="topTitle">Went out most</h2>
      <?php if ($top): ?><ol class="sheet"><?php foreach ($top as $row): ?><li><?php echo $item($row); ?><b><?php echo $n($row['units']); ?></b></li><?php endforeach; ?></ol><?php else: ?><p class="muted">Nothing was sent this week.</p><?php endif; ?></section>
    <section aria-labelledby="lateTitle"><h2 id="lateTitle">Late deliveries</h2>
      <?php if ($late): ?><ul class="sheet"><?php foreach ($late as $row): $name = $row['Supplier'] ?? $row['OrderID']; ?><li><?php echo can('anyOrder') || (int) $row['UserID'] === (int) $_SESSION['userID'] ? '<a href="exportOrder.php?' . $h(http_build_query(['orderID' => $row['OrderID']])) . '">' . $h($name) . '</a>' : $h($name); ?><b>due <?php echo date('M j', strtotime($row['ExpectedDeliveryDate'])); ?></b></li><?php endforeach; ?></ul><?php else: ?><p class="muted">None. Everything is on time.</p><?php endif; ?></section>
    <section aria-labelledby="stillTitle"><h2 id="stillTitle">Not selling</h2>
      <?php if ($still): ?><ul class="sheet"><?php foreach ($still as $row): ?><li><?php echo $item($row); ?><b>$<?php echo $n($row['value']); ?></b></li><?php endforeach; ?></ul><p class="muted">Money in items that didn't go out for <?php echo SPEED_DAYS; ?> days.</p><?php else: ?><p class="muted">Nothing has been here for <?php echo SPEED_DAYS; ?> days without going out.</p><?php endif; ?></section>
  </div>
</main>
<?php include 'includes/flash.php'; ?>
</body>
</html>
