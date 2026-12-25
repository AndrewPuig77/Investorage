<?php
// importStock.php - puts a spreadsheet of existing stock straight into inventory.
// Every row is checked first; one bad row stops the whole file.
require_once __DIR__ . '/../includes/bootstrap.php';
include '../includes/connection.php';
include '../includes/spots.php';
include '../includes/orderRules.php';

if (!isset($_SESSION["userID"]) || !isset($_SESSION["GroupID"])) {
    header("Location: ../logIn.php");
    exit();
}
$User_Id = $_SESSION["userID"];
$GroupID = $_SESSION["GroupID"];

function backToImport(array $problems) {
    $_SESSION['stockImportProblems'] = $problems;
    header("Location: ../stockImport.php");
    exit();
}

$file     = $_FILES['stockFile'] ?? null;
$existing = $_POST['existing'] ?? 'skip';
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !is_array($file) || !is_string($file['tmp_name']) || $file['error'] !== UPLOAD_ERR_OK) {
    backToImport(['Choose a CSV file to import.']);
}
if (!in_array($existing, ['skip', 'replace'], true)) {
    backToImport(['Choose what to do with items you already have.']);
}

// Headings are matched loosely, so files from other tools and our own CSV download both work
$aliases = [
    'sku' => 'SKU', 'itemcode' => 'SKU', 'code' => 'SKU',
    'name' => 'Name', 'product' => 'Name', 'productname' => 'Name', 'item' => 'Name',
    'category' => 'Category', 'description' => 'Description',
    'price' => 'SalesPrice', 'salesprice' => 'SalesPrice', 'sellingprice' => 'SalesPrice',
    'cost' => 'CostPrice', 'costprice' => 'CostPrice', 'unitcost' => 'CostPrice',
    'stock' => 'Stock', 'quantity' => 'Stock', 'qty' => 'Stock', 'onhand' => 'Stock',
    'warninglevel' => 'Low', 'lowstockwarning' => 'Low', 'reorderlevel' => 'Low',
    'status' => 'Status',
];
$allowedStatuses = ['In-Stock', 'Ordered', 'Backordered', 'Reserved', 'Dropped'];

$handle    = fopen($file['tmp_name'], 'r');
$firstLine = (string) fgets($handle);
$separator = substr_count($firstLine, ';') > substr_count($firstLine, ',') ? ';' : ','; // Excel uses ; in some countries
rewind($handle);
$header  = fgetcsv($handle, 0, $separator, '"', '') ?: [];
$columns = [];
foreach ($header as $position => $heading) {
    $key = preg_replace('/[^a-z]/', '', strtolower((string) $heading)); // also drops Excel's hidden BOM
    if (isset($aliases[$key]) && !in_array($aliases[$key], $columns, true)) {
        $columns[$position] = $aliases[$key];
    }
}
$missing = array_diff(['SKU', 'Name', 'Stock'], $columns);
if ($missing) {
    backToImport(['The first row needs a column for ' . implode(', ', $missing) . '. Download the template to see the layout.']);
}

$rows = [];
$problems = [];
$seen = [];
$rowNumber = 1;
while (($data = fgetcsv($handle, 0, $separator, '"', '')) !== false) {
    $rowNumber++;
    if (implode('', array_map('trim', array_map('strval', $data))) === '') {
        continue; // blank line
    }
    $row = ['SKU' => '', 'Name' => '', 'Category' => '', 'Description' => '', 'SalesPrice' => '', 'CostPrice' => '', 'Stock' => '', 'Low' => '', 'Status' => ''];
    foreach ($columns as $position => $column) {
        $row[$column] = trim((string) ($data[$position] ?? ''));
    }
    // Prices may come from a spreadsheet as $1,299.99
    foreach (['SalesPrice', 'CostPrice'] as $column) {
        if (preg_match('/^\$?\d{1,3}(,\d{3})*(\.\d+)?$/', $row[$column])) {
            $row[$column] = str_replace(['$', ','], '', $row[$column]);
        }
        $row[$column] = ltrim($row[$column], '$');
    }
    $row['SalesPrice'] = $row['SalesPrice'] === '' ? '0' : $row['SalesPrice'];
    $row['Low']        = $row['Low'] === '' ? '10' : $row['Low'];
    $row['Status']     = $row['Status'] === '' ? 'In-Stock' : $row['Status'];

    $problem = null;
    if ($row['SKU'] === '' || strlen($row['SKU']) > 50) {
        $problem = 'needs a SKU of up to 50 characters';
    } elseif (isset($seen[strtolower($row['SKU'])])) {
        $problem = "repeats SKU {$row['SKU']} from row " . $seen[strtolower($row['SKU'])];
    } elseif ($row['Name'] === '') {
        $problem = 'needs a name';
    } elseif (!mb_check_encoding(implode('', $row), 'UTF-8')) {
        $problem = 'has characters that can\'t be read. In Excel, save as "CSV UTF-8"';
    } elseif (!in_array($row['Status'], $allowedStatuses, true)) {
        $problem = 'status must be one of ' . implode(', ', $allowedStatuses);
    } else {
        $problem = orderLineProblem($row['SalesPrice'], $row['Stock'], $row['Low']);
        if ($problem === null && $row['CostPrice'] !== '' && orderLineProblem($row['CostPrice'], 0, 0) !== null) {
            $problem = 'cost must be a number, 0 or more';
        }
    }
    if ($problem !== null) {
        $label = mb_check_encoding($row['Name'], 'UTF-8') && $row['Name'] !== '' ? " ({$row['Name']})" : '';
        $problems[] = "Row $rowNumber$label: $problem.";
        continue;
    }
    $seen[strtolower($row['SKU'])] = $rowNumber;
    $rows[] = $row;
}
fclose($handle);

