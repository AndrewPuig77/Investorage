<?php
// exportWarehouseManagement.php - one export order as a page, CSV or PDF
require_once __DIR__ . '/includes/bootstrap.php';
ob_start(); // Prevent any output before PDF headers
include 'includes/connection.php';
include_once __DIR__ . '/includes/csv.php';
require('lib/fpdf/fpdf.php');
include 'includes/batches.php';
include 'includes/picking.php';
include 'includes/photos.php';
include_once __DIR__ . '/includes/returns.php';


if (!isset($_SESSION["userID"], $_SESSION["GroupID"])) {
    header("Location: logIn.php");
    exit();
}

$exportOrderID = $_GET['exportOrderID'] ?? '';
$exportType    = strtolower($_GET['type'] ?? 'web');
$GroupID       = $_SESSION["GroupID"];
$canPdf        = can('reports');

if (!is_string($exportOrderID) || $exportOrderID === '') {
    header("Location: exportWarehouseView.php?error=" . urlencode("Choose an export to view."));
    exit();
}
if (!$canPdf && $exportType === 'pdf') {
    header("Location: exportWarehouseView.php?error=" . urlencode("Your role doesn't include PDFs of what was sent."));
    exit();
}

// The export, from anyone in this warehouse
$stmt = $conn->prepare("SELECT e.*, c.Address FROM ExportOrders e LEFT JOIN Contacts c ON c.ContactID = e.ContactID WHERE e.ExportOrderID = ? AND e.GroupID = ?");
$stmt->bind_param("si", $exportOrderID, $GroupID);
$stmt->execute();
$order = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$order) {
    header("Location: exportWarehouseView.php?error=" . urlencode("That export isn't in your warehouse."));
    exit();
}

// Its items, with names and prices from inventory (kept even if the item has since been removed)
$itemQuery = "SELECT e.SKU, i.Name, e.Category, COALESCE(e.Price, i.SalesPrice) AS SalesPrice, e.QuantityExported
              FROM ExportOrderItems e
              LEFT JOIN Inventory i ON e.SKU = i.SKU AND i.GroupID = ?
              WHERE e.ExportOrderID = ?";
$stmt = $conn->prepare($itemQuery);
$stmt->bind_param("is", $GroupID, $exportOrderID);
$stmt->execute();
$items = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Which batches went with it: [SKU => "Batch L1, expires Jan 3, 2027 (4)"]
$stmt = $conn->prepare("SELECT SKU, Code, Expires, Quantity FROM ExportBatches WHERE ExportOrderID = ? AND GroupID = ? ORDER BY ExportBatchID");
$stmt->bind_param("si", $exportOrderID, $GroupID);
$stmt->execute();
$sentBatches = [];
foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $batch) {
    $sentBatches[$batch['SKU']][] = batchName($batch) . ' (' . number_format($batch['Quantity']) . ')';
}
$sentBatches = array_map(fn($names) => implode('; ', $names), $sentBatches);
$stmt->close();
$returned = pickRows($conn, "SELECT Name, Quantity, State, Reason, Note, PhotoKey, CreatedAt FROM Returns WHERE ExportOrderID = ? AND GroupID = ? ORDER BY ReturnID DESC", "si", $exportOrderID, $GroupID);
$photos   = photosOf($conn, $GroupID, 'return', array_column($returned, 'PhotoKey'));
$sender   = pickRows($conn, "SELECT userName FROM RoleAccess WHERE UserID = ? AND GroupID = ?", "ii", (int) $order['UserID'], $GroupID)[0]['userName'] ?? null;
$conn->close();

