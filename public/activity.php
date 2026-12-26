<?php
// activity.php - who did what: people, orders, contacts, the map and backups. Changes to stock are under Reports.
require_once __DIR__ . '/includes/bootstrap.php';
include 'includes/connection.php';
include 'includes/indexElements.php';
include 'includes/pager.php';

if (!isset($_SESSION["userID"], $_SESSION["GroupID"])) {
    header("Location: logIn.php");
    exit();
}
$GroupID = (int) $_SESSION["GroupID"];
$kind = is_string($_GET['kind'] ?? null) && isset(ACTIVITY_KINDS[$_GET['kind']]) ? $_GET['kind'] : '';
$who  = is_string($_GET['who'] ?? null) ? (int) $_GET['who'] : 0;
const EACH = 50;

$where  = 'GroupID = ?' . ($kind ? ' AND Kind = ?' : '') . ($who ? ' AND UserID = ?' : '');
$types  = 'i' . ($kind ? 's' : '') . ($who ? 'i' : '');
$values = [$GroupID, ...($kind ? [$kind] : []), ...($who ? [$who] : [])];
$rows = function ($sql, $types, ...$values) use ($conn) {
    $stmt = $conn->prepare($sql);
    $stmt->bind_param($types, ...$values);
    $stmt->execute();
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
};
$total = (int) $rows("SELECT COUNT(*) AS n FROM Activity WHERE $where", $types, ...$values)[0]['n'];
$pages = max(1, (int) ceil($total / EACH));
$page  = max(1, min($pages, is_string($_GET['page'] ?? null) ? (int) $_GET['page'] : 1));
$list  = $rows("SELECT UserName, Kind, What, CreatedAt FROM Activity WHERE $where ORDER BY ActivityID DESC LIMIT " . EACH . " OFFSET " . ($page - 1) * EACH, $types, ...$values);
$people = $rows("SELECT UserID, userName FROM RoleAccess WHERE GroupID = ? ORDER BY userName LIMIT 500", "i", $GroupID);
$conn->close();
$h = fn($text) => htmlspecialchars((string) $text);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <?php echo $head; ?>
  <title>Activity | Investorage</title>
  <link rel="stylesheet" href="<?php echo asset('css/team.css'); ?>">
</head>
<body class="new">
<?php echo $navActive; ?>
<main class="page">
  <header class="page-header"><div class="titles">
    <a class="back-link" href="account.php"><i class="fas fa-arrow-left" aria-hidden="true"></i> Account</a>
    <h1>Activity</h1>
  </div></header>
  <p class="muted">Who changed people, orders, contacts, the map and backups. Changes to stock are under <a href="inventoryReport.php">Reports</a>.</p>
  <form class="filters" method="get">
    <label>About <select class="form-select" name="kind" onchange="this.form.submit()"><option value="">Everything</option><?php foreach (ACTIVITY_KINDS as $key => $name): ?><option value="<?php echo $key; ?>"<?php echo $key === $kind ? ' selected' : ''; ?>><?php echo $name; ?></option><?php endforeach; ?></select></label>
    <label>By <select class="form-select" name="who" onchange="this.form.submit()"><option value="0">Everyone</option><?php foreach ($people as $p): ?><option value="<?php echo (int) $p['UserID']; ?>"<?php echo (int) $p['UserID'] === $who ? ' selected' : ''; ?>><?php echo $h($p['userName']); ?></option><?php endforeach; ?></select></label>
    <noscript><button class="btn btn-secondary">Show</button></noscript>
  </form>
  <?php if (!$list): ?>
  <div class="sheet empty-state"><h2>Nothing here yet</h2><p><?php echo $kind || $who ? 'Nothing matches that. Show everything instead.' : 'What your team does will show up here.'; ?></p><?php if ($kind || $who): ?><a class="btn" href="activity.php">Show everything</a><?php endif; ?></div>
  <?php else: ?>
  <ul class="sheet did">
    <?php foreach ($list as $row): ?><li><b><?php echo $h($row['UserName']); ?></b><span><?php echo $h($row['What']); ?></span><time class="muted"><?php echo date('M j, Y, H:i', strtotime($row['CreatedAt'])); ?></time></li><?php endforeach; ?>
  </ul>
  <?php echo pager($page, $pages, fn($n) => 'activity.php?' . http_build_query(array_filter(['kind' => $kind, 'who' => $who, 'page' => $n]))); ?>
  <?php endif; ?>
</main>
<?php include 'includes/flash.php'; ?>
</body>
</html>
