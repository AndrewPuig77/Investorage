<?php
// twoStep.php - the second step of logging in: the code from the authenticator app
require_once __DIR__ . '/includes/bootstrap.php';
include 'includes/connection.php';
include 'includes/indexElements.php';
include 'includes/tries.php';
include 'includes/signin.php';

$half = $_SESSION['halfway'] ?? null;   // logIn.php: the password was right
if (!$half || $half['until'] < time()) {
    unset($_SESSION['halfway']);
    header("Location: logIn.php");
    exit();
}
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($wait = waitForPassword($conn, 'code', $half['id'])) {
        $error = waitText($wait);
    } else {
        $stmt = $conn->prepare("SELECT * FROM RoleAccess WHERE UserID = ?");
        $stmt->bind_param("i", $half['id']);
        $stmt->execute();
        $person = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$person || $person['Role'] === 'Removed' || $person['TotpSecret'] === null || passwordMark($person['password']) !== $half['mark']) {
            unset($_SESSION['halfway']);
            header("Location: logIn.php");
            exit();
        }
        $step = totpStep($person['TotpSecret'], is_string($_POST['code'] ?? null) ? $_POST['code'] : '', (int) $person['TotpStep']);
        if ($step !== null) {
            // In one step, so two people can't use the same code at once
            $stmt = $conn->prepare("UPDATE RoleAccess SET TotpStep = ? WHERE UserID = ? AND TotpStep < ?");
            $stmt->bind_param("iii", $step, $half['id'], $step);
            $stmt->execute();
            if ($stmt->affected_rows === 1) {
                forgetTry($conn);
                signIn($person);
                header("Location: " . homePage());
                exit();
            }
        }
        $error = 'That code is not right, or it was already used. Wait for the next one and try again.';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <?php echo $head; ?>
  <title>Enter your code | Investorage</title>
</head>
<body class="new">
<div class="auth">
  <div class="auth-side">
    <header><?php echo $brand('index.php'), $otherLanguage; ?></header>
    <main class="auth-box">
      <h1>Enter your code</h1>
      <p>Open the authenticator app on your phone and type the 6 digits for Investorage.</p>
      <?php if ($error): ?><div class="alert alert-danger" role="alert"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>
      <form action="twoStep.php" method="post">
        <?php echo csrfField(); ?>
        <div><label class="form-label" for="code">Code</label><input class="form-control" id="code" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="10" required autofocus></div>
        <button type="submit" class="btn btn-primary btn-lg">Log in</button>
      </form>
      <p>Lost your phone? <a href="forgot.php">Use your recovery code</a>, or ask an admin for a new password. Both turn this step off.</p>
      <p><a href="logIn.php">Back to log in</a></p>
    </main>
  </div>
  <div class="auth-art" aria-hidden="true"><div><canvas class="detail" data-object="box"></canvas></div></div>
</div>
<?php echo $scripts3d; ?>
</body>
</html>
