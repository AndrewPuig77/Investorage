<?php
// stockCounts.php - the counts under way, and starting a new one
require_once __DIR__ . '/includes/bootstrap.php';
include 'includes/connection.php';
include 'includes/indexElements.php';
include 'includes/picking.php';
include 'includes/jobs.php';

if (!isset($_SESSION["userID"], $_SESSION["GroupID"])) {
    header("Location: logIn.php");
    exit();
}
$GroupID = (int) $_SESSION["GroupID"];
$rows = function ($sql) use ($conn, $GroupID) {
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $GroupID);
    $stmt->execute();
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
};
$counts = $rows("SELECT c.CountID, c.Name, c.CreatedAt, r.userName, COUNT(*) AS places, COUNT(l.Counted) AS counted, COALESCE(SUM(l.Counted <> l.Expected), 0) AS different
    FROM StockCounts c INNER JOIN CountLines l ON l.CountID = c.CountID LEFT JOIN RoleAccess r ON r.UserID = c.UserID WHERE c.GroupID = ? GROUP BY c.CountID, c.Name, c.CreatedAt, r.userName ORDER BY c.CountID DESC LIMIT 100");
$areas = $rows("SELECT a.AreaID, a.Name, b.Name AS Building FROM Areas a INNER JOIN Buildings b ON b.BuildingID = a.BuildingID WHERE a.GroupID = ? AND a.Kind <> 'zone' ORDER BY b.BuildingID, LENGTH(a.ShortCode), a.ShortCode");
$categories = array_column($rows("SELECT DISTINCT Category FROM Inventory WHERE GroupID = ? AND Category <> '' ORDER BY Category"), 'Category');
$items = $rows("SELECT COUNT(*) AS n, COUNT(CountedAt) AS counted FROM Inventory WHERE GroupID = ?")[0];
$regular = regularCount($conn, $GroupID);
$set     = pickRows($conn, "SELECT CountEvery, CountItems FROM WarehouseGroups WHERE GroupID = ?", "i", $GroupID)[0];
$conn->close();
$many = count(array_unique(array_column($areas, 'Building'))) > 1;
$h = fn($text) => htmlspecialchars((string) $text);
$n = fn($number) => number_format((int) $number);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <?php echo $head; ?>
  <title>Count your stock | Investorage</title>
  <link rel="stylesheet" href="<?php echo asset('css/count.css'); ?>">
</head>
<body class="new">
<?php echo $navActive; ?>
<main class="page counts">
  <header class="page-header"><div class="titles">
    <a class="back-link" href="searchInventory.php"><i class="fas fa-arrow-left" aria-hidden="true"></i> Inventory</a>
    <h1>Count your stock</h1>
  </div></header>

  <?php if (!$items['n']): ?>
  <div class="sheet empty-state"><h2>Nothing to count yet</h2><p>Add your items first.</p><a class="btn" href="searchInventory.php?add=1">Add an item</a></div>
  <?php else: ?>
  <div class="counts-two">
    <?php if ($counts): ?>
    <section aria-labelledby="goingTitle">
      <h2 id="goingTitle">Under way</h2>
      <ul class="sheet going">
        <?php foreach ($counts as $c): $ready = $c['places'] === $c['counted']; ?>
        <li><div><h3><a href="stockCount.php?id=<?php echo (int) $c['CountID']; ?>"><?php echo own($c['Name']); ?></a></h3>
          <p class="muted"><?php echo $n($c['counted']); ?> of <?php echo $n($c['places']); ?> counted<?php echo $c['different'] ? ', ' . $n($c['different']) . ' different' : ''; ?>. Started <?php echo timeHere($c['CreatedAt'], 'M j'); ?> by <?php echo $h($c['userName'] ?? 'someone'); ?>.</p>
          <progress max="<?php echo (int) $c['places']; ?>" value="<?php echo (int) $c['counted']; ?>" aria-hidden="true"></progress></div>
          <a class="btn" href="stockCount.php?id=<?php echo (int) $c['CountID']; ?>"><?php echo $ready ? 'Check it' : ($c['counted'] ? 'Carry on' : 'Start'); ?><span class="visually-hidden">, <?php echo own($c['Name']); ?></span></a></li>
        <?php endforeach; ?>
      </ul>
    </section>
    <?php endif; ?>
    <section aria-labelledby="newTitle">
      <h2 id="newTitle">Start a count</h2>
      <p class="muted">A few at a time is enough. Your warehouse can keep working while you count.</p>
      <?php if ($regular && $regular['due']): ?>
      <div class="sheet ways due"><form action="actions/startCount.php" method="post"><?php echo csrfField(); ?><input type="hidden" name="what" value="regular"><span><b><?php echo $regular['name']; ?></b><span class="muted"><?php echo $n($regular['items']); ?> items that weren't counted for the longest</span></span><button class="btn btn-primary">Start it</button></form></div>
      <?php endif; ?>
      <div class="sheet ways">
        <?php if ($areas): ?>
        <form action="actions/startCount.php" method="post"><?php echo csrfField(); ?><input type="hidden" name="what" value="area">
          <label for="area">A rack</label><select class="form-select" id="area" name="area"><?php foreach ($areas as $a): ?><option value="<?php echo (int) $a['AreaID']; ?>"><?php echo own($a['Name'] . ($many ? ", {$a['Building']}" : '')); ?></option><?php endforeach; ?></select><button class="btn btn-secondary">Count it</button></form>
        <?php endif; if ($categories): ?>
        <form action="actions/startCount.php" method="post"><?php echo csrfField(); ?><input type="hidden" name="what" value="category">
          <label for="category">A category</label><select class="form-select" id="category" name="category"><?php foreach ($categories as $c): ?><option><?php echo own($c); ?></option><?php endforeach; ?></select><button class="btn btn-secondary">Count it</button></form>
        <?php endif; ?>
        <form action="actions/startCount.php" method="post"><?php echo csrfField(); ?><input type="hidden" name="what" value="old">
          <label for="number">Items not counted for the longest</label><select class="form-select" id="number" name="number"><?php foreach ([10, 25, 50, 100] as $k): ?><option value="<?php echo $k; ?>"<?php echo $k === 25 ? ' selected' : ''; ?>><?php echo $k; ?> items</option><?php endforeach; ?></select><button class="btn btn-secondary">Count them</button></form>
        <form action="actions/startCount.php" method="post"><?php echo csrfField(); ?><input type="hidden" name="what" value="all">
          <span><b>Everything</b><span class="muted"><?php echo $n($items['counted']); ?> of <?php echo $n($items['n']); ?> items have been counted before</span></span><button class="btn btn-secondary">Count it all</button></form>
      </div>
      <p class="muted">To count certain items, tick them on <a href="searchInventory.php">Inventory</a> and choose Count.</p>
      <h2>Counting regularly</h2>
      <?php if (can('team')): ?>
      <form class="panel panel-pad every" action="actions/saveCounts.php" method="post"><?php echo csrfField(); ?>
        <div><label class="form-label" for="every">How often</label><select class="form-select" id="every" name="every"><?php foreach (COUNT_EVERY as $days => [$label]): ?><option value="<?php echo $days; ?>"<?php echo $days === (int) $set['CountEvery'] ? ' selected' : ''; ?>><?php echo $label; ?></option><?php endforeach; ?></select></div>
        <div><label class="form-label" for="items">How many items</label><input class="form-control" type="number" id="items" name="items" inputmode="numeric" min="1" max="200" step="1" value="<?php echo (int) $set['CountItems']; ?>" required></div>
        <button class="btn btn-secondary">Save</button>
      </form>
      <?php endif; ?>
      <p class="muted"><?php echo !$regular ? 'It is off.' : COUNT_EVERY[$regular['every']][0] . ', the ' . $n($regular['items']) . ' items that weren\'t counted for the longest' . ($regular['due'] ? '.' : '. The next one is on ' . date('F j', strtotime($regular['next'])) . '.'); ?><?php echo can('team') ? '' : ' An admin can change this.'; ?></p>
    </section>
  </div>
  <?php endif; ?>
</main>
<?php include 'includes/flash.php'; ?>
</body>
</html>
