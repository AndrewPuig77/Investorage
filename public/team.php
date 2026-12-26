<?php
// team.php - admins decide who is on the team and what each person can do. actions/saveTeam.php saves it.
require_once __DIR__ . '/includes/bootstrap.php';
include 'includes/connection.php';
include 'includes/indexElements.php';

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
$group  = $rows("SELECT GroupName, JoinRole FROM WarehouseGroups WHERE GroupID = ?")[0];
$people = $rows("SELECT UserID, userName, email, Role, entryDate FROM RoleAccess WHERE GroupID = ? ORDER BY userName, UserID");
$conn->close();
$gone   = array_filter($people, fn($p) => $p['Role'] === 'Removed');
$asking = array_filter($people, fn($p) => $p['Role'] === 'Waiting');
$people = array_filter($people, fn($p) => !in_array($p['Role'], ['Removed', 'Waiting'], true));
$new    = $_SESSION['newPassword'] ?? null;   // shown once
unset($_SESSION['newPassword']);
$h      = fn($text) => htmlspecialchars((string) $text);
$roles  = fn($current) => implode('', array_map(fn($role) => '<option' . ($role === $current ? ' selected' : '') . ">$role</option>", array_keys(ROLES)));
$link   = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https' ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? '') . rtrim(dirname($_SERVER['PHP_SELF']), '/\\') . '/logInSignUp.php?' . http_build_query(['join' => $group['GroupName']]);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <?php echo $head; ?>
  <title>Team | Investorage</title>
  <link rel="stylesheet" href="<?php echo asset('css/team.css'); ?>">
