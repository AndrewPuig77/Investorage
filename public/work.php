<?php
// work.php - the start of a shift: scan something, or take the next job. The first page for the floor team.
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
$me      = (int) $_SESSION["userID"];
$jobs    = floorJobs($conn, $GroupID);
$people  = floorPeople($conn, $GroupID);
$hasMap  = (bool) pickRows($conn, "SELECT 1 FROM Spots WHERE GroupID = ? LIMIT 1", "i", $GroupID);
$loose   = $hasMap ? count(looseItems($conn, $GroupID, 100)) : 0;
$regular = regularCount($conn, $GroupID);
$conn->close();
$of      = fn($kind) => count(array_filter($jobs, fn($job) => $job['kind'] === $kind));
$mine    = array_filter($jobs, fn($job) => $job['who'] === $me);
$free    = array_filter($jobs, fn($job) => !$job['who']);
$others  = array_filter($jobs, fn($job) => $job['who'] && $job['who'] !== $me);
usort($mine, fn($a, $b) => $b['late'] <=> $a['late']);
usort($free, fn($a, $b) => $b['late'] <=> $a['late']);
$manage  = can('approve') && count($people) > 1;
$h       = fn($text) => htmlspecialchars((string) $text);
$hour    = (int) (new DateTime('now', new DateTimeZone(userZone())))->format('G');
$hello   = $hour < 12 ? 'Good morning' : ($hour < 18 ? 'Good afternoon' : 'Good evening');
$tiles   = array_filter([
    ['pickList', 'Collect orders', $of('pick'), $of('pick') === 1 ? current(array_filter($jobs, fn($job) => $job['kind'] === 'pick'))['href'] : 'exportWarehouseView.php'],
    ['receive', 'Check in deliveries', $of('delivery'), $of('delivery') === 1 ? current(array_filter($jobs, fn($job) => $job['kind'] === 'delivery'))['href'] : 'orderManagement.php?status=pending'],
    $hasMap ? ['away', 'Put stock away', $loose, 'putAway.php'] : null,
    ['count', 'Count', $of('count') + (int) ($regular && $regular['due']), 'stockCounts.php'],
]);
$list = function (array $some, $kind) use ($h, $manage, $people, $me) {
    ob_start(); ?>
    <ul class="sheet jobs">
      <?php foreach ($some as $job): ?>
      <li>
        <div><h3><?php echo $h($job['title']); ?></h3><p class="<?php echo $job['late'] ? 'late' : 'muted'; ?>"><?php echo $h($job['text']); ?></p></div>
        <?php if ($manage): ?>
        <form class="who" action="actions/assignJob.php" method="post"><?php echo csrfField(); ?><input type="hidden" name="kind" value="<?php echo $job['kind']; ?>"><input type="hidden" name="id" value="<?php echo $h($job['id']); ?>">
          <select class="form-select" name="who" aria-label="Who does this: <?php echo $h($job['title']); ?>"><option value="">Anyone</option><?php foreach ($people as $id => $name): ?><option value="<?php echo $id; ?>"<?php echo $id === $job['who'] ? ' selected' : ''; ?>><?php echo $id === $me ? 'Me' : own($name); ?></option><?php endforeach; ?></select><button class="btn-row">Save</button></form>
        <?php elseif ($kind !== 'others' && count($people) > 1): ?>
        <form action="actions/assignJob.php" method="post"><?php echo csrfField(); ?><input type="hidden" name="kind" value="<?php echo $job['kind']; ?>"><input type="hidden" name="id" value="<?php echo $h($job['id']); ?>"><button class="btn btn-secondary" name="who" value="<?php echo $kind === 'mine' ? '' : $me; ?>"><?php echo $kind === 'mine' ? 'Give it back' : 'I\'ll do it'; ?><span class="visually-hidden">: <?php echo $h($job['title']); ?></span></button></form>
        <?php elseif ($kind === 'others'): ?><p class="muted"><?php echo own($job['whoName']); ?></p><?php endif; ?>
        <a class="btn<?php echo $kind === 'mine' ? ' btn-primary' : ''; ?>" href="<?php echo $h($job['href']); ?>"><?php echo $job['button']; ?><span class="visually-hidden">: <?php echo $h($job['title']); ?></span></a>
      </li>
      <?php endforeach; ?>
    </ul>
    <?php return ob_get_clean();
};
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <?php echo $head; ?>
  <title>Your jobs | Investorage</title>
  <link rel="stylesheet" href="<?php echo asset('css/work.css'); ?>">
</head>
<body class="new">
<?php echo $navActive; ?>

<main class="page work">
  <header class="page-header"><h1 class="titles"><?php echo $hello, ', ', own($_SESSION['userName'] ?? ''); ?></h1></header>

  <form class="scan-any" action="item.php" method="get" role="search">
    <label for="code">Scan an item to move, count or change it</label>
    <input class="form-control" type="search" id="code" name="code" placeholder="Or type its name or SKU" autocomplete="off" data-scan="an item or a shelf label" required>
  </form>

  <nav class="tiles" aria-label="Jobs by kind">
    <?php foreach ($tiles as [, $label, $n, $href]): ?><a href="<?php echo $h($href); ?>"><b><?php echo $n >= 100 ? '99+' : $n; ?></b><span><?php echo $label; ?></span></a><?php endforeach; ?>
  </nav>

  <?php if ($mine): ?><section aria-labelledby="mineTitle"><h2 id="mineTitle">Yours</h2><?php echo $list($mine, 'mine'); ?></section><?php endif; ?>
  <?php if ($regular && $regular['due']): ?>
  <section aria-labelledby="regularTitle"><h2 id="regularTitle"><?php echo $regular['name']; ?></h2>
    <form class="sheet regular" action="actions/startCount.php" method="post"><?php echo csrfField(); ?><input type="hidden" name="what" value="regular"><p><?php echo number_format($regular['items']); ?> items that weren't counted for the longest. A few at a time keeps your stock right without closing for it.</p><button class="btn">Start counting</button></form></section>
  <?php endif; ?>
  <?php if ($free): ?><section aria-labelledby="freeTitle"><h2 id="freeTitle"><?php echo $mine || $others ? 'Nobody has these yet' : 'To do'; ?></h2><?php echo $list($free, 'free'); ?></section><?php endif; ?>
  <?php if (!$mine && !$free): ?><p class="sheet nothing"><?php echo $loose ? 'No orders, deliveries or counts are waiting. There is stock to put away.' : 'No orders, deliveries or counts are waiting.'; ?></p><?php endif; ?>
  <?php if ($others): ?><section aria-labelledby="othersTitle"><h2 id="othersTitle">Someone is on these</h2><?php echo $list($others, 'others'); ?></section><?php endif; ?>
</main>
<?php include 'includes/flash.php'; ?>
<script>
  // Choosing a name saves it
  document.querySelectorAll('.who').forEach(function (form) { form.classList.add('auto'); form.querySelector('select').addEventListener('change', function () { form.submit(); }); });
</script>
</body>
</html>