switch ($exportType) {
    case 'csv':
        ob_end_clean();
        header('Content-Type: text/csv');
        header('Content-Disposition: attachment; filename="export_' . preg_replace('/[^A-Za-z0-9_-]/', '', $exportOrderID) . '.csv"');
        $output = fopen('php://output', 'w');
        putRow($output, ['SKU', 'Name', 'Category', 'Sales Price', 'Quantity Exported', 'Batches']);
        foreach ($items as $item) {
            putRow($output, [
                $item['SKU'],
                $item['Name'] ?? '(removed item)',
                $item['Category'],
                $item['SalesPrice'],
                $item['QuantityExported'],
                $sentBatches[$item['SKU']] ?? ''
            ]);
        }
        fclose($output);
        exit();

    case 'pdf':
        $pdf = new FPDF();
        $pdf->AddPage();
        $pdf->SetFont('Arial', 'B', 14);
        $pdf->Cell(0, 10, "Export Order: $exportOrderID", 0, 1, 'C');
        $pdf->SetFont('Arial', '', 12);
        $pdf->Ln(5);
        $pdf->MultiCell(0, 7, "Location: " . iconv('UTF-8', 'windows-1252//TRANSLIT//IGNORE', $order['Destination'] . (($order['Address'] ?? '') !== '' ? "\n" . $order['Address'] : '')));
        $pdf->Cell(0, 10, "Date: " . timeHere($order['ExportDate'], 'Y-m-d H:i'), 0, 1);
        $pdf->Ln(5);
        $pdf->SetFont('Arial', 'B', 12);
        $pdf->Cell(30, 10, 'SKU', 1);
        $pdf->Cell(50, 10, 'Name', 1);
        $pdf->Cell(30, 10, 'Category', 1);
        $pdf->Cell(30, 10, 'Sales Price', 1);
        $pdf->Cell(30, 10, 'Quantity', 1);
        $pdf->Ln();
        $pdf->SetFont('Arial', '', 11);
        foreach ($items as $item) {
            $pdf->Cell(30, 10, $item['SKU'], 1);
            $pdf->Cell(50, 10, $item['Name'] ?? '(removed item)', 1);
            $pdf->Cell(30, 10, $item['Category'], 1);
            $pdf->Cell(30, 10, $item['SalesPrice'] !== null ? "$" . number_format($item['SalesPrice'], 2) : '-', 1);
            $pdf->Cell(30, 10, $item['QuantityExported'], 1);
            $pdf->Ln();
        }
        if ($sentBatches) {
            $pdf->Ln(5);
            $pdf->SetFont('Arial', 'B', 12);
            $pdf->Cell(0, 10, 'Batches', 0, 1);
            $pdf->SetFont('Arial', '', 11);
            foreach ($sentBatches as $sku => $names) {
                $pdf->MultiCell(0, 7, iconv('UTF-8', 'windows-1252//TRANSLIT//IGNORE', "$sku: $names"));
            }
        }
        ob_end_clean(); // Clear the buffer before output
        $pdf->Output("I", "export_$exportOrderID.pdf");
        exit();

    case 'web':
        break;

    default:
        header("Location: exportWarehouseView.php?error=" . urlencode("Unknown download type."));
        exit();
}

ob_end_flush();
include 'includes/indexElements.php';
$h     = fn($text) => htmlspecialchars((string) $text);
$get   = fn($type) => $h(http_build_query(['exportOrderID' => $exportOrderID, 'type' => $type]));
$units = array_sum(array_column($items, 'QuantityExported'));
$worth = array_sum(array_map(fn($item) => $item['SalesPrice'] * $item['QuantityExported'], $items));
$back  = array_sum(array_column($returned, 'Quantity'));
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <?php echo $head; ?>
  <title>Sent to <?php echo own($order['Destination']); ?> | Investorage</title>
  <link rel="stylesheet" href="<?php echo asset('css/order.css'); ?>">
</head>
<body class="new">
<?php echo $navActive; ?>

