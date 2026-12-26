<?php
// logIn.php
require_once __DIR__ . '/includes/bootstrap.php';
include 'includes/connection.php';
include 'includes/indexElements.php';
include 'includes/tries.php';
include 'includes/signin.php';

// Already signed in: go straight to the dashboard
if (isset($_SESSION["userID"], $_SESSION["GroupID"])) {
    header("Location: " . homePage());
    exit();
}

$email = "";
$password = "";
$emailError = "";
$passwordError = "";
$notice = $_SESSION["signedOut"] ?? "";   // why access.php signed them out
unset($_SESSION["signedOut"]);
if (is_string($_GET["busy"] ?? null) && (int) $_GET["busy"] > 0) {
    $notice = "A lot of demos were started just now. Try again in " . min(60, (int) $_GET["busy"]) . " minutes, or create an account.";
}

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    if (empty($_POST["email"]) || !is_string($_POST["email"])) {
        $emailError = "Email is required.";
    } else {
        $email = trim($_POST["email"]);
    }
    if (empty($_POST["password"]) || !is_string($_POST["password"])) {
        $passwordError = "Password is required.";
    } else {
        $password = $_POST["password"];
    }
    if (empty($emailError) && empty($passwordError) && ($wait = waitForPassword($conn, 'login', $email))) {
        $passwordError = waitText($wait);
    }
    if (empty($emailError) && empty($passwordError)) {
        $sql = "SELECT * FROM RoleAccess WHERE email = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $results = $stmt->get_result();
        $detail = ($results && $results->num_rows == 1) ? $results->fetch_assoc() : null;
        // Passwords are stored as password_hash() hashes. Without an account it takes just as long, so nobody can tell.
        $right = password_verify($password, $detail["password"] ?? '$2y$10$m.j.MnNIFNe4pr/cd1LADuozbofMiwiH8vMI9zFJk0dUesP9spW1a') && $detail;
        if ($right) {
            forgetTry($conn);
        }
        if ($right && $detail["Role"] === "Removed") {
            $passwordError = "You are no longer on this team. Ask an admin if that is a mistake.";
        } elseif ($right) {
            if ($detail["TotpSecret"] !== null) {
                $_SESSION["halfway"] = ["id" => $detail["UserID"], "mark" => passwordMark($detail["password"]), "until" => time() + 300];
                header("Location: twoStep.php");
                exit();
            }
            signIn($detail);
            header("Location: " . homePage());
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
    <header><?php echo $brand('index.php'), $otherLanguage; ?></header>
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
