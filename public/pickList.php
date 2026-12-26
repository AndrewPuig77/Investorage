<?php
// pickList.php - collecting an order: the next spot, how many to take, and the way there on the map.
// Works as plain forms; assets/js/pick.js swaps the panel in place and draws the walk in 3D.
require_once __DIR__ . '/includes/bootstrap.php';
include 'includes/connection.php';
include 'includes/indexElements.php';
include 'includes/spots.php';
include 'includes/codes.php';
include 'includes/scene.php';
include 'includes/route.php';
include 'includes/picking.php';
include 'includes/batches.php';

if (!isset($_SESSION["userID"], $_SESSION["GroupID"])) {
    header("Location: logIn.php");
    exit();
}
$GroupID = (int) $_SESSION["GroupID"];
$plan    = pickPlan($conn, $GroupID, pickIDs($_GET['id'] ?? ''));
if (!$plan) {
    header("Location: exportWarehouseView.php?error=" . urlencode('That pick list was sent or cancelled.'));
    exit();
}
['lists' => $lists, 'need' => $need, 'items' => $items, 'stops' => $stops, 'done' => $done, 'short' => $short, 'route' => $route] = $plan;
$pickID = implode(',', array_keys($lists));
$list   = reset($lists);
$alone  = count($lists) === 1;
$title  = $alone ? $list['Destination'] : count($lists) . ' orders at once';
// "2 for Corner Shop, 1 for Ana": who gets how many of what is taken now, in the same order as pickItem.php shares them out
$sharing = function ($id, $qty) use ($need, $lists) {
    $parts = [];
    foreach ($need[$id] ?? [] as $pick => $n) {
        if (($share = min($n, $qty)) > 0) $parts[] = number_format($share) . ' for ' . $lists[$pick]['Destination'];
        $qty -= $share;
    }
    return implode(', ', $parts);
};
$unit = pickRows($conn, "SELECT MapUnit FROM WarehouseGroups WHERE GroupID = ?", "i", $GroupID)[0]['MapUnit'] ?? 'ft';

$have  = is_string($_GET['have'] ?? null) ? $_GET['have'] : '';   // the building the browser has already drawn
$scene = null;
if ($route) {
    $scene = $have === (string) $route['building'] ? ['building' => $route['building']] : mapScene($conn, $plan['buildings'], $plan['areas'], $route['building']);
    $first = $route['spots'][0];
    $seen  = array_slice($route['legs'], 0, $route['sure']);
    $scene['route'] = [
        'me'    => $route['at'],
        'next'  => $route['legs'][0],
        'rest'  => array_values(array_filter([...array_slice($seen, 1), ...($route['sure'] > count($route['legs']) ? [$route['back']] : [])])),
        'goal'  => [$first['area'], $first['bay'], $first['shelf']],
        'stops' => [],
    ];
    // One name for each place to stand, in the order of the walk
    $racks = array_filter($plan['areas'], fn($a) => (int) $a['BuildingID'] === $route['building'] && $a['Kind'] === 'rack');
    $b = $plan['buildings'][$route['building']];
    $named = [];
    foreach (array_slice($route['spots'], 0, 60) as $n => $s) {
        $at = standAt($plan['areas'][$s['area']], $s['bay'], $racks, (int) $b['Width'], (int) $b['Depth']);
        $named[implode(' ', $at)] ??= [$at[0], $at[1], $n ? (string) ($n + 1) : $s['short']];
    }
    $scene['route']['stops'] = array_values($named);
    $scene['lit'] = [[...$scene['route']['goal'], true]];
}
$batches = $stops ? pickBatches($conn, $stops[0]['item'], $stops[0]['qty'], $plan['taken'][$stops[0]['item']] ?? 0) : '';
$conn->close();

$h     = fn($text) => htmlspecialchars((string) $text);
$n     = fn($number) => number_format((int) $number);
$total = count($stops) + count($done);
$walk  = $unit === 'm' ? max(1, round($plan['length'] / 100)) . ' m' : max(1, round($plan['length'] / 30.48)) . ' ft';
$next  = $stops[0] ?? null;
$units = array_sum(array_column($done, 'qty'));
$name  = fn($spot) => $spot['code'] !== '' ? $spot['code'] : ($spot['id'] ? 'A spot that was removed' : 'Not on a shelf yet');
$many  = count($plan['buildings']) > 1;
$where = fn($spot) => $spot['place'] === '' ? '' : $spot['place'] . ($many ? ', ' . $plan['buildings'][$spot['building']]['Name'] : '');
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <?php echo $head; ?>
  <title>Collect for <?php echo $h($title); ?> | Investorage</title>
  <link rel="stylesheet" href="<?php echo asset('css/map.css'); ?>">
  <link rel="stylesheet" href="<?php echo asset('css/pick.css'); ?>">
</head>
<body class="new picking">
<?php echo $navActive; ?>

