<?php
// account.php - your own name, email and password. actions/saveAccount.php saves them.
require_once __DIR__ . '/includes/bootstrap.php';
include 'includes/connection.php';
include 'includes/indexElements.php';

if (!isset($_SESSION["userID"], $_SESSION["GroupID"])) {
    header("Location: logIn.php");
    exit();
}
$stmt = $conn->prepare("SELECT r.RecoveryHash IS NOT NULL AS HasCode, r.FirstName, r.LastName, r.email, r.Role, g.GroupName FROM RoleAccess r INNER JOIN WarehouseGroups g ON g.GroupID = r.GroupID WHERE r.UserID = ?");
$stmt->bind_param("i", $_SESSION["userID"]);
$stmt->execute();
$me = $stmt->get_result()->fetch_assoc();
$conn->close();
$code = $_SESSION['newRecovery'] ?? null;   // shown once
unset($_SESSION['newRecovery']);
$h = fn($text) => htmlspecialchars((string) $text);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <?php echo $head; ?>
  <title>Account | Investorage</title>
  <link rel="stylesheet" href="<?php echo asset('css/team.css'); ?>">
</head>
<body class="new">
<?php echo $navActive; ?>
<main class="page">
  <header class="page-header"><h1 class="titles">Account</h1>
    <?php if (can('team')): ?><a class="btn btn-secondary" href="team.php">Team</a>
    <a class="btn btn-secondary" href="backup.php">Backups</a><?php endif; ?>
    <a class="btn btn-secondary" href="logOut.php">Sign out</a></header>
  <p>You're <b><?php echo $h($me['Role']); ?></b> in <b><?php echo $h($me['GroupName']); ?></b>. <?php echo $h(ROLES[$me['Role']] ?? ''); ?></p>
  <?php if ($code): ?><div class="alert alert-success" role="status">Your recovery code is <b class="secret"><?php echo $h($code); ?></b>. Write it down or keep it in your password manager now, because it won't be shown again. It works once, under <b>Forgot your password?</b> on the log in page.</div><?php endif; ?>
  <div class="account">
    <form class="panel panel-pad" action="actions/saveAccount.php" method="post">
      <h2>Your name</h2><?php echo csrfField(); ?>
      <div><label class="form-label" for="first">First name</label><input class="form-control" id="first" name="first" maxlength="100" required autocomplete="given-name" value="<?php echo $h($me['FirstName']); ?>"></div>
      <div><label class="form-label" for="last">Last name</label><input class="form-control" id="last" name="last" maxlength="100" required autocomplete="family-name" value="<?php echo $h($me['LastName']); ?>"></div>
      <button class="btn btn-primary" name="do" value="name">Save</button>
    </form>
    <form class="panel panel-pad" action="actions/saveAccount.php" method="post">
      <h2>Your email</h2><?php echo csrfField(); ?>
      <div><label class="form-label" for="email">Email to log in with</label><input class="form-control" type="email" id="email" name="email" maxlength="255" required autocomplete="email" value="<?php echo $h($me['email']); ?>"></div>
      <div><label class="form-label" for="emailPassword">Your password</label><input class="form-control" type="password" id="emailPassword" name="current" required autocomplete="current-password"></div>
      <button class="btn btn-primary" name="do" value="email">Save</button>
    </form>
    <form class="panel panel-pad" action="actions/saveAccount.php" method="post">
      <h2>Your password</h2><?php echo csrfField(); ?>
      <div><label class="form-label" for="current">The one you have now</label><input class="form-control" type="password" id="current" name="current" required autocomplete="current-password"></div>
      <div><label class="form-label" for="new">New password</label><input class="form-control" type="password" id="new" name="new" minlength="8" maxlength="72" required autocomplete="new-password" aria-describedby="newHint"><p class="field-hint" id="newHint">At least 8 characters.</p></div>
      <div><label class="form-label" for="again">New password again</label><input class="form-control" type="password" id="again" name="again" minlength="8" maxlength="72" required autocomplete="new-password"></div>
      <button class="btn btn-primary" name="do" value="password">Change it</button>
    </form>
    <?php if (empty($_SESSION['isDemoAccount'])): ?>
    <form class="panel panel-pad" action="actions/saveAccount.php" method="post" id="recovery">
      <h2>If you forget your password</h2><?php echo csrfField(); ?>
      <p><?php echo $me['HasCode'] ? 'You have a recovery code. A new one replaces it.' : 'Make a recovery code and keep it somewhere safe. With it you can choose a new password without help.'; ?></p>
      <div><label class="form-label" for="recoveryPassword">Your password</label><input class="form-control" type="password" id="recoveryPassword" name="current" required autocomplete="current-password"></div>
      <button class="btn btn-primary" name="do" value="recovery"><?php echo $me['HasCode'] ? 'Make a new code' : 'Make a code'; ?></button>
    </form>
    <?php endif; ?>
  </div>
</main>
<?php include 'includes/flash.php'; ?>
</body>
</html>
