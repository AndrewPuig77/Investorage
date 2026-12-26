<?php
// contacts.php - suppliers (?kind=supplier) and customers (?kind=customer)
require_once __DIR__ . '/includes/bootstrap.php';
include 'includes/connection.php';
include 'includes/indexElements.php';
include 'includes/orderList.php';
include 'includes/contacts.php';

if (!isset($_SESSION["userID"], $_SESSION["GroupID"])) {
    header("Location: logIn.php");
    exit();
}
$GroupID  = (int) $_SESSION["GroupID"];
$_GET     = array_filter($_GET, 'is_string');
$kind     = ($_GET['kind'] ?? '') === 'customer' ? 'customer' : 'supplier';
$find     = trim($_GET['find'] ?? '');
$counts   = array_column(orderRows($conn, "SELECT Kind, COUNT(*) AS n FROM Contacts WHERE GroupID = ? AND Removed = 0 GROUP BY Kind", "i", [$GroupID]), 'n', 'Kind');

$from   = "FROM Contacts WHERE GroupID = ? AND Kind = ? AND Removed = 0";
$types  = "is";
$values = [$GroupID, $kind];
if ($find !== '') {
    $from  .= " AND (Name LIKE ? OR Email LIKE ? OR Phone LIKE ? OR Address LIKE ?)";
    $types .= "ssss";
    array_push($values, ...array_fill(0, 4, '%' . addcslashes($find, '\\%_') . '%'));
}
$total      = (int) orderRows($conn, "SELECT COUNT(*) AS n $from", $types, $values)[0]['n'];
$totalPages = (int) ceil($total / ORDERS_PER_PAGE);
$page       = min(max(1, (int) ($_GET['page'] ?? 1)), max(1, $totalPages));
$contacts   = orderRows($conn, "SELECT ContactID, Name, Email, Phone, Address $from ORDER BY Name, ContactID LIMIT " . ORDERS_PER_PAGE . " OFFSET " . (($page - 1) * ORDERS_PER_PAGE), $types, $values);

$orders = [];
if ($contacts) {
    [$table, $date] = $kind === 'supplier' ? ['Orders', 'OrderDate'] : ['ExportOrders', 'ExportDate'];
    $ids    = array_column($contacts, 'ContactID');
    $orders = array_column(orderRows($conn, "SELECT ContactID, COUNT(*) AS n, MAX($date) AS last FROM $table WHERE ContactID IN (" . implode(',', array_fill(0, count($ids), '?')) . ") GROUP BY ContactID", str_repeat('i', count($ids)), $ids), null, 'ContactID');
}
$conn->close();
$h   = fn($text) => htmlspecialchars((string) $text);
$tab = fn($which) => '<a href="contacts.php?kind=' . $which . '"' . ($which === $kind ? ' class="active" aria-current="page"' : '') . '>' . CONTACT_KINDS[$which] . ' <span class="tab-count">' . number_format($counts[$which] ?? 0) . '</span></a>';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <?php echo $head; ?>
  <title><?php echo CONTACT_KINDS[$kind]; ?> | Investorage</title>
  <link rel="stylesheet" href="<?php echo asset('css/orders.css'); ?>">
</head>
<body class="new">
<?php echo $navActive; ?>

<main class="page">
  <header class="page-header">
    <div class="titles">
      <a class="back-link" href="<?php echo $kind === 'supplier' ? 'orderManagement.php' : 'exportWarehouseView.php'; ?>"><i class="fas fa-arrow-left" aria-hidden="true"></i> Orders</a>
      <h1><?php echo CONTACT_KINDS[$kind]; ?></h1>
    </div>
    <a href="contact.php?kind=<?php echo $kind; ?>" class="btn btn-primary" data-needs="contacts">Add a <?php echo $kind; ?></a>
  </header>
  <nav class="tabs" aria-label="Suppliers or customers"><?php echo $tab('supplier'), $tab('customer'); ?></nav>

  <?php if (!empty($counts[$kind])): ?>
  <form class="order-find" method="get" role="search">
    <input type="hidden" name="kind" value="<?php echo $kind; ?>">
    <input class="form-control" type="search" name="find" aria-label="Find a <?php echo $kind; ?>" placeholder="Find a <?php echo $kind; ?>" value="<?php echo $h($find); ?>">
    <button class="btn btn-secondary">Find</button>
  </form>
  <?php endif; ?>

  <?php if ($contacts): ?>
  <ul class="sheet orders">
    <?php foreach ($contacts as $c): $its = $orders[$c['ContactID']] ?? null; $reach = array_filter([$c['Phone'], $c['Email'], $c['Address']], 'strlen'); ?>
    <li class="order contact-row">
      <div><h2><a href="contact.php?id=<?php echo (int) $c['ContactID']; ?>"><?php echo $h($c['Name']); ?></a></h2>
        <p><?php echo $reach ? $h(implode(', ', $reach)) : 'No contact details yet'; ?></p></div>
      <p><?php echo $its ? number_format($its['n']) . ((int) $its['n'] === 1 ? ' order' : ' orders') . ', last ' . date(date('Y', strtotime($its['last'])) === date('Y') ? 'M j' : 'M j, Y', strtotime($its['last'])) : 'No orders yet'; ?></p>
    </li>
    <?php endforeach; ?>
  </ul>
  <?php echo pager($page, $totalPages, fn($n) => 'contacts.php?' . http_build_query(array_filter(['kind' => $kind, 'find' => $find, 'page' => $n > 1 ? (string) $n : ''], 'strlen'))); ?>
  <?php elseif (!empty($counts[$kind])): ?>
  <div class="sheet empty-state"><h2>Nothing matches</h2><a href="contacts.php?kind=<?php echo $kind; ?>" class="btn btn-secondary">Show all <?php echo $kind; ?>s</a></div>
  <?php else: ?>
  <div class="sheet empty-state"><h2>No <?php echo $kind; ?>s yet</h2><p><?php echo $kind === 'supplier' ? 'Say who an order is from and they show up here by themselves.' : 'Every place you send stock to shows up here by itself.'; ?></p><a href="contact.php?kind=<?php echo $kind; ?>" class="btn" data-needs="contacts">Add a <?php echo $kind; ?></a></div>
  <?php endif; ?>
</main>
<?php include 'includes/flash.php'; ?>
</body>
</html>