<main class="pick">
  <div class="pick-panel" id="pickPanel">
    <a class="back-link" href="exportWarehouseView.php"><i class="fas fa-arrow-left" aria-hidden="true"></i> Orders</a>
    <h1><?php echo $alone ? own($title) : $h($title); ?></h1>
    <?php if (!$alone): ?><p><?php echo own(implode(', ', array_column($lists, 'Destination'))); ?></p><?php elseif ($list['WhoName'] !== null && (int) $list['AssignedTo'] !== (int) $_SESSION['userID']): ?><p class="alert"><?php echo $h($list['WhoName']); ?> has this one.</p><?php endif; ?>
    <p class="muted"><?php echo $next ? count($done) . ' of ' . $total . ($total === 1 ? ' stop done' : ' stops done') . ($route ? ", $walk to walk" : '') : ($units ? 'Everything there was is collected' : 'Nothing to collect'); ?></p>
    <progress max="<?php echo max(1, $total); ?>" value="<?php echo count($done); ?>" aria-label="Stops done"></progress>

    <?php if ($next): $item = $items[$next['item']]; ?>
    <form class="pick-next" action="actions/pickItem.php" method="post" data-codes="<?php echo $h(json_encode(array_values(array_unique([$item['SKU'], ...($item['Barcode'] ? codeParams($item['Barcode']) : [])])))); ?>" data-spot="<?php echo $h(json_encode([$next['spot']['code'], $next['spot']['short']])); ?>" data-name="<?php echo own($item['Name']); ?>">
      <?php echo csrfField(); ?>
      <input type="hidden" name="pick" value="<?php echo $pickID; ?>"><input type="hidden" name="item" value="<?php echo $next['item']; ?>"><input type="hidden" name="spot" value="<?php echo $next['spot']['id']; ?>">
      <h2 id="nextStop"><span class="visually-hidden">Next: </span><?php echo $h($name($next['spot'])); ?></h2>
      <p class="muted"><?php echo $h($where($next['spot']) ?: 'Look where new deliveries are left.'); ?></p>
      <p class="pick-what"><b><?php echo own($item['Name']); ?></b><span class="muted"><?php echo $h($item['SKU']); ?></span></p>
      <?php if (!$alone): ?><p class="pick-batch"><?php echo $h($sharing($next['item'], $next['qty'])); ?></p><?php endif; ?>
      <?php if ($batches): ?><p class="pick-batch"><?php echo $h($batches); ?></p><?php endif; ?>
      <div class="pick-take">
        <span class="take"><span>Take</span> <b><?php echo $n($next['qty']); ?></b></span>
        <button class="btn btn-primary btn-lg" name="got" value="<?php echo $next['qty']; ?>">Got <?php echo $next['qty'] === 1 ? 'it' : ($next['qty'] === 2 ? 'both' : 'all ' . $n($next['qty'])); ?></button>
      </div>
      <div class="pick-check"><label class="visually-hidden" for="check">Scan the item or the shelf to check</label>
        <input class="form-control" id="check" type="text" autocomplete="off" placeholder="Scan to check, if you like" data-scan="the item or the shelf label"><p id="checked" role="status"></p></div>
    </form>
    <details class="pick-fewer">
      <summary>There aren't enough here</summary>
      <form action="actions/pickItem.php" method="post">
        <?php echo csrfField(); ?>
        <input type="hidden" name="pick" value="<?php echo $pickID; ?>"><input type="hidden" name="item" value="<?php echo $next['item']; ?>"><input type="hidden" name="spot" value="<?php echo $next['spot']['id']; ?>">
        <label for="fewer">How many did you find?</label>
        <div><input class="form-control" id="fewer" type="number" inputmode="numeric" name="got" min="0" max="<?php echo $next['qty']; ?>" step="1" value="0" required> <button class="btn btn-secondary">Took these</button></div>
        <p class="muted">If there are more somewhere else, that spot is added to your walk.</p>
      </form>
    </details>
    <?php endif; ?>

    <?php if ($short): ?>
    <div class="alert alert-warning"><b>Not enough to be found</b>
      <ul><?php foreach ($short as $id => $missing): ?><li><?php echo $h($items[$id]['Name']); ?>: <?php echo $n($missing); ?> of <?php echo $n($items[$id]['Quantity']); ?> missing<?php echo $items[$id]['Exists_'] ? '' : ', it was removed from your inventory'; ?></li><?php endforeach; ?></ul></div>
    <?php endif; ?>

    <?php if (!$next && !$alone): ?>
    <h2>Now pack each order</h2>
    <ul class="pick-list">
      <?php foreach ($lists as $id => $one): ?>
      <li><span><b><?php echo own($one['Destination']); ?></b><span class="muted">Check what goes in while you pack</span></span><a class="btn" href="pack.php?id=<?php echo $id; ?>">Pack it<span class="visually-hidden">: <?php echo own($one['Destination']); ?></span></a></li>
      <?php endforeach; ?>
    </ul>
    <?php elseif (!$next): ?>
    <form action="actions/finishPick.php" method="post" class="pick-send">
      <?php echo csrfField(); ?><input type="hidden" name="pick" value="<?php echo $pickID; ?>">
      <?php if ($units): ?>
      <p><b><?php echo $n($units), $units === 1 ? ' unit' : ' units'; ?></b> ready to go. Sending takes them out of your stock.</p>
      <button class="btn btn-primary btn-lg">Send to <?php echo $h(mb_strimwidth($list['Destination'], 0, 40, '…')); ?></button>
      <a class="btn btn-secondary" href="pack.php?id=<?php echo $pickID; ?>">Check it while packing</a>
      <?php else: ?><p>None of these could be found, so there is nothing to send.</p><?php endif; ?>
    </form>
    <?php endif; ?>

    <?php if (count($stops) > 1): ?>
    <h3>After that</h3>
    <ol class="pick-list" start="<?php echo count($done) + 2; ?>">
      <?php foreach (array_slice($stops, 1, 100) as $i => $stop): ?>
      <li><span class="num" aria-hidden="true"><?php echo $i + 2; ?></span><span><b><?php echo $h($items[$stop['item']]['Name']); ?></b><span class="muted"><?php echo $h($name($stop['spot'])); ?></span></span><b><?php echo $n($stop['qty']); ?></b></li>
      <?php endforeach; ?>
    </ol>
    <?php if (count($stops) > 101): ?><p class="muted">and <?php echo $n(count($stops) - 101); ?> more</p><?php endif; ?>
    <?php endif; ?>

    <?php if ($done): ?>
    <details class="pick-done"<?php echo $next ? '' : ' open'; ?>>
      <summary>Collected (<?php echo count($done); ?>)</summary>
      <ul class="pick-list">
        <?php foreach (array_reverse($done) as $take): ?>
        <li><span><b><?php echo isset($items[$take['item']]) ? own($items[$take['item']]['Name']) : 'Removed item'; ?></b><span class="muted"><?php echo $h($name($take['spot'])); ?></span></span><b><?php echo $take['qty'] ? $n($take['qty']) : 'None'; ?></b>
          <form action="actions/pickItem.php" method="post"><?php echo csrfField(); ?><input type="hidden" name="pick" value="<?php echo $pickID; ?>"><input type="hidden" name="item" value="<?php echo $take['item']; ?>"><input type="hidden" name="spot" value="<?php echo $take['spot']['id']; ?>"><button class="btn-row" name="back" value="1">Undo<span class="visually-hidden"> <?php echo $h($items[$take['item']]['Name'] ?? ''); ?></span></button></form></li>
        <?php endforeach; ?>
      </ul>
    </details>
    <?php endif; ?>

    <div class="pick-more">
      <?php if ($stops): ?><button type="button" class="btn btn-secondary" onclick="print()">Print the list</button><?php endif; ?>
      <?php if ($next && $units && $alone): ?>
      <form action="actions/finishPick.php" method="post" data-confirm="Send the <?php echo $n($units); ?> you have and leave the rest?"><?php echo csrfField(); ?><input type="hidden" name="pick" value="<?php echo $pickID; ?>"><button class="btn btn-secondary">Send without the rest</button></form>
      <?php endif; ?>
      <?php if (can('send') && $alone): ?>
      <form action="actions/finishPick.php" method="post" data-confirm="Cancel this pick list? Your stock stays as it is."><?php echo csrfField(); ?><input type="hidden" name="pick" value="<?php echo $pickID; ?>"><button class="btn-danger-soft" name="cancel" value="1">Cancel the list</button></form>
      <?php endif; ?>
    </div>
    <script type="application/json" id="pickData"><?php echo json_encode($scene, JSON_HEX_TAG | JSON_HEX_AMP); ?></script>
  </div>

  <div class="pick-map" id="pickMap" hidden>
    <canvas id="scene" aria-hidden="true"></canvas><canvas id="names" aria-hidden="true"></canvas>
    <div class="map-tools" id="tools" role="group" aria-label="View">
      <button type="button" data-do="next">Next stop</button>
      <button type="button" data-do="all">See it all</button>
      <button type="button" data-do="flat" aria-pressed="false">From above</button>
    </div>
  </div>
  <p class="visually-hidden" id="said" role="status"></p>
