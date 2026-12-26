<?php
// exportOrder.php
require_once __DIR__ . '/includes/bootstrap.php';
include 'includes/connection.php';
include_once __DIR__ . '/includes/csv.php';
require 'lib/fpdf/fpdf.php';
include 'includes/orderAccess.php';


// Make sure they’re logged in
if (!isset($_SESSION['userID'])) {
    die("Unauthorized access. Please log in.");
}

$orderID    = $_GET['orderID'] ?? '';
$exportType = strtolower($_GET['type'] ?? 'web');

// Validate orderID
if (empty($orderID)) {
    die("No OrderID provided.");
}

// The order must be in this warehouse, and staff can only see their own
$order = findAccessibleOrder($conn, $orderID);
if (!$order) {
    die("Order not found or you do not have permission.");
}

// Fetch the items
$stmt = $conn->prepare("SELECT * FROM OrderItems WHERE OrderID = ?");
$stmt->bind_param("s", $orderID);
$stmt->execute();
$itemResult = $stmt->get_result();
$items = $itemResult->fetch_all(MYSQLI_ASSOC);
$stmt->close();
include 'includes/photos.php';
$photos = photosOf($conn, (int) $_SESSION['GroupID'], 'delivery', [$orderID])[$orderID] ?? [];
$conn->close();

// --- Handle CSV export ---
if ($exportType === 'csv') {
    header('Content-Type: text/csv');
    header("Content-Disposition: attachment; filename=order_{$orderID}.csv");
    $out = fopen('php://output','w');
    putRow($out, ['SKU','Name','Category','Description','SalesPrice','Stock','Status']);
    foreach ($items as $item) {
        putRow($out, [
            $item['SKU'],
            $item['Name'],
            $item['Category'],
            $item['Description'],
            $item['SalesPrice'],
            $item['Stock'],
            $item['Status'],
        ]);
    }
    fclose($out);
    exit;
}

// --- Handle PDF export ---
if ($exportType === 'pdf') {
    // Start buffering and then clear any stray output
    ob_start();

    $pdf = new FPDF();
    $pdf->AddPage();
    $pdf->SetFont('Arial','B',14);
    $pdf->Cell(0,10,"Order Summary: {$orderID}",0,1,'C');
    $pdf->SetFont('Arial','',12);
    $pdf->Ln(5);
    if ($order['Supplier'] !== null) {
        $pdf->MultiCell(0, 7, 'Supplier: ' . iconv('UTF-8', 'windows-1252//TRANSLIT//IGNORE', $order['Supplier'] . ($order['SupplierAddress'] !== '' ? "\n" . $order['SupplierAddress'] : '')));
    }
    $pdf->Cell(0,10,"Order Date: " . timeHere($order['OrderDate'], 'Y-m-d H:i'),0,1);
    $pdf->Cell(0,10,"Status: {$order['OrderStatus']}",0,1);
    $pdf->Cell(0,10,"Expected Delivery: " . substr((string) $order['ExpectedDeliveryDate'], 0, 10),0,1);
    $pdf->Cell(0,10,"Total Amount: $" . number_format($order['TotalAmount'],2),0,1);
    $pdf->Ln(5);

    // Table header
    $pdf->SetFont('Arial','B',12);
    foreach (['SKU', 'Name','Category','Price','Qty','Status'] as $w) {
        $pdf->Cell(30,10,$w,1);
    }
    $pdf->Ln();

    // Table rows
    $pdf->SetFont('Arial','',11);
    foreach ($items as $row) {
        $pdf->Cell(30,10,$row['SKU'],1);
        $pdf->Cell(30,10,substr($row['Name'],0,15),1);
        $pdf->Cell(30,10,$row['Category'],1);
        $pdf->Cell(30,10,$row['SalesPrice'],1);
        $pdf->Cell(30,10,$row['Stock'],1);
        $pdf->Cell(30,10,$row['Status'],1);
        $pdf->Ln();
    }

    // Remove any buffered HTML and send PDF
    ob_end_clean();
    $pdf->Output('I', "order_{$orderID}.pdf");
    exit;
}

