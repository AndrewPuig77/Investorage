<?php
// backup.php - download everything in the warehouse as one file, or put such a file back. For admins.
require_once __DIR__ . '/includes/bootstrap.php';
include 'includes/connection.php';
include 'includes/indexElements.php';
include 'includes/backup.php';

if (!isset($_SESSION["userID"], $_SESSION["GroupID"])) {
    header("Location: logIn.php");
    exit();
}
$stmt = $conn->prepare("SELECT BackupAt, DATEDIFF(NOW(), BackupAt) AS days FROM WarehouseGroups WHERE GroupID = ?");
$stmt->bind_param("i", $_SESSION["GroupID"]);
$stmt->execute();
$last = $stmt->get_result()->fetch_assoc();
$conn->close();
$isDemo = !empty($_SESSION['isDemoAccount']);
$most   = min(settingBytes('upload_max_filesize'), settingBytes('post_max_size'));
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <?php echo $head; ?>
  <title>Backups | Investorage</title>
  <link rel="stylesheet" href="<?php echo asset('css/team.css'); ?>">
</head>
<body class="new">
<?php echo $navActive; ?>
<main class="page">
  <header class="page-header"><div class="titles"><a class="back-link" href="account.php"><i class="fas fa-arrow-left" aria-hidden="true"></i> Account</a><h1>Backups</h1></div></header>
  <div class="account">
    <form class="panel panel-pad" action="actions/saveBackup.php" method="post">
      <h2>Download a backup</h2><?php echo csrfField(); ?>
      <p>One file with your stock, map, batches, orders, suppliers, customers, counts and activity log. Accounts and passwords aren't in it.</p>
      <p class="muted"><?php echo $last['BackupAt'] === null ? 'You haven\'t downloaded one yet.' : 'The last one was ' . match (true) { $last['days'] < 1 => 'today', (int) $last['days'] === 1 => 'yesterday', default => number_format($last['days']) . ' days ago' } . '.'; ?> Keep it somewhere safe and private, away from this website.</p>
      <button class="btn btn-primary" name="do" value="download">Download</button>
    </form>
    <form class="panel panel-pad" action="actions/saveBackup.php" method="post" enctype="multipart/form-data" id="restore" data-most="<?php echo $most; ?>">
      <h2>Put a backup back</h2><?php echo csrfField(); ?>
      <p>This replaces everything in the warehouse with what is in the file. Your team stays as it is. Download a backup of today first, in case you want to go back.</p>
      <div><label class="form-label" for="file">Backup file</label><input class="form-control" type="file" id="file" name="file" accept=".gz,.investorage" required></div>
      <?php if (!$isDemo): ?><div><label class="form-label" for="current">Your password</label><input class="form-control" type="password" id="current" name="current" required autocomplete="current-password"></div><?php endif; ?>
      <label class="agree"><input type="checkbox" name="agree" value="1" required> Replace everything in this warehouse</label>
      <p class="field-error" id="restoreError" role="alert" hidden></p>
      <button class="btn-danger-soft" name="do" value="restore">Put it back</button>
    </form>
  </div>
</main>
<?php include 'includes/flash.php'; ?>
<script>
document.getElementById('restore').addEventListener('submit', function (e) {
  const file = this.elements.file.files[0], error = document.getElementById('restoreError'), most = +this.dataset.most;
  error.hidden = !file || file.size < most;
  if (!error.hidden) { e.preventDefault(); error.textContent = 'This file is bigger than the ' + Math.floor(most / 1048576) + ' MB the website accepts. Ask whoever runs the website to raise that.'; return; }
  const button = this.querySelector('[value=restore]'); setTimeout(() => { button.disabled = true; button.textContent = 'Putting it back'; });
});
window.addEventListener('pageshow', () => { const b = document.querySelector('#restore [value=restore]'); b.disabled = false; b.textContent = 'Put it back'; });
</script>
</body>
</html>
