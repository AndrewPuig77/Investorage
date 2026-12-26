<?php
// waiting.php - for someone who joined and whom no admin has let in yet. access.php keeps them here.
require_once __DIR__ . '/includes/bootstrap.php';
include 'includes/connection.php';
include 'includes/indexElements.php';

if (!isset($_SESSION["userID"], $_SESSION["GroupID"])) {
    header("Location: logIn.php");
    exit();
}
if ($_SESSION['Role'] !== 'Waiting') {
    header("Location: activeHome.php?welcome=1");
    exit();
}
$stmt = $conn->prepare("SELECT GroupName FROM WarehouseGroups WHERE GroupID = ?");
$stmt->bind_param("i", $_SESSION["GroupID"]);
$stmt->execute();
$group = $stmt->get_result()->fetch_assoc()['GroupName'];
$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <?php echo $head; ?>
  <title>Waiting for an admin | Investorage</title>
  <meta http-equiv="refresh" content="20">
</head>
<body class="new">
<div class="auth">
  <div class="auth-side">
    <header><?php echo $brand('index.php'), $otherLanguage; ?></header>
    <main class="auth-box">
      <h1>Waiting for an admin</h1>
      <p>Your account is ready. An admin of <b><?php echo htmlspecialchars($group); ?></b> still has to let you in. They see your name on their dashboard.</p>
      <p>This page opens the warehouse by itself once they do. You can also close it and log in later.</p>
      <a class="btn btn-secondary" href="waiting.php">Check now</a>
      <a class="btn btn-secondary" href="logOut.php">Sign out</a>
    </main>
  </div>
  <div class="auth-art" aria-hidden="true"><div><canvas class="detail" data-object="box"></canvas></div></div>
</div>
<?php echo $scripts3d; ?>
</body>
</html>