<main class="page">
  <header class="page-header"><div class="titles">
    <a class="back-link" href="exportWarehouseView.php"><i class="fas fa-arrow-left" aria-hidden="true"></i> Sent orders</a>
    <h1>Sent to <?php echo own($order['Destination']); ?></h1></div>
    <div class="head-actions">
      <div class="dropdown"><button type="button" class="btn btn-secondary dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false">More</button>
        <ul class="dropdown-menu dropdown-menu-end">
          <li data-needs="send"><a class="dropdown-item" href="regular.php?<?php echo $h(http_build_query(['order' => $exportOrderID, 'way' => 'out'])); ?>">Repeat it regularly</a></li>
          <li><a class="dropdown-item" href="exportWarehouseManagement.php?<?php echo $get('csv'); ?>">Download as spreadsheet</a></li>
          <?php if ($canPdf): ?><li><a class="dropdown-item" href="exportWarehouseManagement.php?<?php echo $get('pdf'); ?>" target="_blank">Open as PDF</a></li><?php endif; ?>
        </ul></div>
      <?php if ($back < $units): ?><a data-needs="stock" class="btn btn-secondary" href="takeBack.php?<?php echo $h(http_build_query(['order' => $exportOrderID])); ?>">Something came back</a><?php endif; ?>
      <a data-needs="send" class="btn btn-primary" href="warehouseExport.php?<?php echo $h(http_build_query(['again' => $exportOrderID])); ?>">Send the same again</a>
    </div>
  </header>

  <div class="one-order">
    <div class="order-main">
      <ul class="sheet order-lines" aria-label="What was sent">
        <?php foreach ($items as $item): ?>
        <li><div><h2><?php echo $item['Name'] === null ? 'Removed item' : '<a href="item.php?' . $h(http_build_query(['sku' => $item['SKU']])) . '">' . own($item['Name']) . '</a>'; ?></h2><p class="muted"><?php echo $h($item['SKU']); ?><?php if (isset($sentBatches[$item['SKU']])) echo '. Batch ', $h($sentBatches[$item['SKU']]); ?></p></div>
          <span><?php echo $item['SalesPrice'] !== null ? '$' . number_format($item['SalesPrice'], 2) : ''; ?></span><b><?php echo number_format($item['QuantityExported']); ?></b></li>
        <?php endforeach; ?>
      </ul>
      <?php if ($returned): ?>
      <section aria-labelledby="backTitle"><h2 id="backTitle"><?php echo number_format($back), ' came back'; ?></h2>
        <ul class="sheet order-lines">
          <?php foreach ($returned as $row): ?>
          <li><div><h3><?php echo own($row['Name']); ?></h3><p class="muted"><?php echo in_array($row['Reason'], RETURN_REASONS, true) ? $row['Reason'] : own($row['Reason']), ', ', timeHere($row['CreatedAt']); ?></p><?php if ($row['Note'] !== ''): ?><p><?php echo nl2br(own($row['Note'])); ?></p><?php endif; ?><?php if (!empty($photos[$row['PhotoKey']])) echo photoStrip('return', $row['PhotoKey'], $photos[$row['PhotoKey']], $row['Name'], false); ?></div>
            <span class="pill <?php echo $row['State'] === 'good' ? 'pill-ok">Back in stock' : 'pill-low">Damaged'; ?></span><b><?php echo number_format($row['Quantity']); ?></b></li>
          <?php endforeach; ?>
        </ul></section>
      <?php endif; ?>
    </div>
    <dl class="panel panel-pad facts">
      <div><dt>Sent</dt><dd><?php echo timeHere($order['ExportDate']); ?><?php if ($sender !== null) echo ' by ', $h($sender); ?></dd></div>
      <?php if (($order['Address'] ?? '') !== ''): ?><div><dt>To</dt><dd><?php echo nl2br(own($order['Address'])); ?></dd></div><?php endif; ?>
      <?php if ($order['ContactID']): ?><div><dt>Customer</dt><dd><a href="contact.php?id=<?php echo (int) $order['ContactID']; ?>"><?php echo own($order['Destination']); ?></a></dd></div><?php endif; ?>
      <div><dt>Units</dt><dd><?php echo number_format($units); ?></dd></div>
      <div><dt>Worth</dt><dd>$<?php echo number_format($worth, 2); ?></dd></div>
      <div><dt>Order number</dt><dd><?php echo $h($exportOrderID); ?></dd></div>
    </dl>
  </div>
</main>
<?php include 'includes/flash.php'; ?>
</body>
</html>
