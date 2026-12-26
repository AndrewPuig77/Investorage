<?php
require_once __DIR__ . '/includes/bootstrap.php';
include 'includes/connection.php';
require('lib/fpdf/fpdf.php');

// Ensure the user is logged in.
if (!isset($_SESSION["userID"]) || !isset($_SESSION["GroupID"])) {
    die("Unauthorized access. Please log in.");
}

$User_Id = $_SESSION["userID"];
$GroupID = $_SESSION["GroupID"]; 
$userName = $_SESSION["userName"];
$warehouseName = 'Main Warehouse'; // default fallback

// Get warehouse name from WarehouseGroups using GroupID via RoleAccess.
$stmt = $conn->prepare("
    SELECT wg.GroupName 
    FROM RoleAccess ra 
    JOIN WarehouseGroups wg ON ra.GroupID = wg.GroupID 
    WHERE ra.UserID = ?
");
if ($stmt) {
    $stmt->bind_param("i", $User_Id);
    $stmt->execute();
    $res = $stmt->get_result();
    if ($row = $res->fetch_assoc()) {
        $warehouseName = $row['GroupName'] ?? $warehouseName;
    }
    $stmt->close();
}

include 'includes/picking.php';
include 'includes/history.php';
include 'includes/report.php';
$period      = reportPeriod($_POST);
$periodLabel = $period['label'];
// The built-in PDF letters only know Windows' own set
$plain = fn($text) => (string) iconv('UTF-8', 'windows-1252//TRANSLIT//IGNORE', (string) $text);

class PDF extends FPDF
{
    public $warehouseName;
    public $exportedBy;
    public $periodLabel;

    function Header()
    {
        // Print Report Title and header info.
        $this->SetFont('Arial', 'B', 14);
        $this->Cell(0, 10, 'Inventory Report', 0, 1, 'C');
        $this->Ln(2);
        $this->SetFont('Arial', '', 11);
        $this->Cell(0, 8, 'Warehouse: ' . $this->warehouseName, 0, 1);
        $this->Cell(0, 8, 'Made by: ' . $this->exportedBy, 0, 1);
        $this->Cell(0, 8, 'Period: ' . $this->periodLabel, 0, 1);
        $this->Cell(0, 8, 'Made on: ' . timeHere('now', 'M j, Y, H:i'), 0, 1);
        $this->Ln(5);
    }

    function SectionTitle($label)
    {
        $this->SetFont('Arial', 'B', 12);
        $this->Cell(0, 10, $label, 0, 1);
        $this->Ln(2);
    }

    // Current Inventory Table
    function FancyTable($header, $data)
    {
        $widths = [25, 45, 35, 20, 25, 25];
        $this->SetFont('Arial', 'B', 8);
        
        // Print header
        foreach ($header as $i => $col) {
            $this->Cell($widths[$i], 7, $col, 1, 0, 'C');
        }
        $this->Ln();

        // Print data
        $this->SetFont('Arial', '', 8);
        foreach ($data as $row) {
            $this->Cell($widths[0], 7, substr($row['SKU'], 0, 15), 1);
            $this->Cell($widths[1], 7, substr($row['Name'], 0, 25), 1);
            $this->Cell($widths[2], 7, substr($row['Category'], 0, 20), 1);
            $this->Cell($widths[3], 7, $row['Stock'], 1, 0, 'R');
            $this->Cell($widths[4], 7, $row['LowStockWarning'], 1, 0, 'R');
            $this->Cell($widths[5], 7, '$' . number_format($row['SalesPrice'], 2), 1, 0, 'R');
            $this->Ln();
        }
    }

    // Inventory Changes Log Table
    function LogTable($header, $data)
    {
        $widths = [25, 20, 40, 40, 35, 30];
        $this->SetFont('Arial', 'B', 8);
        
        // Print header
        foreach ($header as $i => $col) {
            $this->Cell($widths[$i], 7, $col, 1, 0, 'C');
        }
        $this->Ln();

        // Print data
        $this->SetFont('Arial', '', 8);
        foreach ($data as $row) {
            $this->Cell($widths[0], 7, substr($row['SKU'] ?? '', 0, 15), 1);
            $this->Cell($widths[1], 7, substr($row['ChangeType'] ?? '', 0, 12), 1);
            $this->Cell($widths[2], 7, substr($row['OldValue'] ?? '', 0, 24), 1);
            $this->Cell($widths[3], 7, substr($row['NewValue'] ?? '', 0, 24), 1);
            $this->Cell($widths[4], 7, substr($row['CreatedAt'] ?? '', 0, 19), 1);
            $this->Cell($widths[5], 7, substr($row['Actor'] ?? '', 0, 14), 1);
            $this->Ln();
        }
    }

    function SummaryTable(array $flow)
    {
        $this->SetFont('Arial', 'B', 10);
        foreach (['', 'Orders', 'Units', 'Value'] as $title) $this->Cell(45, 7, $title, 1, 0, 'C');
        $this->Ln();
        $this->SetFont('Arial', '', 10);
        foreach (['in' => 'Received', 'out' => 'Sent'] as $way => $name) {
            $this->Cell(45, 7, $name, 1);
            $this->Cell(45, 7, number_format($flow[$way]['n']), 1, 0, 'R');
            $this->Cell(45, 7, number_format($flow[$way]['units']), 1, 0, 'R');
            $this->Cell(45, 7, '$' . number_format($flow[$way]['value'], 2), 1, 0, 'R');
            $this->Ln();
        }
        $this->Cell(45, 7, 'Came back', 1);
        $this->Cell(45, 7, number_format($flow['back']['n']), 1, 0, 'R');
        $this->Cell(45, 7, number_format($flow['back']['units']), 1, 0, 'R');
        $this->Cell(45, 7, '', 1);
        $this->Ln();
    }
}

try {
    // --- Fetch Current Inventory ---
    $stmt = $conn->prepare("
        SELECT SKU, Name, Category, Stock, LowStockWarning, SalesPrice
        FROM Inventory 
        WHERE GroupID = ?
        ORDER BY Name LIMIT 2001
    ");
    if (!$stmt) {
        throw new Exception("Prepare failed for inventory: " . $conn->error);
    }
    $stmt->bind_param("i", $GroupID);
    $stmt->execute();
    $inventory = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    $isCut = count($inventory) > 2000;   // about 60 pages; nobody prints more
    $inventory = array_slice($inventory, 0, 2000);

    // Letters the PDF can print
    $inventory = array_map(fn($row) => array_map($plain, $row), $inventory);
    $logRows   = array_map(fn($row) => array_map($plain, ['SKU' => $row['SKU'], 'ChangeType' => CHANGE_NAMES[$row['ChangeType']] ?? $row['ChangeType'], 'OldValue' => $row['OldValue'],
        'NewValue' => changeText($row['ChangeType'], $row['NewValue']), 'CreatedAt' => timeHere($row['CreatedAt'], 'M j, Y, H:i'), 'Actor' => $row['userName']]), reportChanges($conn, $GroupID, $period, 50));
    $flow = reportFlow($conn, $GroupID, $period);

    $conn->close();

    // --- Generate PDF Report ---
    $pdf = new PDF();
    $pdf->warehouseName = $plain($warehouseName);
    $pdf->exportedBy = $plain($userName);
    $pdf->periodLabel = $periodLabel;
    $pdf->AddPage();

    // Current Inventory Section
    $pdf->SectionTitle('Inventory (' . ($isCut ? 'first 2,000 items, download the CSV for all' : count($inventory) . ' items') . ')');
    if (!empty($inventory)) {
        $pdf->FancyTable(['SKU', 'Name', 'Category', 'Stock', 'Warn at', 'Price'], $inventory);
    } else {
        $pdf->SetFont('Arial', 'I', 10);
        $pdf->Cell(0, 10, 'No inventory items found.', 0, 1);
    }

    // Recent Changes Section
    $pdf->Ln(10);
    $pdf->SectionTitle('What changed (' . count($logRows) . ' lines)');
    if (!empty($logRows)) {
        $pdf->LogTable(['SKU', 'Type', 'Before', 'After', 'When', 'By'], $logRows);
    } else {
        $pdf->SetFont('Arial', 'I', 10);
        $pdf->Cell(0, 10, 'Nothing changed in this time.', 0, 1);
    }

    // Summary Section
    $pdf->Ln(10);
    $pdf->SectionTitle('Received and sent');
    $pdf->SummaryTable($flow);

    // Output PDF
    $pdf->Output("I", "Inventory_Report_" . localToday() . ".pdf");

} catch (Exception $e) {
    // Log the error and show user-friendly message
    error_log("PDF Report Error: " . $e->getMessage());
    
    // Return proper HTTP response
    http_response_code(500);
    exit('The report could not be made. Go back and try again.');
}
?>