if ($problems) {
    backToImport($problems);
}
if (!$rows) {
    backToImport(['The file has headings but no items under them.']);
}

$added = $replaced = $skipped = 0;
try {
    $conn->begin_transaction();
    $find    = $conn->prepare("SELECT InventoryID, SalesPrice, CostPrice, Stock FROM Inventory WHERE SKU = ? AND GroupID = ? FOR UPDATE");
    $insert  = $conn->prepare("
        INSERT INTO Inventory (SKU, Name, Category, Description, SalesPrice, CostPrice, Stock, LowStockWarning, Status, GroupID, User_Id)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");
    $replace = $conn->prepare("UPDATE Inventory SET SalesPrice = ?, CostPrice = ?, Stock = ? WHERE SKU = ? AND GroupID = ?");
    $log     = $conn->prepare("INSERT INTO inventory_log (SKU, ChangeType, OldValue, NewValue, CreatedAt, User_Id) VALUES (?, 'stockImport', ?, ?, NOW(), ?)");

    foreach ($rows as $row) {
        $price = round((float) $row['SalesPrice'], 2);
        $cost  = $row['CostPrice'] === '' ? null : round((float) $row['CostPrice'], 2);
        $stock = (int) $row['Stock'];
        $low   = (int) $row['Low'];

        $find->bind_param("si", $row['SKU'], $GroupID);
        $find->execute();
        $old = $find->get_result()->fetch_assoc();
        if ($old && $existing === 'skip') {
            $skipped++;
            continue;
        }
        if ($old) {
            // Leave a price or cost alone when the file has no column for it
            $price = in_array('SalesPrice', $columns, true) ? $price : (float) $old['SalesPrice'];
            $cost  = $cost ?? ($old['CostPrice'] === null ? null : (float) $old['CostPrice']);
            $replace->bind_param("ddisi", $price, $cost, $stock, $row['SKU'], $GroupID);
            $replace->execute();
            trimSpots($conn, $old['InventoryID'], $stock);
            $replaced++;
            $oldValue = "Stock: {$old['Stock']}, price {$old['SalesPrice']}";
        } else {
            $insert->bind_param("ssssddiisii", $row['SKU'], $row['Name'], $row['Category'], $row['Description'], $price, $cost, $stock, $low, $row['Status'], $GroupID, $User_Id);
            $insert->execute();
            $added++;
            $oldValue = 'N/A';
        }
        $newValue = "{$row['Name']}, stock: $stock, price " . number_format($price, 2, '.', '');
        $log->bind_param("sssi", $row['SKU'], $oldValue, $newValue, $User_Id);
        $log->execute();
    }
    $conn->commit();
} catch (mysqli_sql_exception $e) {
    $conn->rollback();
    error_log("importStock.php: " . $e->getMessage());
    backToImport(['Something went wrong saving the file. Nothing was imported.']);
}
$conn->close();

$parts = ["$added added"];
if ($replaced) $parts[] = "$replaced updated";
if ($skipped)  $parts[] = "$skipped already there and left alone";
header("Location: ../searchInventory.php?" . http_build_query(['message' => 'Stock imported: ' . implode(', ', $parts) . '.']));
exit();
