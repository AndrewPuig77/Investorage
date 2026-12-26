<?php
// stockImport.php - bring in the stock you already have: choose a spreadsheet, check what it will do, import it.
// actions/importStock.php does the work.
require_once __DIR__ . '/includes/bootstrap.php';
include 'includes/connection.php';
include 'includes/indexElements.php';
include 'includes/spots.php';
include 'includes/batches.php';
include 'includes/orderRules.php';
include 'includes/contacts.php';
include 'includes/csv.php';
include 'includes/importing.php';

if (!isset($_SESSION["userID"], $_SESSION["GroupID"])) {
    header("Location: logIn.php");
    exit();
}
$GroupID = (int) $_SESSION["GroupID"];
$User_Id = (int) $_SESSION["userID"];
if (($_GET['template'] ?? '') === '1') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="stock-template.csv"');
    echo "SKU,Name,Category,Description,Price,Cost,Stock,Warning level,Shelf,Supplier,Barcode,Batch,Expires\r\n";
    echo "FAN-01,Desk fan,Furniture,\"Quiet, 3 speeds\",24.99,14.50,40,8,A-1-2,Bright Electronics,012345678905,,\r\n";
    exit();
}
@set_time_limit(120);
@ini_set('memory_limit', '512M');
$h     = fn($text) => htmlspecialchars((string) $text);
$items = fn($n) => number_format($n) . ($n === 1 ? ' item' : ' items');
$id    = is_string($_GET['draft'] ?? null) ? (int) $_GET['draft'] : 0;
$draft = $id ? findDraft($conn, $GroupID, $User_Id, $id) : null;
const FIX_MOST = 50;

if ($draft) {
    [$sheet, $choices] = $draft;
    $columns = $choices['columns'];
    $ready   = (bool) array_intersect(['SKU', 'Name'], $columns);
    $read    = $ready ? readItems($sheet, $columns, $choices['fixes']) : ['items' => [], 'problems' => [], 'joined' => 0];
    $match   = matchItems($conn, $GroupID, $read['items']);
    $here    = count(array_filter($read['items'], fn($item) => $item['id']));
    $new     = count($read['items']) - $here;
    $spots   = [];
    foreach ($read['items'] as $item) foreach ($item['spots'] as $name => $quantity) $spots[(string) $name] = true;
    $unknown = $spots ? array_keys(array_diff_key($spots, spotsNamed($conn, $GroupID, array_keys($spots)))) : [];
    $doing   = $new + ($choices['existing'] === 'skip' ? 0 : $here);
    $sample  = array_slice($sheet['rows'], 0, 5, true);
} else {
    $stmt = $conn->prepare("SELECT m.ImportID, m.FileName, m.Added, m.Changed, m.CreatedAt, m.UndoneAt, r.userName FROM Imports m LEFT JOIN RoleAccess r ON r.UserID = m.UserID WHERE m.GroupID = ? ORDER BY m.ImportID DESC LIMIT 5");
    $stmt->bind_param("i", $GroupID);
    $stmt->execute();
    $imports = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}
$done = is_string($_GET['done'] ?? null) ? (int) $_GET['done'] : 0;
$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <?php echo $head; ?>
  <title>Import stock | Investorage</title>
  <link rel="stylesheet" href="<?php echo asset('css/import.css'); ?>">