</head>
<body class="new">
<?php echo $navActive; ?>
<main class="page">
  <header class="page-header"><div class="titles">
    <a class="back-link" href="account.php"><i class="fas fa-arrow-left" aria-hidden="true"></i> Account</a>
    <h1>Team</h1>
  </div><a class="btn btn-secondary" href="activity.php">Who did what</a></header>

  <?php if ($new): ?>
  <div class="alert alert-success" role="status">The new password for <?php echo own($new['name']); ?> is <b class="secret"><?php echo $h($new['password']); ?></b>. Pass it on now, because it won't be shown again. They can change it under Account.</div>
  <?php endif; ?>

  <div class="team-page">
    <div class="team-main">
      <?php if ($asking): ?>
      <section class="joining" aria-labelledby="askingTitle"><h2 id="askingTitle"><?php echo count($asking) === 1 ? 'Someone wants to join' : count($asking) . ' people want to join'; ?></h2>
        <ul class="sheet people"><?php foreach ($asking as $p): ?>
          <li><div><h3><?php echo own($p['userName']); ?></h3><p class="muted"><?php echo $h($p['email']); ?></p></div>
            <form action="actions/saveTeam.php" method="post"><?php echo csrfField(); ?><input type="hidden" name="person" value="<?php echo (int) $p['UserID']; ?>">
              <select class="form-select" name="role" aria-label="Role of <?php echo own($p['userName']); ?>"><?php echo $roles($group['JoinRole']); ?></select><button class="btn-row primary" name="do" value="letIn">Let in<span class="visually-hidden"> <?php echo own($p['userName']); ?></span></button></form>
            <form action="actions/saveTeam.php" method="post" data-confirm="Turn <?php echo own($p['userName']); ?> away? Their account is deleted."><?php echo csrfField(); ?><input type="hidden" name="person" value="<?php echo (int) $p['UserID']; ?>"><button class="btn-row" name="do" value="turnAway">Turn away<span class="visually-hidden"> <?php echo own($p['userName']); ?></span></button></form></li>
        <?php endforeach; ?></ul></section>
      <?php endif; ?>
      <ul class="sheet people">
        <?php foreach ($people as $p): $id = (int) $p['UserID']; $me = $id === (int) $_SESSION['userID']; ?>
        <li>
          <div><h2><?php echo own($p['userName']); ?><?php echo $me ? ' <span class="muted">(you)</span>' : ''; ?></h2><p class="muted"><?php echo $h($p['email']); ?></p></div>
          <form action="actions/saveTeam.php" method="post"><?php echo csrfField(); ?><input type="hidden" name="person" value="<?php echo $id; ?>">
            <select class="form-select" name="role" aria-label="Role of <?php echo own($p['userName']); ?>"><?php echo $roles($p['Role']); ?></select><button class="btn-row" name="do" value="role">Save<span class="visually-hidden"> the role of <?php echo own($p['userName']); ?></span></button></form>
          <?php if ($me): ?><a class="btn-row" href="account.php">Account</a><?php else: ?>
          <div class="dropdown"><button type="button" class="btn-row dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false">More<span class="visually-hidden"> for <?php echo own($p['userName']); ?></span></button>
            <ul class="dropdown-menu dropdown-menu-end">
              <li><form action="actions/saveTeam.php" method="post" data-confirm="Give <?php echo own($p['userName']); ?> a new password? The old one stops working."><?php echo csrfField(); ?><input type="hidden" name="person" value="<?php echo $id; ?>"><button class="dropdown-item" name="do" value="password">Forgot their password</button></form></li>
              <li><form action="actions/saveTeam.php" method="post" data-confirm="Remove <?php echo own($p['userName']); ?>? They can't log in any more. What they did stays."><?php echo csrfField(); ?><input type="hidden" name="person" value="<?php echo $id; ?>"><button class="dropdown-item danger" name="do" value="remove">Remove from the team</button></form></li>
            </ul></div><?php endif; ?>
        </li>
        <?php endforeach; ?>
      </ul>
      <?php if ($gone): ?>
      <details><summary>Removed (<?php echo count($gone); ?>)</summary>
        <ul class="sheet people"><?php foreach ($gone as $p): ?>
          <li><div><h2><?php echo own($p['userName']); ?></h2><p class="muted"><?php echo $h($p['email']); ?></p></div>
            <form action="actions/saveTeam.php" method="post"><?php echo csrfField(); ?><input type="hidden" name="person" value="<?php echo (int) $p['UserID']; ?>"><button class="btn-row" name="do" value="restore">Let them back in<span class="visually-hidden">, <?php echo own($p['userName']); ?></span></button></form></li>
        <?php endforeach; ?></ul></details>
      <?php endif; ?>
      <section class="role-list" aria-labelledby="rolesTitle">
        <h2 id="rolesTitle">What each role can do</h2>
        <dl><?php foreach (ROLES as $role => $text): ?><div><dt><?php echo $role; ?></dt><dd><?php echo $text; ?></dd></div><?php endforeach; ?></dl>
      </section>
    </div>

    <aside class="panel panel-pad team-side" aria-labelledby="addTitle">
      <h2 id="addTitle">Add someone</h2>
      <p>Send them this link and the warehouse password. They make their own account, and you let them in here.</p>
      <div class="copy"><input class="form-control" id="link" readonly aria-label="Link to join" value="<?php echo $h($link); ?>"><button type="button" class="btn btn-secondary" id="copy">Copy</button></div>
      <form action="actions/saveTeam.php" method="post"><?php echo csrfField(); ?>
        <label class="form-label" for="joinRole">Someone new starts as</label>
        <div class="copy"><select class="form-select" id="joinRole" name="role"><?php echo $roles($group['JoinRole']); ?></select><button class="btn btn-secondary" name="do" value="joinRole">Save</button></div></form>
      <form action="actions/saveTeam.php" method="post"><?php echo csrfField(); ?>
        <label class="form-label" for="groupPassword">New warehouse password</label>
        <div class="copy"><input class="form-control" id="groupPassword" name="password" type="text" minlength="8" maxlength="72" required autocomplete="off" aria-describedby="groupHint"><button class="btn btn-secondary" name="do" value="groupPassword">Change</button></div>
        <p class="field-hint" id="groupHint">Only for joining. The people already here don't need it.</p></form>
    </aside>
  </div>
</main>
<?php include 'includes/flash.php'; ?>
<script>
  document.addEventListener('submit', e => { if (e.target.dataset.confirm && !window.confirm(e.target.dataset.confirm)) e.preventDefault(); });
  document.getElementById('copy').addEventListener('click', async e => {
    const link = document.getElementById('link'); link.select();
    try { await navigator.clipboard.writeText(link.value); } catch (err) { document.execCommand('copy'); }
    e.target.textContent = 'Copied'; setTimeout(() => { e.target.textContent = 'Copy'; }, 2000);
  });
</script>
</body>
</html>
