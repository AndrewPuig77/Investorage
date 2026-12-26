<?php
// find.php - one search for everything (?q=). With quick=1 it answers assets/js/finder.js in JSON.
require_once __DIR__ . '/includes/bootstrap.php';
include 'includes/connection.php';
include 'includes/indexElements.php';
include 'includes/picking.php';
include 'includes/spots.php';
include 'includes/codes.php';
include 'includes/batches.php';
include 'includes/finding.php';

$quick = isset($_GET['quick']);
if (!isset($_SESSION["userID"], $_SESSION["GroupID"])) {
    if ($quick) {
        http_response_code(401);
        exit('[]');
    }
    header("Location: logIn.php");
    exit();
}
$GroupID = (int) $_SESSION["GroupID"];
$q       = is_string($_GET['q'] ?? null) && mb_check_encoding($_GET['q'], 'UTF-8') ? mb_substr(trim($_GET['q']), 0, 100) : '';
session_write_close();   // the next letters don't wait for this one
$groups  = $q === '' ? [] : array_merge($quick ? findPlaces($q) : [], findEverything($conn, $GroupID, $q, $quick ? 4 : 10), $quick ? [] : findPlaces($q));
if ($quick) {
    header('Content-Type: application/json; charset=utf-8');
    exit(json_encode($groups, JSON_INVALID_UTF8_SUBSTITUTE));
}
// A scanned or complete code goes straight to its item
$exact = $q === '' ? [] : pickRows($conn, "SELECT SKU FROM Inventory WHERE GroupID = ? AND InventoryID IN (" . idsByCode($conn, $GroupID, $q) . ") LIMIT 2", "i", $GroupID);
$conn->close();
if (count($exact) === 1) {
    header("Location: item.php?" . http_build_query(['sku' => $exact[0]['SKU']]));
    exit();
}
$h = fn($text) => htmlspecialchars((string) $text);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <?php echo $head; ?>
  <title>Find anything | Investorage</title>
  <link rel="stylesheet" href="<?php echo asset('css/find.css'); ?>">
</head>
<body class="new">
<?php echo $navActive; ?>

<main class="page">
  <header class="page-header"><h1 class="titles">Find anything</h1></header>
  <form class="find-form" method="get" role="search">
    <input class="form-control" type="search" name="q" aria-label="Find items, shelves, orders, suppliers, customers and batches" placeholder="Item, shelf, order, supplier, customer or batch" value="<?php echo $h($q); ?>" maxlength="100" data-scan="anything with a code"<?php echo $q === '' && !isset($_GET['photo']) ? ' autofocus' : ''; ?>>
    <button class="btn">Find</button>
  </form>
  <div class="photo-find"<?php echo can('stock') ? ' data-fill="1"' : ''; ?>>
    <?php echo csrfField(); ?>
    <label class="add-photo"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 8h3l2-3h6l2 3h3v11H4zM12 16.5a3.5 3.5 0 100-7 3.5 3.5 0 000 7"/></svg><span>Find by photo</span><input type="file" accept="image/*" class="visually-hidden"></label>
    <img class="photo-shown" alt="Your photo" width="96" height="96" hidden>
    <p><span class="muted">No label on it? Take a photo of the item. The photo stays on this device.</span><span role="status"></span></p>
  </div>
  <section class="photo-found" id="photoFound" aria-label="Items that look like the photo"></section>
  <?php if ($q !== '' && !$groups): ?>
  <div class="sheet empty-state"><h2>Nothing matches “<?php echo $h($q); ?>”</h2><p>Try a part of the word, or a SKU, order number or shelf.</p></div>
  <?php endif; ?>
  <div class="find-groups">
    <?php foreach ($groups as $n => $group): ?>
    <section aria-labelledby="group<?php echo $n; ?>"><h2 id="group<?php echo $n; ?>"><?php echo $group['title']; ?></h2>
      <ul class="sheet"><?php foreach ($group['rows'] as $row): $name = in_array($group['title'], ['Items', 'On the map', 'Suppliers and customers', 'Batches'], true) ? own($row['name']) : $h($row['name']); ?><li><?php echo $row['href'] ? '<a href="' . $h($row['href']) . '">' . $name . '</a>' : '<b>' . $name . '</b>'; ?><?php if ($row['text'] !== ''): ?><span class="muted"><?php echo $group['title'] === 'On the map' && $row['text'] !== 'Shelf' ? own($row['text']) : $h($row['text']); ?></span><?php endif; ?></li><?php endforeach; ?></ul>
      <?php if ($group['all']): ?><p><a href="<?php echo $h($group['all']); ?>">See more</a></p><?php endif; ?></section>
    <?php endforeach; ?>
  </div>
</main>
<?php include 'includes/flash.php'; ?>
<script src="<?php echo asset('js/vision.js'); ?>"></script>
<script src="<?php echo asset('js/photos.js'); ?>"></script>
<script src="<?php echo asset('js/photofind.js'); ?>"></script>
</body>
</html>
