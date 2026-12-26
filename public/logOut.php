<?php

require_once __DIR__ . '/includes/bootstrap.php';

// Check if this is a demo account before destroying session
$isDemoAccount = isset($_SESSION['isDemoAccount']) && $_SESSION['isDemoAccount'];
$userId = $_SESSION['userID'] ?? null;
$groupId = $_SESSION['GroupID'] ?? null;

// If it's a demo account, clean it up
if ($isDemoAccount && $userId && $groupId) {
    include 'includes/connection.php';
    include 'includes/demo.php';
    deleteDemo($conn, (int) $groupId);
    $conn->close();
}

/// Destroy session, including the browser's session cookie
session_unset();
session_destroy();
$cookie = session_get_cookie_params();
setcookie(session_name(), '', [
    'expires'  => time() - 3600,
    'path'     => $cookie['path'],
    'secure'   => $cookie['secure'],
    'httponly' => $cookie['httponly'],
    'samesite' => $cookie['samesite'] ?: 'Lax',
]);

// A new, empty session, so the forms on this page work
session_start();
session_regenerate_id(true);
$_SESSION['csrf_token'] = bin2hex(random_bytes(32));

include 'includes/indexElements.php';
echo $license;
?>
<html lang="en">
<head>
  <?php echo $head; ?>
  <title>Signed out | Investorage</title>
</head>
<body class="new">
<div class="auth">
  <div class="auth-side">
    <header><?php echo $brand('index.php'), $otherLanguage; ?></header>
    <main class="auth-box">
      <h1>You're signed out</h1>
      <p><?php echo $isDemoAccount ? 'The demo warehouse and everything in it has been deleted. Start a fresh one any time.' : 'See you next time.'; ?></p>
      <a href="logIn.php" class="btn btn-primary btn-lg" style="margin-top: 24px">Log in again</a>
      <?php if ($isDemoAccount): ?><a href="actions/createDemoAccount.php" class="btn btn-secondary">Start a new demo</a><?php endif; ?>
      <a href="index.php" class="btn btn-secondary">Home page</a>
    </main>
  </div>
  <div class="auth-art" aria-hidden="true"><div><canvas class="detail" data-object="box"></canvas></div></div>
</div>
<?php echo $scripts3d; ?>
</body>
</html>