</head>
<body class="new">
<?php echo $navActive; ?>
<main class="page">
<?php if ($draft): ?>
  <header class="page-header"><div class="titles">
    <a class="back-link" href="stockImport.php"><i class="fas fa-arrow-left" aria-hidden="true"></i> Choose another file</a>
    <h1>Check your file</h1>
    <p class="muted"><?php echo own($sheet['name']); ?>, <?php echo number_format(count($sheet['rows'])); ?> rows. Nothing is saved yet.</p>
  </div></header>
  <form action="actions/importStock.php" method="post" id="check" class="import">
    <?php echo csrfField(); ?><input type="hidden" name="draft" value="<?php echo $id; ?>">
    <div class="import-main">
      <section aria-labelledby="columnsTitle">
        <h2 id="columnsTitle">What is in each column?</h2>
        <div class="sheet table-wrap" tabindex="0" role="group" aria-label="The first rows of your file">
          <table class="data-table peek">
            <thead><tr><?php foreach ($sheet['head'] as $position => $heading): ?><th scope="col">
              <span><?php echo $h($heading !== '' ? $heading : 'Column ' . ($position + 1)); ?></span>
              <select class="form-select<?php echo isset($columns[$position]) ? ' on' : ''; ?>" name="map[<?php echo $position; ?>]" aria-label="What is in <?php echo $h($heading !== '' ? $heading : 'column ' . ($position + 1)); ?>"><option value="">Leave out</option><?php foreach (IMPORT_FIELDS as $field => $label): ?><option value="<?php echo $field; ?>"<?php echo ($columns[$position] ?? '') === $field ? ' selected' : ''; ?>><?php echo $label; ?></option><?php endforeach; ?></select></th><?php endforeach; ?></tr></thead>
            <tbody><?php foreach ($sample as $cells): ?><tr><?php foreach ($sheet['head'] as $position => $heading): ?><td<?php echo isset($columns[$position]) ? '' : ' class="muted"'; ?>><?php echo $h(mb_strimwidth($cells[$position] ?? '', 0, 60, '…')); ?></td><?php endforeach; ?></tr><?php endforeach; ?></tbody>
          </table>
        </div>
      </section>

      <?php if ($read['problems']): ?>
      <section aria-labelledby="fixTitle">
        <h2 id="fixTitle"><?php echo count($read['problems']) === 1 ? 'One row needs fixing' : number_format(count($read['problems'])) . ' rows need fixing'; ?></h2>
        <ul class="sheet fixes">
          <?php foreach (array_slice($read['problems'], 0, FIX_MOST, true) as $number => [$problem, $row, $field]): ?>
          <li><p><b>Row <?php echo $number; ?><?php echo $row['Name'] !== '' ? ', ' . $h(mb_strimwidth($row['Name'], 0, 60, '…')) : ''; ?></b> <?php echo $h($problem); ?>.</p>
            <label><?php echo IMPORT_FIELDS[$field]; ?> <input class="form-control" name="fix[<?php echo $number; ?>][<?php echo $field; ?>]" value="<?php echo $h($row[$field]); ?>" autocomplete="off"></label></li>
          <?php endforeach; ?>
          <?php if (count($read['problems']) > FIX_MOST): ?><li><p class="muted">And <?php echo number_format(count($read['problems']) - FIX_MOST); ?> more. If a whole column is wrong, choose a different one above.</p></li><?php endif; ?>
        </ul>
        <div class="fix-do"><button class="btn btn-secondary" name="do" value="check">Check again</button>
          <label class="agree"><input type="checkbox" name="skipBad" value="1"<?php echo $choices['skipBad'] ? ' checked' : ''; ?>> Leave out the rows that are still wrong</label></div>
      </section>
      <?php endif; ?>
    </div>

    <aside class="panel panel-pad import-side" aria-labelledby="sumTitle">
      <h2 id="sumTitle">What will happen</h2>
      <?php if (!$ready): ?>
      <p class="alert alert-warning">Choose which column is the name or the SKU.</p>
      <?php else: ?>
      <dl class="sums">
        <div><dt>New items</dt><dd><?php echo number_format($new); ?></dd></div>
        <div><dt>Already in your inventory</dt><dd><?php echo number_format($here); ?></dd></div>
        <div><dt>Units in the file</dt><dd><?php echo number_format(array_sum(array_column($read['items'], 'Stock'))); ?></dd></div>
      </dl>
      <ul class="notes">
        <?php if (!in_array('Stock', $columns, true)): ?><li>No column says how many there are, so new items start at 0.</li><?php endif; ?>
        <?php if ($read['joined']): ?><li><?php echo number_format($read['joined']); ?> rows are an item that is also in another row. Their units are added up.</li><?php endif; ?>
        <?php if ($match['made']): ?><li><?php echo $items($match['made']); ?> without a SKU will get one, like ITEM-0001.</li><?php endif; ?>
        <?php foreach (array_slice($match['notes'], 0, 5) as $note): ?><li><?php echo $h($note); ?></li><?php endforeach; ?>
        <?php if (count($match['notes']) > 5): ?><li>And <?php echo count($match['notes']) - 5; ?> more barcodes that are already used.</li><?php endif; ?>
        <?php if ($spots && !$unknown): ?><li>Everything goes on the shelf the file says.</li><?php endif; ?>
      </ul>
      <?php if ($unknown): ?>
      <div class="draw"><?php if (can('map')): ?>
        <label class="agree"><input type="checkbox" name="draw" value="1"<?php echo $choices['draw'] ? ' checked' : ''; ?>> <span>Draw the <?php echo count($unknown) === 1 ? 'shelf' : number_format(count($unknown)) . ' shelves'; ?> that <?php echo count($unknown) === 1 ? "isn't" : "aren't"; ?> on your map yet</span></label>
        <p class="field-hint">Such as <?php echo $h(implode(', ', array_slice($unknown, 0, 4))); ?>. You get a 3D map you can change later.</p>
        <?php else: ?><p><?php echo count($unknown); ?> shelf names aren't on the map, such as <?php echo $h(implode(', ', array_slice($unknown, 0, 4))); ?>. That stock will wait to be put away.</p><?php endif; ?></div>
      <?php endif; ?>
      <?php if ($here): ?>
      <fieldset class="same"><legend>Items you already have</legend>
        <?php foreach (['skip' => ['Leave them alone', 'Only new items are added.'], 'replace' => ['Update them from the file', 'Its numbers replace yours. Good after a stock count.'], 'add' => ['Add the units to them', 'Good for stock that just came in.']] as $value => [$label, $hint]): ?>
        <label class="choice"><input type="radio" name="existing" value="<?php echo $value; ?>"<?php echo $choices['existing'] === $value ? ' checked' : ''; ?>><span><strong><?php echo $label; ?></strong><small><?php echo $hint; ?></small></span></label>
        <?php endforeach; ?></fieldset>
      <?php endif; ?>
      <button class="btn btn-primary btn-lg" name="do" value="import" id="go"<?php echo $doing ? '' : ' disabled'; ?>><?php echo $doing ? 'Import ' . $items($doing) : 'Nothing to import'; ?></button>
      <p class="field-hint">You can take the whole import back afterwards.</p>
      <?php endif; ?>
    </aside>
  </form>
