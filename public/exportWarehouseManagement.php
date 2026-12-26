<?php
// exportWarehouseManagement.php - one export order as a page, CSV or PDF
require_once __DIR__ . '/includes/bootstrap.php';
ob_start(); // Prevent any output before PDF headers
include 'includes/connection.php';
include_once __DIR__ . '/includes/csv.php';
require('lib/fpdf/fpdf.php');
include 'includes/indexElements.php';
include 'includes/batches.php';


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
        $pdf->Cell(0, 10, "Date: " . $order['ExportDate'], 0, 1);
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
$downloadQuery = fn($type) => htmlspecialchars(http_build_query(['exportOrderID' => $exportOrderID, 'type' => $type]));
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <?php echo $head; ?>
  <title>Export <?php echo htmlspecialchars($exportOrderID); ?> | Investorage</title>
</head>
<body>
  <?php echo $navActive; ?>

  <main class="page">
    <header class="page-header">
      <div class="titles">
        <a class="back-link" href="exportWarehouseView.php"><i class="fas fa-arrow-left" aria-hidden="true"></i> Orders</a>
        <h1>Export <span class="mono" style="font-size: inherit"><?php echo htmlspecialchars($exportOrderID); ?></span></h1>
      </div>
      <a class="btn btn-secondary" href="exportWarehouseManagement.php?<?php echo $downloadQuery('csv'); ?>"><i class="fas fa-file-csv" aria-hidden="true"></i> CSV</a>
      <?php if ($canPdf): ?>
        <a class="btn btn-secondary" href="exportWarehouseManagement.php?<?php echo $downloadQuery('pdf'); ?>" target="_blank"><i class="fas fa-file-pdf" aria-hidden="true"></i> PDF</a>
      <?php endif; ?>
    </header>

    <section class="stat-tiles" aria-label="Export summary">
      <div class="stat-tile"><span>Destination</span><strong style="font-size: 1.125rem"><?php echo $order['ContactID'] ? '<a href="contact.php?id=' . (int) $order['ContactID'] . '">' . htmlspecialchars($order['Destination']) . '</a>' : htmlspecialchars($order['Destination']); ?></strong><?php if (($order['Address'] ?? '') !== ''): ?><small><?php echo nl2br(htmlspecialchars($order['Address'])); ?></small><?php endif; ?></div>
      <div class="stat-tile"><span>Sent</span><strong style="font-size: 1.125rem"><?php echo date('M j, Y', strtotime($order['ExportDate'])); ?></strong><small>by <?php echo htmlspecialchars($order['ExportedBy']); ?></small></div>
      <div class="stat-tile"><span>Units</span><strong><?php echo number_format((int) $order['TotalItems']); ?></strong></div>
      <div class="stat-tile"><span>Value</span><strong>$<?php echo number_format((float) $order['TotalValue'], 2); ?></strong></div>
    </section>

    <section class="panel" aria-label="Items in this export">
      <div class="panel-bar"><h2 class="panel-title">Items</h2><span><?php echo count($items); ?> products</span></div>
      <div class="table-wrap" tabindex="0">
        <table class="data-table" style="min-width: 560px">
          <thead>
            <tr><th>Product</th><th>Category</th><th class="num">Price</th><th class="num">Sent</th></tr>
          </thead>
          <tbody>
          <?php foreach ($items as $item): ?>
            <tr>
              <td>
                <div style="font-weight: 600"><?php echo htmlspecialchars($item['Name'] ?? 'Removed item'); ?></div>
                <div class="cell-sub mono"><?php echo htmlspecialchars($item['SKU']); ?></div>
                <?php if (isset($sentBatches[$item['SKU']])): ?><div class="cell-sub"><?php echo htmlspecialchars($sentBatches[$item['SKU']]); ?></div><?php endif; ?>
              </td>
              <td><?php echo htmlspecialchars($item['Category'] ?? ''); ?></td>
              <td class="num"><?php echo $item['SalesPrice'] !== null ? '$' . number_format((float) $item['SalesPrice'], 2) : '–'; ?></td>
              <td class="num"><?php echo number_format((int) $item['QuantityExported']); ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </section>
  </main>

  <?php echo $footer; ?>
</body>
</html>