</main>

<div class="pick-paper" aria-hidden="true">
  <h1>Collect for <?php echo $h($title); ?></h1>
  <p>Pick list <?php echo $pickID; ?>, <?php echo timeHere($list['CreatedAt']); ?>. In the order to walk.</p>
  <table><thead><tr><th></th><th>Spot</th><th>Item</th><th>SKU</th><th>Take</th><th>Took</th></tr></thead><tbody>
    <?php foreach ($stops as $i => $stop): ?><tr><td><?php echo $i + 1; ?></td><td><b><?php echo $h($name($stop['spot'])); ?></b></td><td><?php echo own($items[$stop['item']]['Name']); ?></td><td><?php echo $h($items[$stop['item']]['SKU']); ?></td><td><b><?php echo $n($stop['qty']); ?></b><?php if (!$alone): ?><br><?php echo $h($sharing($stop['item'], $stop['qty'])); endif; ?></td><td></td></tr><?php endforeach; ?>
  </tbody></table>
</div>

<script src="<?php echo asset('js/three.min.js'); ?>"></script>
<script src="<?php echo asset('js/sitemodel.js'); ?>"></script>
<script src="<?php echo asset('js/pick.js'); ?>"></script>
<?php include 'includes/flash.php'; ?>
</body>
</html>
