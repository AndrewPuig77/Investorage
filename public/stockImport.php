<?php
// stockImport.php - bring in the stock you already have from a spreadsheet
require_once __DIR__ . '/includes/bootstrap.php';
include 'includes/connection.php';
include 'includes/indexElements.php';

if (!isset($_SESSION["userID"], $_SESSION["GroupID"])) {
    header("Location: logIn.php");
    exit();
}

if (($_GET['template'] ?? '') === '1') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="stock-template.csv"');
    echo "SKU,Name,Category,Description,Price,Cost,Stock,Warning level,Barcode,Batch,Expires\r\n";
    echo "FAN-01,Desk fan,Furniture,\"Quiet, 3 speeds\",24.99,14.50,40,8,012345678905,,\r\n";
    exit();
}

$problems = $_SESSION['stockImportProblems'] ?? [];
unset($_SESSION['stockImportProblems']);
$shown = array_slice($problems, 0, 20);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php echo $head; ?>
    <title>Import stock | Investorage</title>
    <style>
        .import-form { display: flex; flex-direction: column; gap: 24px; padding: 24px; }
        .import-layout { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 460px), 1fr)); gap: 20px; align-items: start; }
        .file-guide td:last-child { overflow-wrap: anywhere; }
        .import-form fieldset { margin: 0; padding: 0; border: 0; }
        .import-form legend, .import-form .form-label { margin-bottom: 8px; font-size: 0.875rem; font-weight: 600; color: var(--text-primary); }
        .choice { display: flex; align-items: flex-start; gap: 10px; min-height: 44px; padding: 12px 14px; margin-bottom: 8px; cursor: pointer; }
        .choice input { flex: none; width: 18px; height: 18px; margin-top: 3px; }
        .choice small { display: block; color: var(--text-muted); }
        .problem-list { margin: 8px 0 0; padding-left: 20px; }
    </style>
</head>
<body>
    <?php echo $navActive; ?>

    <main class="page">
        <header class="page-header">
            <div class="titles">
                <a class="back-link" href="searchInventory.php"><i class="fas fa-arrow-left" aria-hidden="true"></i> Inventory</a>
                <h1>Import stock you already have</h1>
            </div>
            <a href="stockImport.php?template=1" class="btn btn-secondary"><i class="fas fa-file-csv" aria-hidden="true"></i> Download template</a>
        </header>

        <?php if ($problems): ?>
        <div class="alert alert-danger mb-0" role="alert">
            <strong>Nothing was imported.</strong> Fix <?php echo count($problems) === 1 ? 'this' : 'these ' . count($problems); ?> and upload the file again.
            <ul class="problem-list">
                <?php foreach ($shown as $problem): ?><li><?php echo htmlspecialchars($problem); ?></li><?php endforeach; ?>
                <?php if (count($problems) > count($shown)): ?><li>and <?php echo count($problems) - count($shown); ?> more</li><?php endif; ?>
            </ul>
        </div>
        <?php endif; ?>

        <div class="import-layout">
        <form class="panel import-form" action="actions/importStock.php" method="post" enctype="multipart/form-data">
            <?php echo csrfField(); ?>
            <div>
                <label class="form-label" for="stockFile">Your spreadsheet, saved as CSV</label>
                <input type="file" class="form-control" id="stockFile" name="stockFile" accept=".csv,text/csv" required aria-describedby="fileHint">
                <div class="field-hint" id="fileHint">A file from Download CSV on the inventory page works too.</div>
            </div>
            <fieldset>
                <legend>If an item is already in your inventory</legend>
                <label class="choice"><input type="radio" name="existing" value="skip" checked><span>Leave it alone<small>Only new items are added.</small></span></label>
                <label class="choice"><input type="radio" name="existing" value="replace"><span>Update it from the file<small>Stock, price and cost are replaced. Good after a stock count.</small></span></label>
            </fieldset>
            <div class="d-flex flex-wrap gap-2">
                <button type="submit" class="btn btn-primary">Import stock</button>
                <a href="searchInventory.php" class="btn btn-secondary">Cancel</a>
            </div>
            <p class="field-hint mb-0">Items go straight into your inventory. For goods still on their way from a supplier, use <a href="newOrder.php">Add an order</a> instead.</p>
        </form>
        <section class="panel" aria-labelledby="guide">
            <div class="panel-bar"><h2 class="panel-title" id="guide">What your file should look like</h2></div>
            <table class="data-table file-guide">
                <thead><tr><th scope="col">Column</th><th scope="col">Needed?</th><th scope="col">Example</th></tr></thead>
                <tbody>
                    <?php foreach ([['SKU', true, 'FAN-01'], ['Name', true, 'Desk fan'], ['Stock', true, '40'], ['Category', false, 'Furniture'], ['Description', false, 'Quiet, 3 speeds'], ['Price', false, '24.99'], ['Cost', false, '14.50'], ['Warning level', false, '8'], ['Barcode', false, '012345678905'], ['Batch', false, 'L2407'], ['Expires', false, '2027-01-31']] as [$column, $needed, $example]): ?>
                    <tr><td><strong><?php echo $column; ?></strong></td><td><?php echo $needed ? 'Yes' : 'Optional'; ?></td><td><?php echo $example; ?></td></tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </section>
        </div>
    </main>
    <?php echo $footer; ?>
</body>
</html>
