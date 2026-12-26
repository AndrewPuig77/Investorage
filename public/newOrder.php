<?php
// newOrder.php - type in an order that is on its way. assets/js/neworder.js runs the list, actions/createOrder.php saves it.
require_once __DIR__ . '/includes/bootstrap.php';
include 'includes/connection.php';
include 'includes/indexElements.php';
include 'includes/contacts.php';

if (!isset($_SESSION["userID"], $_SESSION["GroupID"])) {
    header("Location: logIn.php");
    exit();
}
$GroupID = (int) $_SESSION["GroupID"];
$from    = is_string($_GET['from'] ?? null) ? findContact($conn, $GroupID, (int) $_GET['from']) : null;   // coming from a supplier's page
$from    = $from && $from['Kind'] === 'supplier' ? $from['Name'] : '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <?php echo $head; ?>
  <title>Add an order | Investorage</title>
  <link rel="stylesheet" href="<?php echo asset('css/orders.css'); ?>">
  <script src="<?php echo asset('js/neworder.js'); ?>" defer></script>
</head>
<body class="new">
<?php echo $navActive; ?>

<main class="page">
  <header class="page-header">
    <div class="titles">
      <a class="back-link" href="orderManagement.php"><i class="fas fa-arrow-left" aria-hidden="true"></i> Orders</a>
      <h1>Add an order</h1>
    </div>
    <a href="orderImport.php" class="btn btn-secondary">Upload a file instead</a>
  </header>
  <noscript><p class="alert alert-warning">This page needs JavaScript. You can <a class="alert-link" href="orderImport.php">upload a file</a> instead.</p></noscript>

  <form id="order" class="new-order" method="post" action="actions/createOrder.php" novalidate>
    <?php echo csrfField(); ?>
    <input type="hidden" name="key" value="ORD<?php echo strtoupper(randomCode()); ?>">
    <div class="new-lines">
      <div class="finder">
        <label class="form-label" for="find">What did you order?</label>
        <input class="form-control" type="search" id="find" autocomplete="off" autocapitalize="off" spellcheck="false" maxlength="100" placeholder="Type a name, or type or scan a SKU" aria-describedby="findHint" data-scan="an item" data-scan-many>
        <ul class="sheet found" id="found" hidden></ul>
      </div>
      <p class="muted" id="findHint">Pick an item from your inventory, or add one you haven't had before.</p>
      <ol class="sheet order-lines" id="lines" hidden></ol>
    </div>
    <aside class="panel panel-pad order-side" aria-label="Order details">
      <div><label class="form-label" for="supplier">Who is it from?</label>
        <input class="form-control" type="text" id="supplier" name="supplier" maxlength="190" autocomplete="off" list="suppliers" value="<?php echo htmlspecialchars($from); ?>">
        <?php echo contactOptions($conn, $GroupID, 'supplier', 'suppliers'); ?>
        <p class="field-hint">A new name is added to your suppliers.</p></div>
      <div><label class="form-label" for="expected">When will it arrive?</label>
        <input class="form-control" type="date" id="expected" name="expected" min="<?php echo localToday(); ?>" value="<?php echo date('Y-m-d', strtotime(localToday() . ' +7 days')); ?>">
        <p class="field-hint">Leave it empty if you don't know yet.</p></div>
      <div><label class="form-label" for="orderNumber">Order number, if you have one</label>
        <input class="form-control" type="text" id="orderNumber" name="orderNumber" maxlength="60" autocomplete="off">
        <p class="field-hint">Left empty, it gets one by itself.</p></div>
      <dl class="order-total"><dt>Total</dt><dd id="total">$0.00</dd></dl>
      <p class="field-error" id="problem" role="alert" hidden></p>
      <button class="btn btn-primary" id="save">Save the order</button>
    </aside>
  </form>
  <p class="visually-hidden" id="said" role="status"></p>
</main>
</body>
</html>