// --- Default: Render Web View ---
include 'includes/indexElements.php';
$isPending = $order['OrderStatus'] === 'pending';
$downloadQuery = fn($type) => htmlspecialchars(http_build_query(['orderID' => $orderID, 'type' => $type]));
// A ready email to the supplier, opened in the person's own mail program. Very long links don't open everywhere.
$mail = '';
if ($isPending && ($order['SupplierEmail'] ?? '') !== '') {
    $body = "Hello,\n\nWe would like to order:\n\n";
    foreach ($items as $item) {
        $body .= (int) $item['Quantity'] . " x {$item['Name']} ({$item['SKU']})\n";
    }
    if (strlen(rawurlencode($body)) > 1500) {
        $body = "Hello,\n\nOur order is in the attached file.\n";
    }
    $body .= "\nOrder number: $orderID\n" . ($order['ExpectedDeliveryDate'] ? 'We need it by ' . date('F j, Y', strtotime($order['ExpectedDeliveryDate'])) . ".\n" : '') . "\nThank you,\n" . ($_SESSION['userName'] ?? '');
    $mail = 'mailto:' . str_replace('%40', '@', rawurlencode($order['SupplierEmail'])) . '?subject=' . rawurlencode("Order $orderID") . '&body=' . rawurlencode(str_replace("\n", "\r\n", $body));
}
$formatDay = fn($value) => $value ? date('M j, Y', strtotime($value)) : '–';
$h     = fn($text) => htmlspecialchars((string) $text);
$units = array_sum(array_map(fn($item) => (int) ($item['Quantity'] ?? $item['Stock']), $items));
$late  = $isPending && $order['ExpectedDeliveryDate'] ? (int) floor((strtotime(localToday()) - strtotime(substr($order['ExpectedDeliveryDate'], 0, 10))) / 86400) : 0;
$whom  = $order['Supplier'] ?? null;
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <?php echo $head; ?>
  <title>Order <?php echo $h($orderID); ?> | Investorage</title>
  <link rel="stylesheet" href="<?php echo asset('css/order.css'); ?>">
</head>
<body class="new">
<?php echo $navActive; ?>

