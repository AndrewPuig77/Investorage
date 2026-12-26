<?php
// labels.php - labels to print: for items (?sku[]=) or for the spots of a rack (?area=)
require_once __DIR__ . '/includes/bootstrap.php';
include 'includes/connection.php';
include 'includes/indexElements.php';
include 'includes/spots.php';
include 'includes/codes.php';

if (!isset($_SESSION["userID"], $_SESSION["GroupID"])) {
    header("Location: logIn.php");
    exit();
}
$GroupID = (int) $_SESSION["GroupID"];
const LABELS_MOST = 1000;

// The sizes people buy, in inches: [width, height, across, down, side margin, top margin, gap]
$sizes = [
    'sheet30' => ['Sheet of 30 (Avery 5160)', 2.625, 1, 3, 10, 0.1875, 0.5, 0.125],
    'sheet10' => ['Sheet of 10 (Avery 5163)', 4, 2, 2, 5, 0.15625, 0.5, 0.1875],
    'roll'    => ['Label printer, 2.25 × 1.25 in', 2.25, 1.25, 1, 1, 0, 0, 0],
];
$size   = is_string($_GET['size'] ?? null) && isset($sizes[$_GET['size']]) ? $_GET['size'] : 'sheet30';
$each   = is_string($_GET['each'] ?? null) ? max(1, min(100, (int) $_GET['each'])) : 1;
$areaID = is_string($_GET['area'] ?? null) ? (int) $_GET['area'] : 0;
$skus   = array_values(array_unique(array_filter((array) ($_GET['sku'] ?? []), 'is_string')));
$skus   = array_slice($skus, 0, 200);

$labels = [];   // [big text, small text, code]
$title  = 'Labels';
if ($areaID) {
    $prefixes = buildingPrefixes($conn, $GroupID);
    $stmt = $conn->prepare("
        SELECT s.Code, s.BuildingID, s.Bay, s.Shelf, a.Name, a.Kind FROM Spots s INNER JOIN Areas a ON a.AreaID = s.AreaID
        WHERE s.AreaID = ? AND s.GroupID = ? ORDER BY s.Bay, s.Shelf LIMIT " . (LABELS_MOST + 1));
    $stmt->bind_param("ii", $areaID, $GroupID);
    $stmt->execute();
    foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $spot) {
        $code = ($prefixes[$spot['BuildingID']] ?? '') . $spot['Code'];
        $labels[] = [$code, $spot['Kind'] === 'rack' ? "{$spot['Name']}, bay {$spot['Bay']}, shelf {$spot['Shelf']}" : $spot['Name'], $code];
        $title = "Labels for {$spot['Name']}";
    }
} elseif ($skus) {
    $stmt = $conn->prepare("SELECT SKU, Name, Barcode FROM Inventory WHERE GroupID = ? AND SKU IN (" . implode(',', array_fill(0, count($skus), '?')) . ") ORDER BY Name, InventoryID");
    $stmt->bind_param('i' . str_repeat('s', count($skus)), $GroupID, ...$skus);
    $stmt->execute();
    foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $item) {
        $labels[] = [$item['Name'], $item['SKU'], (string) ($item['Barcode'] ?? '') !== '' ? $item['Barcode'] : $item['SKU']];
    }
    $title = count($labels) === 1 ? "Label for {$labels[0][0]}" : 'Labels for ' . count($labels) . ' items';
}
$conn->close();
$repeated = [];
foreach ($labels as $label) {
    for ($n = 0; $n < $each && count($repeated) <= LABELS_MOST; $n++) $repeated[] = $label;
}
$cut    = count($repeated) > LABELS_MOST;
$labels = array_slice($repeated, 0, LABELS_MOST);
$noBars = count(array_filter($labels, fn($label) => code128Svg($label[2]) === null));

[, $w, $hgt, $across, $down, $side, $top, $gap] = $sizes[$size];
$h = fn($text) => htmlspecialchars((string) $text);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <?php echo $head; ?>
  <title><?php echo $h($title); ?> | Investorage</title>
  <link rel="stylesheet" href="<?php echo asset('css/labels.css'); ?>">
  <style>
    @page { margin: 0; size: <?php echo $size === 'roll' ? "{$w}in {$hgt}in" : 'letter'; ?>; }
    .label-page { --w: <?php echo $w; ?>in; --h: <?php echo $hgt; ?>in; --across: <?php echo $across; ?>; --gap: <?php echo $gap; ?>in; padding: <?php echo $top; ?>in <?php echo $side; ?>in 0; width: <?php echo $size === 'roll' ? "{$w}in" : '8.5in'; ?>; height: <?php echo $size === 'roll' ? "{$hgt}in" : '11in'; ?>; }
  </style>
</head>
<body class="new">
<?php echo $navActive; ?>

<main class="page labels">
  <header class="page-header noprint">
    <div class="titles">
      <a class="back-link" href="<?php echo $areaID ? 'warehouseMap.php?area=' . $areaID : 'searchInventory.php'; ?>"><i class="fas fa-arrow-left" aria-hidden="true"></i> <?php echo $areaID ? 'Map' : 'Inventory'; ?></a>
      <h1><?php echo $h($title); ?></h1>
    </div>
    <?php if ($labels): ?><button type="button" class="btn btn-primary" onclick="print()">Print</button><?php endif; ?>
  </header>
  <?php if (!$labels): ?>
  <div class="sheet empty-state"><h2>Nothing to print</h2><p>Tick items on the inventory page, or open a rack on the map, and choose Print labels.</p><a class="btn" href="searchInventory.php">Go to inventory</a></div>
  <?php else: ?>
  <form class="label-options noprint" method="get">
    <?php if ($areaID): ?><input type="hidden" name="area" value="<?php echo $areaID; ?>"><?php endif; ?>
    <?php foreach ($areaID ? [] : $skus as $sku): ?><input type="hidden" name="sku[]" value="<?php echo $h($sku); ?>"><?php endforeach; ?>
    <label>Paper <select class="form-select" name="size" onchange="this.form.submit()"><?php foreach ($sizes as $key => [$name]): ?><option value="<?php echo $key; ?>"<?php echo $key === $size ? ' selected' : ''; ?>><?php echo $name; ?></option><?php endforeach; ?></select></label>
    <label>Of each <input class="form-control" type="number" name="each" min="1" max="100" value="<?php echo $each; ?>" onchange="this.form.submit()"></label>
    <noscript><button class="btn btn-secondary">Show</button></noscript>
  </form>
  <p class="muted noprint">In the print window, choose no margins and a scale of 100%.<?php echo $cut ? ' Only the first ' . number_format(LABELS_MOST) . ' labels are here.' : ''; ?><?php echo $noBars ? " $noBars can't have a barcode, because the SKU has letters that barcodes don't. Give the item a barcode to fix that." : ''; ?></p>
  <div class="label-pages" tabindex="0" role="group" aria-label="Labels">
    <?php foreach (array_chunk($labels, $across * $down) as $sheet): ?>
    <div class="label-page"><?php foreach ($sheet as [$big, $small, $code]): ?><div class="label<?php echo $areaID ? ' spot-label' : ''; ?>"><b><?php echo $h($big); ?></b><small><?php echo $h($small); ?></small><?php echo code128Svg($code) ?? ''; ?><?php if ($code !== $big && $code !== $small): ?><small><?php echo $h($code); ?></small><?php endif; ?></div><?php endforeach; ?></div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
</main>
</body>
</html>
