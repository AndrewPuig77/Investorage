<?php
// logIn.php
require_once __DIR__ . '/includes/bootstrap.php';
include 'includes/connection.php';
include 'includes/indexElements.php';

// Already signed in: go straight to the dashboard
if (isset($_SESSION["userID"], $_SESSION["GroupID"])) {
    header("Location: activeHome.php");
    exit();
}

$email = "";
$password = "";
$emailError = "";
$passwordError = "";
$notice = $_SESSION["signedOut"] ?? "";   // why access.php signed them out
unset($_SESSION["signedOut"]);

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    if (empty($_POST["email"])) {
        $emailError = "Email is required.";
    } else {
        $email = trim($_POST["email"]);
    }
    if (empty($_POST["password"])) {
        $passwordError = "Password is required.";
    } else {
        $password = $_POST["password"];
    }
    if (empty($emailError) && empty($passwordError)) {
        $sql = "SELECT * FROM RoleAccess WHERE email = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $results = $stmt->get_result();
        $detail = ($results && $results->num_rows == 1) ? $results->fetch_assoc() : null;
        // Passwords are stored as password_hash() hashes
        if ($detail && $detail["Role"] === "Removed" && password_verify($password, $detail["password"])) {
            $passwordError = "You are no longer on this team. Ask an admin if that is a mistake.";
        } elseif ($detail && password_verify($password, $detail["password"])) {
            // New session ID on sign-in, so an ID planted before login is useless
            session_regenerate_id(true);
            unset($_SESSION["mark"], $_SESSION["isDemoAccount"]);
            $_SESSION["email"]    = $detail["email"];
            $_SESSION["userName"] = $detail["userName"];
            $_SESSION["userID"]   = $detail["UserID"];
            $_SESSION["Role"]     = $detail["Role"];
            $_SESSION["GroupID"]  = $detail["GroupID"]; // Set warehouse group ID from RoleAccess
            header("Location: activeHome.php");
            exit();
        } else {
            $passwordError = "Incorrect email or password.";
        }
        $stmt->close();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <?php echo $head; ?>
  <title>Log in | Investorage</title>
</head>
<body class="new">
<div class="auth">
  <div class="auth-side">
    <header><?php echo $brand('index.php'); ?></header>
    <main class="auth-box">
      <h1>Log in</h1>
      <?php if ($emailError || $passwordError): ?><div class="alert alert-danger" role="alert"><?php echo htmlspecialchars($emailError ?: $passwordError); ?></div><?php endif; ?>
      <?php if ($notice !== '' && !$emailError && !$passwordError): ?><div class="alert" role="status"><?php echo htmlspecialchars($notice); ?></div><?php endif; ?>
      <form action="logIn.php" method="post">
        <?php echo csrfField(); ?>
        <div>
          <label class="form-label" for="email">Email</label>
          <input type="email" class="form-control" id="email" name="email" autocomplete="email" required value="<?php echo htmlspecialchars($email); ?>" <?php echo $email === '' ? 'autofocus' : ''; ?>>
        </div>
        <div>
          <label class="form-label" for="password">Password</label>
          <input type="password" class="form-control" id="password" name="password" autocomplete="current-password" required <?php echo $email !== '' ? 'autofocus' : ''; ?>>
        </div>
        <button type="submit" class="btn btn-primary btn-lg">Log in</button>
      </form>
      <a href="actions/createDemoAccount.php" class="btn btn-secondary">Try the demo, no sign-up</a>
      <p><a href="forgot.php">Forgot your password?</a></p>
      <p>New here? <a href="logInSignUp.php">Create an account</a></p>
    </main>
  </div>
  <div class="auth-art" aria-hidden="true"><div><canvas class="detail" data-object="box"></canvas></div></div>
</div>
<?php echo $scripts3d; ?>
</body>
</html>