<main class="page">
  <header class="page-header"><div class="titles">
    <a class="back-link" href="orderManagement.php"><i class="fas fa-arrow-left" aria-hidden="true"></i> Orders</a>
    <h1><?php echo $whom !== null ? 'Order from ' . $h($whom) : 'Order ' . $h($orderID); ?></h1></div>
    <div class="head-actions">
      <div class="dropdown"><button type="button" class="btn btn-secondary dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false">More</button>
        <ul class="dropdown-menu dropdown-menu-end">
          <?php if ($mail): ?><li data-needs="orders"><a class="dropdown-item" href="<?php echo $h($mail); ?>">Email the supplier</a></li><?php endif; ?>
          <li data-needs="orders"><a class="dropdown-item" href="regular.php?<?php echo $h(http_build_query(['order' => $orderID, 'way' => 'in'])); ?>">Repeat it regularly</a></li>
          <li><a class="dropdown-item" href="exportOrder.php?<?php echo $downloadQuery('csv'); ?>">Download as spreadsheet</a></li>
          <li><a class="dropdown-item" href="exportOrder.php?<?php echo $downloadQuery('pdf'); ?>" target="_blank">Open as PDF</a></li>
        </ul></div>
      <?php if ($isPending): ?><a data-needs="orders" class="btn btn-secondary" href="editOrder.php?orderID=<?php echo urlencode($orderID); ?>">Edit</a><?php endif; ?>
      <a data-needs="orders" class="btn btn-secondary" href="newOrder.php?<?php echo $h(http_build_query(['again' => $orderID])); ?>">Order the same again</a>
      <?php if ($isPending): ?><a data-needs="stock" class="btn btn-primary" href="receiveOrder.php?orderID=<?php echo urlencode($orderID); ?>">Check it in</a><?php endif; ?>
    </div>
  </header>

  <?php if ($late > 0 && can('orders')): ?>
  <section class="late-note" aria-labelledby="lateTitle"><h2 id="lateTitle"><?php echo $late, $late === 1 ? ' day' : ' days'; ?> late</h2>
    <p><?php echo $whom === null ? 'Add who it is from under Edit to have their phone number here.' : (($order['SupplierPhone'] ?? '') === '' && $mail === '' ? 'Add a phone number or email to ' . $h($whom) . ' to have it here.' : 'Ask ' . $h($whom) . ' where it is.'); ?></p>
    <?php if (($order['SupplierPhone'] ?? '') !== ''): ?><a class="btn" href="tel:<?php echo $h(preg_replace('/[^0-9+*#,]/', '', $order['SupplierPhone'])); ?>">Call <?php echo $h($order['SupplierPhone']); ?></a><?php endif; ?>
    <?php if ($mail): ?><a class="btn btn-secondary" href="mailto:<?php echo $h(str_replace('%40', '@', rawurlencode($order['SupplierEmail'])) . '?subject=' . rawurlencode("Where is order $orderID?") . '&body=' . rawurlencode("Hello,\r\n\r\nWe expected order $orderID on " . date('F j', strtotime($order['ExpectedDeliveryDate'])) . ", but it hasn't arrived. When can we expect it?\r\n\r\nThank you,\r\n" . ($_SESSION['userName'] ?? ''))); ?>">Email them</a><?php endif; ?>
    <a class="btn btn-secondary" href="editOrder.php?orderID=<?php echo urlencode($orderID); ?>">Change the date</a></section>
  <?php endif; ?>

  <div class="one-order">
    <div class="order-main">
      <ul class="sheet order-lines" aria-label="Items in this order">
        <?php foreach ($items as $item): $qty = (int) ($item['Quantity'] ?? $item['Stock']); ?>
        <li><div><h2><?php echo own($item['Name']); ?></h2><p class="muted"><?php echo $h($item['SKU']); ?></p></div>
          <span>$<?php echo number_format((float) $item['SalesPrice'], 2); ?></span><b><?php echo number_format($qty); ?></b></li>
        <?php endforeach; ?>
      </ul>
      <?php if ($photos || can('stock')): ?><section aria-labelledby="photosTitle"><h2 id="photosTitle">Photos of the delivery</h2><p class="muted">Take some if a box is damaged, to show the supplier.</p><?php echo photoStrip('delivery', $orderID, $photos, 'the delivery', can('stock')); ?></section><?php endif; ?>
    </div>
    <dl class="panel panel-pad facts">
      <div><dt>Status</dt><dd><?php echo !$isPending ? '<span class="pill pill-ok">Received</span>' : ($late > 0 ? '<span class="pill pill-low">' . $late . ($late === 1 ? ' day' : ' days') . ' late</span>' : '<span class="pill pill-watch">On its way</span>'); ?></dd></div>
      <?php if ($whom !== null): ?><div><dt>Supplier</dt><dd><a href="contact.php?id=<?php echo (int) $order['ContactID']; ?>"><?php echo own($whom); ?></a></dd></div><?php endif; ?>
      <div><dt>Ordered</dt><dd><?php echo timeHere($order['OrderDate']); ?></dd></div>
      <div><dt><?php echo $isPending ? 'Expected' : 'Received'; ?></dt><dd><?php echo $isPending ? $formatDay($order['ExpectedDeliveryDate']) : ($order['DateCompleted'] ? timeHere($order['DateCompleted']) : '–'); ?></dd></div>
      <div><dt>Units</dt><dd><?php echo number_format($units); ?></dd></div>
      <div><dt>Total</dt><dd>$<?php echo number_format((float) $order['TotalAmount'], 2); ?></dd></div>
      <div><dt>Order number</dt><dd><?php echo $h($orderID); ?></dd></div>
    </dl>
  </div>
</main>
<?php include 'includes/flash.php'; ?>
<script src="<?php echo asset('js/photos.js'); ?>"></script>
</body>
</html>
