<?php
// forgot.php - a new password with the recovery code someone saved from their account page
require_once __DIR__ . '/includes/bootstrap.php';
include 'includes/connection.php';
include 'includes/indexElements.php';
include 'includes/tries.php';

if (isset($_SESSION["userID"], $_SESSION["GroupID"])) {
    header("Location: account.php");
    exit();
}
$text  = fn($key) => is_string($_POST[$key] ?? null) && mb_check_encoding($_POST[$key], 'UTF-8') ? $_POST[$key] : '';
$email = trim($text('email'));
$error = '';
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $new  = $text('new');
    $code = recoveryHash($text('code'));
    if ($email === '' || $code === '') {
        $error = 'Enter your email and your recovery code.';
    } elseif ($problem = passwordProblem($new)) {
        $error = "The new password $problem";
    } elseif ($new !== $text('again')) {
        $error = 'The new passwords are not the same.';
    } elseif ($wait = waitForPassword($conn, 'recovery', $email)) {
        $error = waitText($wait);
    } else {
        // In one step, so a code can't be used twice
        $hash = password_hash($new, PASSWORD_DEFAULT);
        $stmt = $conn->prepare("UPDATE RoleAccess SET password = ?, RecoveryHash = NULL, TotpSecret = NULL WHERE email = ? AND RecoveryHash = ?");
        $stmt->bind_param("sss", $hash, $email, $code);
        $stmt->execute();
        if ($stmt->affected_rows === 1) {
            forgetTry($conn);
            $stmt = $conn->prepare("SELECT UserID, userName, GroupID FROM RoleAccess WHERE email = ? AND password = ?");
            $stmt->bind_param("ss", $email, $hash);
            $stmt->execute();
            note($conn, 'people', 'Chose a new password with their recovery code', $stmt->get_result()->fetch_assoc());
            session_regenerate_id(true);
            $_SESSION['signedOut'] = 'Your password is changed. Log in with the new one, then make a new recovery code under Account.';
            header("Location: logIn.php");
            exit();
        }
        $error = 'That email and recovery code don\'t belong together. A code works once.';
    }
}
$h = fn($text) => htmlspecialchars((string) $text);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <?php echo $head; ?>
  <title>Forgot your password | Investorage</title>
</head>
<body class="new">
<div class="auth">
  <div class="auth-side">
    <header><?php echo $brand('index.php'), $otherLanguage; ?></header>
    <main class="auth-box">
      <h1>Forgot your password?</h1>
      <p><b>Ask an admin on your team.</b> They can give you a new one under Account, Team.</p>
      <p>Or use the recovery code you saved from your account page.</p>
      <?php if ($error): ?><div class="alert alert-danger" role="alert"><?php echo $h($error); ?></div><?php endif; ?>
      <form action="forgot.php" method="post">
        <?php echo csrfField(); ?>
        <div><label class="form-label" for="email">Email</label><input type="email" class="form-control" id="email" name="email" autocomplete="email" required value="<?php echo $h($email); ?>"></div>
        <div><label class="form-label" for="code">Recovery code</label><input class="form-control" id="code" name="code" autocomplete="off" autocapitalize="characters" spellcheck="false" maxlength="60" required placeholder="XXXX-XXXX-XXXX-XXXX-XXXX" value="<?php echo $h($text('code')); ?>"></div>
        <div><label class="form-label" for="new">New password</label><input type="password" class="form-control" id="new" name="new" minlength="8" maxlength="72" autocomplete="new-password" required aria-describedby="newHint"><p class="field-hint" id="newHint">At least 8 characters.</p></div>
        <div><label class="form-label" for="again">New password again</label><input type="password" class="form-control" id="again" name="again" minlength="8" maxlength="72" autocomplete="new-password" required></div>
        <button type="submit" class="btn btn-primary btn-lg">Change my password</button>
      </form>
      <p><a href="logIn.php">Back to log in</a></p>
    </main>
  </div>
  <div class="auth-art" aria-hidden="true"><div><canvas class="detail" data-object="box"></canvas></div></div>
</div>
<?php echo $scripts3d; ?>
</body>
</html>