<?php else: ?>
  <header class="page-header"><div class="titles">
    <a class="back-link" href="searchInventory.php"><i class="fas fa-arrow-left" aria-hidden="true"></i> Inventory</a>
    <h1>Bring in your spreadsheet</h1>
  </div><a href="stockImport.php?template=1" class="btn btn-secondary">Download an example</a></header>
  <?php if ($done): ?>
  <section class="sheet done"><h2>Your stock is in</h2><div class="files"><a class="btn btn-primary" href="searchInventory.php">See your inventory</a><a class="btn btn-secondary" href="warehouseMap.php">Open the map</a></div></section>
  <?php endif; ?>
  <div class="import">
    <form class="import-main" action="actions/importStock.php" method="post" enctype="multipart/form-data" id="choose">
      <?php echo csrfField(); ?><input type="hidden" name="do" value="read">
      <label class="drop" id="drop"><strong>Choose your spreadsheet, or drop it here</strong><span class="muted">Excel (.xlsx) or CSV, from any program. You check everything before it is saved.</span>
        <input type="file" class="form-control" id="stockFile" name="stockFile" accept=".xlsx,.csv,.txt,.tsv,text/csv" required></label>
      <p class="alert alert-danger" id="fileError" role="alert" hidden></p>
      <noscript><button class="btn btn-primary">Continue</button></noscript>
      <p class="muted">For goods still on their way from a supplier, <a href="newOrder.php">add an order</a> instead.</p>
    </form>
    <aside class="panel panel-pad import-side" aria-labelledby="canTitle">
      <h2 id="canTitle">What we look for</h2>
      <p>One row for each item. Only a <b>name</b> or <b>SKU</b> is needed. The names of your columns don't have to match, because we work out what they are.</p>
      <p>If there is a column with <b>shelves</b>, like A-1-2, your stock goes straight onto them. Shelves that aren't on your map yet can be drawn for you.</p>
      <p>We also read the category, description, price, cost, warning level, supplier, barcode, batch and expiry date.</p>
    </aside>
  </div>
  <?php if ($imports): ?>
  <section aria-labelledby="lastTitle"><h2 id="lastTitle">Your last imports</h2>
    <ul class="sheet imports"><?php foreach ($imports as $import): ?>
      <li><div><b><?php echo $h($import['FileName']); ?></b><p class="muted"><?php echo number_format($import['Added']); ?> added, <?php echo number_format($import['Changed']); ?> updated by <?php echo $h($import['userName'] ?? 'someone'); ?>, <?php echo timeHere($import['CreatedAt'], 'M j, H:i'); ?></p></div>
        <?php if ($import['UndoneAt']): ?><span class="muted">Taken back</span><?php else: ?>
        <form action="actions/importStock.php" method="post" data-confirm="Take back this import? Items that changed since then stay as they are now."><?php echo csrfField(); ?><input type="hidden" name="do" value="undo"><button class="btn-row" name="import" value="<?php echo (int) $import['ImportID']; ?>">Take it back<span class="visually-hidden">: <?php echo $h($import['FileName']); ?></span></button></form><?php endif; ?></li>
    <?php endforeach; ?></ul></section>
  <?php endif; ?>
<?php endif; ?>
</main>
<?php include 'includes/flash.php'; ?>
<script src="<?php echo asset('js/sheetfile.js'); ?>"></script>
<script src="<?php echo asset('js/import.js'); ?>"></script>
</body>
</html>
