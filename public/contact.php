<?php
// contact.php - one supplier or customer (?id=) with their orders, or adding a new one (?kind=)
require_once __DIR__ . '/includes/bootstrap.php';
include 'includes/connection.php';
include 'includes/indexElements.php';
include 'includes/orderList.php';
include 'includes/contacts.php';
include 'includes/sales.php';

if (!isset($_SESSION["userID"], $_SESSION["GroupID"])) {
    header("Location: logIn.php");
    exit();
}
$GroupID = (int) $_SESSION["GroupID"];
$_GET    = array_filter($_GET, 'is_string');
$contact = null;
if (isset($_GET['id']) && !($contact = findContact($conn, $GroupID, (int) $_GET['id']))) {
    header("Location: contacts.php?error=" . urlencode("That one is no longer in your list."));
    exit();
}
$id   = (int) ($contact['ContactID'] ?? 0);
$kind = $contact['Kind'] ?? (($_GET['kind'] ?? '') === 'customer' ? 'customer' : 'supplier');
$orders = $items = [];
$wait   = null;   // the days their deliveries took, on average
$totals = ['n' => 0, 'money' => 0];
if ($id && $kind === 'supplier') {
    $totals = orderRows($conn, "SELECT COUNT(*) AS n, COALESCE(SUM(TotalAmount), 0) AS money, SUM(OrderStatus = 'complete' AND ExpectedDeliveryDate IS NOT NULL) AS dated,
        SUM(OrderStatus = 'complete' AND DATE(DateCompleted + INTERVAL " . zoneOffset() . " SECOND) <= DATE(ExpectedDeliveryDate)) AS onTime FROM Orders WHERE ContactID = ?", "i", [$id])[0];
    $orders = orderRows($conn, "SELECT OrderID AS id, OrderDate AS day, OrderStatus = 'pending' AS waiting, TotalAmount AS money, UserID FROM Orders WHERE ContactID = ? ORDER BY OrderDate DESC, OrderID LIMIT 10", "i", [$id]);
    $wait   = $contact['LeadDays'] === null ? deliveryDays($conn, [$id])[$id] ?? null : null;
    $items  = orderRows($conn, "SELECT SKU, Name, Stock, LowStockWarning, CostPrice FROM Inventory WHERE GroupID = ? AND SupplierID = ? ORDER BY Stock - LowStockWarning, Name LIMIT 11", "ii", [$GroupID, $id]);
} elseif ($id) {
    $totals = orderRows($conn, "SELECT COUNT(*) AS n, COALESCE(SUM(TotalValue), 0) AS money FROM ExportOrders WHERE ContactID = ?", "i", [$id])[0];
    $orders = orderRows($conn, "SELECT ExportOrderID AS id, ExportDate AS day, 0 AS waiting, TotalValue AS money, UserID FROM ExportOrders WHERE ContactID = ? ORDER BY ExportDate DESC, ExportOrderID LIMIT 10", "i", [$id]);
}
$names = $id && can('approve') ? contactOptions($conn, $GroupID, $kind, 'others') : '';
$conn->close();
$h     = fn($text) => htmlspecialchars((string) $text);
$value = fn($key) => $h($contact[$key] ?? '');
$title = $id ? $contact['Name'] : "Add a $kind";
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <?php echo $head; ?>
  <title><?php echo $id ? own($title) : $h($title); ?> | Investorage</title>
  <link rel="stylesheet" href="<?php echo asset('css/orders.css'); ?>">
</head>
<body class="new">
<?php echo $navActive; ?>

<main class="page">
  <header class="page-header">
    <div class="titles">
      <a class="back-link" href="contacts.php?kind=<?php echo $kind; ?>"><i class="fas fa-arrow-left" aria-hidden="true"></i> <?php echo CONTACT_KINDS[$kind]; ?></a>
      <h1><?php echo $id ? own($title) : $h($title); ?></h1>
    </div>
    <?php if ($id && $kind === 'supplier'): ?><a data-needs="orders" class="btn btn-primary" href="newOrder.php?from=<?php echo $id; ?>">Add an order</a>
    <?php elseif ($id && can('send')): ?><a class="btn btn-primary" href="warehouseExport.php?to=<?php echo $id; ?>">Send stock</a><?php endif; ?>
  </header>

  <div class="contact-page<?php echo $id ? '' : ' alone'; ?>">
    <?php if ($id): ?>
    <div class="contact-main">
      <section aria-labelledby="ordersTitle">
        <h2 id="ordersTitle"><?php echo $kind === 'supplier' ? 'Orders from them' : 'Sent to them'; ?></h2>
        <?php if ($orders): ?>
        <p class="muted"><?php echo number_format($totals['n']), (int) $totals['n'] === 1 ? ' order' : ' orders'; ?>, $<?php echo number_format((float) $totals['money'], 2); ?> in all<?php echo !empty($totals['dated']) ? '. ' . number_format($totals['onTime']) . ' of ' . number_format($totals['dated']) . ((int) $totals['dated'] === 1 ? ' delivery' : ' deliveries') . ' came on time' : ''; ?>.</p>
        <ul class="sheet contact-list">
          <?php foreach ($orders as $o):
              $canOpen = $kind === 'customer' || can('anyOrder') || (int) $o['UserID'] === (int) $_SESSION['userID'];
              $link = $kind === 'customer' ? 'exportWarehouseManagement.php?' . http_build_query(['exportOrderID' => $o['id'], 'type' => 'web']) : 'exportOrder.php?' . http_build_query(['orderID' => $o['id'], 'type' => 'web']); ?>
          <li><span><?php echo $canOpen ? '<a href="' . $h($link) . '">' . $h($o['id']) . '</a>' : $h($o['id']); ?></span><span class="muted"><?php echo dayHere($o['day']), $o['waiting'] ? ', on the way' : ''; ?></span><b>$<?php echo number_format((float) $o['money'], 2); ?></b></li>
          <?php endforeach; ?>
        </ul>
        <?php if ($totals['n'] > count($orders)): ?><p><a href="<?php echo $kind === 'supplier' ? 'orderManagement.php' : 'exportWarehouseView.php'; ?>?from=<?php echo $id; ?>">See all <?php echo number_format($totals['n']); ?> orders</a></p><?php endif; ?>
        <?php else: ?><p class="muted">Nothing yet.</p><?php endif; ?>
      </section>
      <?php if ($items): ?>
      <section aria-labelledby="itemsTitle">
        <h2 id="itemsTitle">What you buy from them</h2>
        <ul class="sheet contact-list">
          <?php foreach (array_slice($items, 0, 10) as $i): ?>
          <li><span><a href="searchInventory.php?<?php echo $h(http_build_query(['search' => $i['SKU'], 'edit' => $i['SKU']])); ?>"><?php echo own($i['Name']); ?></a></span><span class="muted"><?php echo number_format($i['Stock']); ?> in stock<?php echo $i['Stock'] <= $i['LowStockWarning'] ? ' <span class="pill pill-low">Low</span>' : ''; ?></span><b><?php echo $i['CostPrice'] !== null ? '$' . number_format((float) $i['CostPrice'], 2) : ''; ?></b></li>
          <?php endforeach; ?>
        </ul>
        <p><a href="searchInventory.php?supplier=<?php echo $id; ?>"><?php echo count($items) > 10 ? 'See everything you buy from them' : 'Open these in Inventory to reorder'; ?></a></p>
      </section>
      <?php endif; ?>
    </div>
    <?php endif; ?>

    <aside class="contact-side" aria-label="Details">
      <form class="panel panel-pad contact-form" action="actions/saveContact.php" method="post">
        <?php echo csrfField(); ?>
        <input type="hidden" name="id" value="<?php echo $id; ?>"><input type="hidden" name="kind" value="<?php echo $kind; ?>">
        <div><label class="form-label" for="name">Name</label><input class="form-control" id="name" name="name" maxlength="190" required autocomplete="off" value="<?php echo $value('Name'); ?>"></div>
        <div><label class="form-label" for="phone">Phone</label><input class="form-control" type="tel" id="phone" name="phone" maxlength="50" autocomplete="off" value="<?php echo $value('Phone'); ?>">
          <?php if ($value('Phone') !== ''): ?><a href="tel:<?php echo $h(preg_replace('/[^0-9+*#,;]/', '', $contact['Phone'])); ?>">Call</a><?php endif; ?></div>
        <div><label class="form-label" for="email">Email</label><input class="form-control" type="email" id="email" name="email" maxlength="190" autocomplete="off" value="<?php echo $value('Email'); ?>">
          <?php if ($value('Email') !== ''): ?><a href="mailto:<?php echo $h(str_replace('%40', '@', rawurlencode($contact['Email']))); ?>">Write an email</a><?php endif; ?></div>
        <div><label class="form-label" for="address">Address</label><textarea class="form-control" id="address" name="address" rows="3" maxlength="500"><?php echo $value('Address'); ?></textarea></div>
        <?php if ($kind === 'supplier'): ?><div><label class="form-label" for="wait">Days until a delivery comes</label><input class="form-control" type="number" id="wait" name="wait" min="0" max="365" step="1" inputmode="numeric" aria-describedby="waitHelp" value="<?php echo $value('LeadDays'); ?>">
          <small class="muted" id="waitHelp"><?php echo $wait !== null ? "Until now about $wait. " : ''; ?>Used to work out how much to order.<?php echo $wait !== null ? ' Leave it empty to use the average.' : ''; ?></small></div><?php endif; ?>
        <div><label class="form-label" for="notes">Notes</label><textarea class="form-control" id="notes" name="notes" rows="3" maxlength="2000" placeholder="<?php echo $kind === 'supplier' ? 'Your customer number, who to ask for' : 'Opening times, where to unload'; ?>"><?php echo $value('Notes'); ?></textarea></div>
        <button data-needs="contacts" class="btn btn-primary"><?php echo $id ? 'Save' : "Add the $kind"; ?></button>
      </form>
      <?php if ($id && can('approve')): ?>
      <details class="contact-more">
        <summary>Remove, or join with another</summary>
        <form action="actions/saveContact.php" method="post" data-confirm="Join them? All orders move to the other name, and <?php echo $value('Name'); ?> goes away. This can't be undone.">
          <?php echo csrfField(), $names; ?>
          <input type="hidden" name="id" value="<?php echo $id; ?>">
          <label class="form-label" for="other">In the list twice? The name to keep</label>
          <input class="form-control" id="other" name="other" list="others" maxlength="190" required autocomplete="off">
          <button class="btn btn-secondary" name="do" value="join">Join them</button>
        </form>
        <form action="actions/saveContact.php" method="post" data-confirm="Remove <?php echo $value('Name'); ?>?<?php echo $totals['n'] ? ' Their orders stay.' : ''; ?>">
          <?php echo csrfField(); ?><input type="hidden" name="id" value="<?php echo $id; ?>">
          <button class="btn-danger-soft" name="do" value="remove">Remove this <?php echo $kind; ?></button>
        </form>
      </details>
      <?php endif; ?>
    </aside>
  </div>
</main>
<?php include 'includes/flash.php'; echo ORDER_SCRIPT; ?>
</body>
</html>
