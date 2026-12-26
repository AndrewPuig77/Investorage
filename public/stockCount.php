<?php
// stockCount.php - counting, spot by spot. What the system expects stays hidden until something is entered,
// so nobody counts towards it. assets/js/count.js saves each number as it is typed or scanned.
require_once __DIR__ . '/includes/bootstrap.php';
include 'includes/connection.php';
include 'includes/indexElements.php';
include 'includes/spots.php';
include 'includes/codes.php';
include 'includes/pager.php';

if (!isset($_SESSION["userID"], $_SESSION["GroupID"])) {
    header("Location: logIn.php");
    exit();
}
const LINES_SHOWN = 100;
$GroupID = (int) $_SESSION["GroupID"];
$_GET    = array_filter($_GET, 'is_string');
$countID = (int) ($_GET['id'] ?? 0);
$show    = in_array($_GET['show'] ?? '', ['left', 'different'], true) ? $_GET['show'] : '';
$find    = trim($_GET['find'] ?? '');

$rows = function ($sql, $types, ...$values) use ($conn) {
    $stmt = $conn->prepare($sql);
    $stmt->bind_param($types, ...$values);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $rows;
};
$count = $rows("SELECT Name FROM StockCounts WHERE CountID = ? AND GroupID = ?", "ii", $countID, $GroupID)[0] ?? null;
if (!$count) {
    header("Location: stockCounts.php?error=" . urlencode('That count was finished or cancelled.'));
    exit();
}
$from = "FROM CountLines l INNER JOIN Inventory i ON i.InventoryID = l.InventoryID LEFT JOIN Spots s ON s.SpotID = l.SpotID LEFT JOIN Areas a ON a.AreaID = s.AreaID WHERE l.CountID = ?";
$sum  = array_map('floatval', $rows("SELECT COUNT(*) AS places, COUNT(l.Counted) AS counted, COALESCE(SUM(l.Counted <> l.Expected), 0) AS different, COALESCE(SUM((l.Counted - l.Expected) * COALESCE(i.CostPrice, i.SalesPrice)), 0) AS worth $from", "i", $countID)[0]);
$where  = ['left' => ' AND l.Counted IS NULL', 'different' => ' AND l.Counted <> l.Expected'][$show] ?? '';
$types  = 'i';
$values = [$countID];
if ($find !== '') {
    $spotIDs = array_map('intval', array_column(findSpots($conn, $GroupID, $find), 'SpotID'));
    $like    = '%' . addcslashes($find, '\\%_') . '%';
    $where  .= " AND (i.Name LIKE ? OR i.SKU LIKE ? OR i.InventoryID IN (" . idsByCode($conn, $GroupID, $find) . ")" . ($spotIDs ? ' OR l.SpotID IN (' . implode(',', $spotIDs) . ')' : '') . ')';
    $types  .= 'ss';
    array_push($values, $like, $like);
}
$total = (int) $rows("SELECT COUNT(*) AS n $from$where", $types, ...$values)[0]['n'];
$pages = (int) ceil($total / LINES_SHOWN);
$page  = min(max(1, (int) ($_GET['page'] ?? 1)), max(1, $pages));
$lines = $rows("SELECT l.InventoryID, l.SpotID, l.Expected, l.Counted, i.SKU, i.Barcode, i.Name, s.Code, s.BuildingID, s.SpotID AS OnMap, a.Name AS Area $from$where
    ORDER BY s.SpotID IS NULL, s.BuildingID, LENGTH(a.ShortCode), a.ShortCode, s.Bay, s.Shelf, s.Code, i.Name, i.InventoryID LIMIT " . LINES_SHOWN . " OFFSET " . (($page - 1) * LINES_SHOWN), $types, ...$values);
$prefixes = buildingPrefixes($conn, $GroupID);
$conn->close();

$places = [];   // by spot
foreach ($lines as $line) $places[$line['OnMap'] === null ? 0 : $line['SpotID']][] = $line;
$h   = fn($text) => htmlspecialchars((string) $text);
$n   = fn($number) => number_format((int) $number);
$url = fn(array $changes) => 'stockCount.php?' . http_build_query(array_filter(array_merge(['id' => (string) $countID, 'show' => $show, 'find' => $find], $changes), 'strlen'));
$difference = fn($line) => $line['Counted'] === null ? '' : ((int) $line['Counted'] === (int) $line['Expected'] ? 'Right' : abs($line['Counted'] - $line['Expected']) . ($line['Counted'] < $line['Expected'] ? ' fewer' : ' more') . ' than ' . $n($line['Expected']));
$all = $sum['counted'] === $sum['places'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <?php echo $head; ?>
  <title>Count: <?php echo own($count['Name']); ?> | Investorage</title>
  <link rel="stylesheet" href="<?php echo asset('css/orders.css'); ?>">
  <link rel="stylesheet" href="<?php echo asset('css/count.css'); ?>">
  <script src="<?php echo asset('js/count.js'); ?>" defer></script>
</head>
<body class="new">
<?php echo $navActive; ?>
<main class="page">
  <header class="page-header"><div class="titles">
    <a class="back-link" href="stockCounts.php"><i class="fas fa-arrow-left" aria-hidden="true"></i> Stock counts</a>
    <h1><?php echo own($count['Name']); ?></h1>
  </div></header>

  <div class="count-page">
    <div class="count-main">
      <form class="order-find" method="get" role="search">
        <input type="hidden" name="id" value="<?php echo $countID; ?>"><?php if ($show): ?><input type="hidden" name="show" value="<?php echo $show; ?>"><?php endif; ?>
        <input class="form-control" type="search" id="countScan" name="find" value="<?php echo $h($find); ?>" aria-label="Scan a shelf or an item, or type a name" placeholder="Scan a shelf or an item, or type a name" autocomplete="off" data-scan="a shelf label or an item" data-scan-many>
        <div class="picks" role="group" aria-label="Show"><?php foreach (['' => 'All', 'left' => 'Not counted', 'different' => 'Different'] as $value => $label): ?><a href="<?php echo $h($url(['show' => $value])); ?>"<?php echo $show === $value ? ' aria-current="true"' : ''; ?>><?php echo $label; ?></a><?php endforeach; ?></div>
      </form>
      <p id="scanned" class="scan-said" role="status"></p>

      <?php if ($lines): ?>
      <form action="actions/countLine.php" method="post" id="countForm">
        <?php echo csrfField(); ?><input type="hidden" name="count" value="<?php echo $countID; ?>"><input type="hidden" name="back" value="<?php echo $h(http_build_query(['show' => $show, 'find' => $find, 'page' => (string) $page])); ?>">
        <?php foreach ($places as $spotID => $list): $first = $list[0]; $code = $spotID ? ($prefixes[$first['BuildingID']] ?? '') . $first['Code'] : ''; ?>
        <section class="sheet place" data-codes="<?php echo $h(json_encode($spotID ? array_values(array_unique([$code, $first['Code']])) : [])); ?>">
          <h2 tabindex="-1"><?php echo $spotID ? $h($code) : 'Not on a shelf'; ?><?php if ($spotID && $first['Area'] !== $first['Code']): ?> <small class="muted"><?php echo own($first['Area']); ?></small><?php endif; ?></h2>
          <ul><?php foreach ($list as $line): $id = $line['InventoryID'] . '_' . $line['SpotID']; ?>
            <li data-codes="<?php echo $h(json_encode(array_values(array_unique([$line['SKU'], ...($line['Barcode'] ? codeParams($line['Barcode']) : [])])))); ?>" class="<?php echo $line['Counted'] === null ? '' : ((int) $line['Counted'] === (int) $line['Expected'] ? 'right' : 'off'); ?>">
              <label for="c<?php echo $id; ?>"><b><?php echo own($line['Name']); ?></b><span class="muted"><?php echo $h($line['SKU']); ?></span></label>
              <span class="said" id="d<?php echo $id; ?>"><?php echo $difference($line); ?></span>
              <input class="form-control" type="number" inputmode="numeric" min="0" max="999999999" step="1" id="c<?php echo $id; ?>" name="counted[<?php echo $id; ?>]" value="<?php echo $line['Counted']; ?>" aria-describedby="d<?php echo $id; ?>" placeholder="?" autocomplete="off">
            </li><?php endforeach; ?></ul>
        </section>
        <?php endforeach; ?>
        <noscript><button class="btn btn-primary">Save what I counted</button></noscript>
      </form>
      <?php echo pager($page, $pages, fn($p) => $url(['page' => $p > 1 ? (string) $p : ''])); ?>
      <?php else: ?>
      <div class="sheet empty-state"><h2><?php echo $find !== '' ? 'Nothing matches' : ($show === 'left' ? 'All counted' : 'No differences'); ?></h2><a class="btn btn-secondary" href="<?php echo $h($url(['show' => '', 'find' => ''])); ?>">Show everything</a></div>
      <?php endif; ?>
    </div>

    <aside class="count-side">
      <div class="sheet panel-pad" id="countSum">
        <h2><span data-sum="counted_places"><?php echo $n($sum['counted']); ?></span> of <span data-sum="places"><?php echo $n($sum['places']); ?></span> counted</h2>
        <progress max="<?php echo (int) $sum['places']; ?>" value="<?php echo (int) $sum['counted']; ?>" aria-hidden="true"></progress>
        <p><b data-sum="different"><?php echo $n($sum['different']); ?></b> different from what was expected</p>
        <?php if (can('approve')): ?>
        <form action="actions/finishCount.php" method="post" data-ask="<?php echo $h(json_encode(['places' => (int) $sum['places']])); ?>"><?php echo csrfField(); ?><input type="hidden" name="count" value="<?php echo $countID; ?>">
          <button class="btn btn-primary" id="finish">Update the stock</button></form>
        <p class="muted" id="notAll"<?php echo $all ? ' hidden' : ''; ?>>What isn't counted stays as it is.</p>
        <form action="actions/finishCount.php" method="post" data-confirm="Cancel this count? What you counted is lost, and your stock stays as it is."><?php echo csrfField(); ?><input type="hidden" name="count" value="<?php echo $countID; ?>"><button class="btn-danger-soft" name="cancel" value="1">Cancel the count</button></form>
        <?php else: ?><p class="muted">When it's all counted, an admin or manager checks the differences and updates the stock.</p><?php endif; ?>
      </div>
      <details class="sheet panel-pad found-more">
        <summary>Found something that isn't listed?</summary>
        <form action="actions/countLine.php" method="post"><?php echo csrfField(); ?><input type="hidden" name="count" value="<?php echo $countID; ?>">
          <div><label class="form-label" for="moreCode">SKU or barcode</label><input class="form-control" id="moreCode" name="code" maxlength="64" autocomplete="off" required data-scan="the item" data-scan-fill></div>
          <div><label class="form-label" for="morePlace">Spot</label><input class="form-control" id="morePlace" name="place" maxlength="60" autocomplete="off" placeholder="Empty if it's not on a shelf" data-scan="the shelf label" data-scan-fill></div>
          <div><label class="form-label" for="moreQty">How many</label><input class="form-control" id="moreQty" name="qty" type="number" inputmode="numeric" min="0" max="999999999" step="1" required></div>
          <button class="btn btn-secondary">Add to the count</button></form>
      </details>
    </aside>
  </div>
</main>
<?php include 'includes/flash.php'; ?>
</body>
</html>
