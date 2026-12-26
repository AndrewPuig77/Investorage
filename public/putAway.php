<?php
// putAway.php - stock that isn't on a shelf yet, with a good shelf for each
require_once __DIR__ . '/includes/bootstrap.php';
include 'includes/connection.php';
include 'includes/indexElements.php';
include 'includes/spots.php';
include 'includes/picking.php';
include 'includes/jobs.php';
include 'includes/suggest.php';

if (!isset($_SESSION["userID"], $_SESSION["GroupID"])) {
    header("Location: logIn.php");
    exit();
}
const AWAY_SHOWN = 20;
$GroupID = (int) $_SESSION["GroupID"];
$hasMap  = (bool) pickRows($conn, "SELECT 1 FROM Spots WHERE GroupID = ? LIMIT 1", "i", $GroupID);
$items   = $hasMap ? looseItems($conn, $GroupID, AWAY_SHOWN + 1) : [];
$more    = count($items) > AWAY_SHOWN;
$items   = array_slice($items, 0, AWAY_SHOWN);
$offered = [];   // each empty shelf is offered once
foreach ($items as $n => $item) {
    $items[$n]['spots'] = suggestSpots($conn, $GroupID, (int) $item['InventoryID'], $item['Category'], 3, $offered);
    foreach ($items[$n]['spots'] as $spot) $offered[$spot['id']] = true;
}
$conn->close();
$h = fn($text) => htmlspecialchars((string) $text);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <?php echo $head; ?>
  <title>Put stock away | Investorage</title>
  <link rel="stylesheet" href="<?php echo asset('css/work.css'); ?>">
</head>
<body class="new">
<?php echo $navActive; ?>

<main class="page work">
  <header class="page-header">
    <div class="titles"><a class="back-link" href="work.php"><i class="fas fa-arrow-left" aria-hidden="true"></i> Your jobs</a><h1>Put stock away</h1></div>
    <?php if ($hasMap): ?><a class="btn btn-secondary" href="warehouseMap.php">Open the map</a><?php endif; ?>
  </header>
  <?php if (!$items): ?>
  <div class="sheet empty-state"><h2><?php echo $hasMap ? 'Everything is on a shelf' : 'Your racks aren\'t drawn yet'; ?></h2><p><?php echo $hasMap ? 'What comes in next will show here.' : 'Once they are on the map, this page says where new stock can go.'; ?></p><?php if (!$hasMap): ?><a class="btn" href="editMap.php" data-needs="map">Draw your racks</a><?php endif; ?></div>
  <?php else: ?>
  <ul class="sheet away">
    <?php foreach ($items as $n => $item): $best = $item['spots'][0]['code'] ?? ''; ?>
    <li>
      <div><h2><a href="item.php?<?php echo $h(http_build_query(['sku' => $item['SKU']])); ?>"><?php echo own($item['Name']); ?></a></h2><p class="muted"><?php echo $h($item['SKU']); ?></p></div>
      <form action="actions/moveStock.php" method="post">
        <?php echo csrfField(); ?><input type="hidden" name="sku" value="<?php echo $h($item['SKU']); ?>"><input type="hidden" name="from" value=""><input type="hidden" name="back" value="away">
        <div class="how-many"><label for="n<?php echo $n; ?>">How many</label><input class="form-control" type="number" inputmode="numeric" id="n<?php echo $n; ?>" name="amount" min="1" max="<?php echo (int) $item['units']; ?>" value="<?php echo (int) $item['units']; ?>" required></div>
        <div class="where-to"><label for="to<?php echo $n; ?>">Shelf</label><input class="form-control" id="to<?php echo $n; ?>" name="toName" maxlength="60" value="<?php echo $h($best); ?>" autocomplete="off" required data-scan="the shelf's label" data-scan-fill></div>
        <button class="btn btn-primary">Put away<span class="visually-hidden"> <?php echo own($item['Name']); ?></span></button>
        <?php if ($item['spots']): ?><p class="hints"><?php foreach ($item['spots'] as $spot): ?><button type="button" class="hint" data-to="to<?php echo $n; ?>" data-value="<?php echo own($spot['code']); ?>"><b><?php echo own($spot['code']); ?></b> <?php echo $h($spot['why']); ?></button> <?php endforeach; ?></p><?php endif; ?>
      </form>
    </li>
    <?php endforeach; ?>
  </ul>
  <?php if ($more): ?><p class="muted">More will show when these are done.</p><?php endif; ?>
  <?php endif; ?>
</main>
<?php include 'includes/flash.php'; ?>
<script>
  document.querySelectorAll('[data-to]').forEach(function (b) { b.addEventListener('click', function () { document.getElementById(b.dataset.to).value = b.dataset.value; }); });
</script>
</body>
</html>
