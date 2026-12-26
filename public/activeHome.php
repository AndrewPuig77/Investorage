<?php
// activeHome.php - the dashboard: the next job first, then the racks, the figures and the latest changes
require_once __DIR__ . '/includes/bootstrap.php';

if (!isset($_SESSION["userID"]) || !isset($_SESSION["GroupID"])) {
    header("Location: logIn.php");
    exit();
}
include 'includes/connection.php';
include 'includes/indexElements.php';
include 'includes/dashboardData.php';

$h     = fn($text) => htmlspecialchars((string) $text);
$link  = fn($page, $query) => $h($page . '?' . http_build_query($query));
$tones = ['#17191C', '#FF7A2F', '#A9B0B6', '#6B737B', '#FFC5A3', '#DDE1E4'];
echo $license;
?>
<html lang="en">
<head>
  <?php echo $head; ?>
  <title>Dashboard | Investorage</title>
  <link rel="stylesheet" href="<?php echo asset('css/dashboard.css'); ?>">
</head>
<body class="new">
<?php echo $navActive; ?>
<main class="page dash">
  <?php if (isset($_GET['demo'])): ?>
    <p class="alert alert-warning">This is your own demo warehouse, with sample items and orders. Change anything you like. It's deleted when you sign out.</p>
  <?php elseif (!empty($_SESSION['isDemoAccount'])): ?>
    <p class="alert">This is a demo, and it's deleted when you sign out. <a class="alert-link" href="logInSignUp.php">Create an account</a> to keep your own stock.</p>
  <?php endif; ?>

  <header class="dash-top">
    <h1><?php echo $totals['products'] ? 'What needs doing' : 'Set up your warehouse'; ?></h1>
    <?php if ($totals['products'] && can('reports')): ?><a class="btn btn-secondary" href="week.php">Your week</a><?php endif; ?>
    <?php if ($totals['products'] && can('stock')): ?><a class="btn btn-secondary" href="work.php">Start a shift</a><?php endif; ?>
    <?php if ($totals['products']): ?>
    <form action="find.php" method="get" role="search">
      <input class="form-control" type="search" name="q" aria-label="Find anything" placeholder="Find anything">
      <button class="btn btn-secondary">Find</button>
    </form>
    <?php endif; ?>
  </header>

  <section class="next" aria-labelledby="next-job">
    <div>
      <h2 id="next-job"><?php echo $h($next['title']); ?></h2>
      <p><?php echo $h($next['text']); ?></p>
      <a class="btn btn-primary btn-lg" href="<?php echo $h($next['href']); ?>"><?php echo $h($next['button']); ?></a>
    </div>
    <div class="next-art"><canvas class="detail" data-object="<?php echo $next['object']; ?>" aria-hidden="true"></canvas></div>
  </section>

  <div class="two">
    <section>
      <h2>Then</h2>
      <ul class="sheet todo">
        <?php foreach ($jobs as $job): ?>
          <li><div><h3><?php echo $h($job['title']); ?></h3><p class="muted"><?php echo $h($job['text']); ?></p></div><a class="btn btn-secondary btn-sm" href="<?php echo $h($job['href']); ?>"><?php echo $h($job['button']); ?></a></li>
        <?php endforeach; ?>
        <?php if (!$jobs): ?><li><p class="muted">Nothing else today.</p></li><?php endif; ?>
      </ul>
    </section>
    <section>
      <h2>Your racks</h2>
      <?php if ($racks): ?>
        <ul class="racks">
          <?php foreach ($racks as $rack): ?>
            <li style="--bays: <?php echo $rack['bays']; ?>; --cell: <?php echo max(8, min(24, intdiv(120, $rack['shelves']))); ?>px">
              <a href="<?php echo $link('warehouseMap.php', ['area' => $rack['id']]); ?>">
                <span><b><?php echo own($rack['name']); ?></b><span class="muted"><?php echo $rack['used'], ' of ', $rack['bays'] * $rack['shelves']; ?> used</span></span>
                <?php if ($rack['big']): ?><span class="rackbar" aria-hidden="true"><i style="width: <?php echo $rack['used'] / ($rack['bays'] * $rack['shelves']) * 100; ?>%"></i></span><?php else: ?>
                <span class="minirack" aria-hidden="true"><?php foreach ($rack['cells'] as [$fill, $isLow]): ?><i<?php echo $isLow ? ' class="low"' : ''; ?> style="--full: <?php echo $fill; ?>%"></i><?php endforeach; ?></span><?php endif; ?>
              </a>
            </li>
          <?php endforeach; ?>
        </ul>
        <?php if ($rackCount > count($racks)): ?><p class="after"><a href="warehouseMap.php">See all <?php echo $rackCount; ?> racks</a></p><?php endif; ?>
      <?php elseif (can('map')): ?>
        <p class="muted">Draw your racks and you'll see here how full they are.</p><p class="after"><a href="editMap.php">Draw your racks</a></p>
      <?php else: ?>
        <p class="muted">Nobody has drawn the racks yet.</p>
      <?php endif; ?>
    </section>
  </div>

  <?php if ($totals['products']): ?>
  <dl class="figures">
    <?php foreach ($figures as [$name, $value, $href]): ?>
      <div><dt><?php echo $name; ?></dt><dd><?php echo $href ? '<a href="' . $href . '">' . $value . '</a>' : $value; ?></dd></div>
    <?php endforeach; ?>
  </dl>

  <div class="two">
    <section>
      <h2>Where the value is</h2>
      <?php if ($categories): ?>
        <div class="value-bar" aria-hidden="true"><?php foreach ($categories as $n => $category): ?><i style="flex: <?php echo $category['share']; ?> 1 0; background: <?php echo $tones[$n]; ?>"></i><?php endforeach; ?></div>
        <ul class="shares">
          <?php foreach ($categories as $n => $category): ?>
            <li><i style="background: <?php echo $tones[$n]; ?>"></i><span><?php echo own($category['name']); ?></span><span class="muted">$<?php echo number_format($category['value']); ?></span><b><?php echo $category['share'] > 0 && $category['share'] < 1 ? '&lt;1' : round($category['share']); ?>%</b></li>
          <?php endforeach; ?>
        </ul>
      <?php else: ?><p class="muted">Give your items a price and you'll see it here.</p><?php endif; ?>
    </section>
    <section>
      <div class="heading"><h2>Latest changes</h2><?php if (can('reports') && $changes): ?><a href="inventoryReport.php">See them all</a><?php endif; ?></div>
      <?php if ($changes): ?>
        <ul class="changes">
          <?php foreach ($changes as $change): ?>
            <li><b><?php echo $h($change['label']); ?></b><div><?php echo $h($change['text']); ?><span class="muted"><?php echo own($change['by']), ', ', $change['when']; ?></span></div></li>
          <?php endforeach; ?>
        </ul>
      <?php else: ?><p class="muted">Changes to your stock will show here.</p><?php endif; ?>
    </section>
  </div>
  <?php endif; ?>
</main>
<?php include 'includes/flash.php'; echo $scripts3d; ?>
</body>
</html>
