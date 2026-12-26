<?php
// logInSignUp.php - sign-up form and handler
require_once __DIR__ . '/includes/bootstrap.php';
include 'includes/connection.php';
include 'includes/indexElements.php';
include 'includes/tries.php';
include 'includes/signin.php';

// form state & errors
$email = $password = $confirmPassword = $role =
$firstName = $lastName = $groupName = $groupPassword = "";
$emailError = $passwordError = $confirmPasswordError =
$roleError = $firstNameError = $lastNameError = $groupError = "";
$successMessage = "";
$date = date("Y-m-d");
// A link from the team page: join this warehouse
if (is_string($_GET["join"] ?? null)) {
  $role      = "Staff";
  $groupName = $_GET["join"];
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
  // 1) read & sanitize
  $email           = cleanInput($_POST["email"]         ?? "");
  $typed           = fn($key) => is_string($_POST[$key] ?? null) ? $_POST[$key] : "";
  $password        = $typed("password");
  $confirmPassword = $typed("confirmPassword");
  $role            = $_POST["Role"]                     ?? "";
  $firstName       = cleanInput($_POST["FirstName"]     ?? "");
  $lastName        = cleanInput($_POST["LastName"]      ?? "");
  $groupName       = cleanInput($_POST["GroupName"]     ?? "");
  $groupPassword   = $typed("GroupPassword");
  $userName        = trim("$firstName $lastName");

  // 2) validate core fields — clear only the ones that fail
  $validCount = 0;

  // Email (login looks accounts up by email, so it must be unique)
  if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $emailError = "A valid email is required.";
    $email = "";
  } else {
    $check = $conn->prepare("SELECT UserID FROM RoleAccess WHERE email = ?");
    $check->bind_param("s", $email);
    $check->execute();
    $check->store_result();
    if ($check->num_rows > 0) {
      $emailError = "An account with that email already exists. Try logging in.";
    } else {
      $validCount++;
    }
    $check->close();
  }

  // Password
  if (empty($password)) {
    $passwordError = "Password is required.";
    $password = "";
  } elseif ($problem = passwordProblem($password)) {
    $passwordError = "Your password $problem";
    $password = $confirmPassword = "";
  } else {
    $validCount++;
  }

  // Confirm Password
  if ($passwordError) {
    $confirmPassword = "";
  } elseif (empty($confirmPassword)) {
    $confirmPasswordError = "Please confirm your password.";
    $confirmPassword = "";
  } elseif ($password !== $confirmPassword) {
    $confirmPasswordError = "Passwords do not match.";
    $password        = "";
    $confirmPassword = "";
  } else {
    $validCount++;
  }

  // Role
  if (!in_array($role, ["Admin", "Staff"], true)) {
    $roleError = "Choose Admin or Staff.";
    $role = "";
  } else {
    $validCount++;
  }

  // First Name
  if (empty($firstName)) {
    $firstNameError = "First name is required.";
    $firstName = "";
  } else {
    $validCount++;
  }

  // Last Name
  if (empty($lastName)) {
    $lastNameError = "Last name is required.";
    $lastName = "";
  } else {
    $validCount++;
  }

  // 3) once all 6 core fields are valid, then validate group fields
  if ($validCount === 6) {
    // require a group name
    if (empty($groupName)) {
      $groupError  = "Warehouse name is required.";
      $groupName   = "";
    }
    // require a group password
    if (empty($groupPassword)) {
      $groupError .= ($groupError ? " " : "") . "Warehouse password is required.";
      $groupPassword = "";
    } elseif ($role === "Admin" && ($problem = passwordProblem($groupPassword))) {
      $groupError .= ($groupError ? " " : "") . "The warehouse password $problem";
      $groupPassword = "";
    } elseif ($role !== "Admin" && $groupName !== "" && ($wait = waitForPassword($conn, 'join', $groupName))) {
      $groupError = waitText($wait);
    }

    // only proceed to DB if no group‑field errors
    if (!$groupError) {
      $GroupID = null;
      $newUserId = null;

      if ($role === "Admin") {
        // ensure name is unique
        $check = $conn->prepare(
          "SELECT GroupID FROM WarehouseGroups WHERE GroupName = ?"
        );
        $check->bind_param("s", $groupName);
        $check->execute();
        $check->store_result();
        if ($check->num_rows > 0) {
          $groupError = "That warehouse name is already taken.";
          $groupName  = "";
        } else {
          // create the group
          $stmt = $conn->prepare(
            "INSERT INTO WarehouseGroups (GroupName, GroupPassword) VALUES (?, ?)"
          );
          $hashedGroupPassword = password_hash($groupPassword, PASSWORD_DEFAULT);
          $stmt->bind_param("ss", $groupName, $hashedGroupPassword);
          $stmt->execute();
          $GroupID = $stmt->insert_id;
          $stmt->close();
        }
        $check->close();

      } else {
        // Staff must join existing
        $stmt = $conn->prepare(
          "SELECT GroupID, GroupPassword FROM WarehouseGroups WHERE GroupName IN (?, ?)"
        );
        $escaped = htmlspecialchars($groupName);   // how names used to be saved
        $stmt->bind_param("ss", $groupName, $escaped);
        $stmt->execute();
        $res = $stmt->get_result();
        if ($row = $res->fetch_assoc()) {
          if (!password_verify($groupPassword, $row['GroupPassword'])) {
            $groupError    = "That warehouse password is wrong.";
            $groupPassword = "";
          } else {
            forgetTry($conn);
            $GroupID = $row['GroupID'];
            $role    = 'Waiting';   // an admin lets them in on the team page
          }
        } else {
          $groupError = "There's no warehouse with that name.";
          $groupName  = "";
        }
        $stmt->close();
      }

      // 4) insert the user if group step succeeded
      if (!$groupError && $GroupID) {
        $stmt = $conn->prepare(
          "INSERT INTO RoleAccess
           (email, entryDate, FirstName, LastName, password, Role, userName, GroupID)
           VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
        );
        $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
        $stmt->bind_param(
          "sssssssi",
          $email,
          $date,
          $firstName,
          $lastName,
          $hashedPassword,
          $role,
          $userName,
          $GroupID
        );
        
        if ($stmt->execute()) {
          // Get the newly created user ID
          $newUserId = $stmt->insert_id;
          $stmt->close();

          // Straight on to the dashboard, or for someone joining to the page that waits for an admin
          $person = ["email" => $email, "userName" => $userName, "UserID" => $newUserId, "Role" => $role, "GroupID" => $GroupID];
          signIn($person);
          note($conn, 'people', $role === 'Waiting' ? 'Asked to join the team' : 'Started this warehouse', $person);

          // Redirect to active home page
          header("Location: activeHome.php?welcome=1");
          exit();
          
        } else {
          $errorMessage = "Failed to create account. Please try again.";
        }
      }
    }
  }
}

// Marks a field as wrong and ties its message to it, for screen readers
function fieldState($error, $name) {
  return $error ? ' aria-invalid="true" aria-describedby="' . $name . '-error"' : '';
}
function fieldError($error, $name) {
  return $error ? '<div class="field-error" id="' . $name . '-error">' . htmlspecialchars($error) . '</div>' : '';
}

function cleanInput($data) {
  return is_string($data) ? trim($data) : '';
}
?>
<?php echo $license; ?>
<html lang="en">
<head>
  <?php echo $head; ?>
  <title>Create an account | Investorage</title>
</head>
<body class="new">
<div class="auth">
  <div class="auth-side">
    <header><?php echo $brand('index.php'), $otherLanguage; ?></header>
    <main class="auth-box wide">
      <h1>Create an account</h1>
      <?php if (!empty($errorMessage)): ?><div class="alert alert-danger" role="alert"><?php echo htmlspecialchars($errorMessage); ?></div><?php endif; ?>
      <form action="logInSignUp.php" method="post" novalidate>
        <?php echo csrfField(); ?>
        <fieldset>
          <legend>Your warehouse</legend>
          <div class="auth-pair">
            <label class="choice"><input type="radio" name="Role" value="Admin" <?php echo $role === '' || $role === 'Admin' ? 'checked' : ''; ?>><span><strong>Start a new one</strong><small>You'll be its admin</small></span></label>
            <label class="choice"><input type="radio" name="Role" value="Staff" <?php echo $role !== '' && $role !== 'Admin' ? 'checked' : ''; ?>><span><strong>Join my team's</strong><small>Ask your admin for the link and the warehouse password</small></span></label>
          </div>
          <?php echo fieldError($roleError, 'Role'); ?>
        </fieldset>
        <div class="auth-pair">
          <div>
            <label class="form-label" for="GroupName">Warehouse name</label>
            <input class="form-control" type="text" id="GroupName" name="GroupName" autocomplete="off" value="<?php echo htmlspecialchars($groupName); ?>"<?php echo fieldState($groupError, 'GroupName'); ?>>
            <?php echo fieldError($groupError, 'GroupName'); ?>
          </div>
          <div>
            <label class="form-label" for="GroupPassword">Warehouse password</label>
            <input class="form-control" type="password" id="GroupPassword" name="GroupPassword" autocomplete="off" aria-describedby="groupHint">
          </div>
        </div>
        <p class="field-hint" id="groupHint">Pick a name for your new warehouse and a password your team will use to join, at least 8 characters.</p>
        <div class="auth-pair">
          <div>
            <label class="form-label" for="FirstName">First name</label>
            <input class="form-control" type="text" id="FirstName" name="FirstName" autocomplete="given-name" value="<?php echo htmlspecialchars($firstName); ?>"<?php echo fieldState($firstNameError, 'FirstName'); ?>>
            <?php echo fieldError($firstNameError, 'FirstName'); ?>
          </div>
          <div>
            <label class="form-label" for="LastName">Last name</label>
            <input class="form-control" type="text" id="LastName" name="LastName" autocomplete="family-name" value="<?php echo htmlspecialchars($lastName); ?>"<?php echo fieldState($lastNameError, 'LastName'); ?>>
            <?php echo fieldError($lastNameError, 'LastName'); ?>
          </div>
        </div>
        <div>
            <label class="form-label" for="email">Email</label>
            <input class="form-control" type="email" id="email" name="email" autocomplete="email" value="<?php echo htmlspecialchars($email); ?>"<?php echo fieldState($emailError, 'email'); ?>>
            <?php echo fieldError($emailError, 'email'); ?>
          </div>
        <div class="auth-pair">
          <div>
            <label class="form-label" for="password">Your password</label>
            <input class="form-control" type="password" id="password" name="password" minlength="8" maxlength="72" autocomplete="new-password"<?php echo $passwordError ? fieldState($passwordError, 'password') : ' aria-describedby="passwordHint"'; ?>>
            <?php echo $passwordError ? fieldError($passwordError, 'password') : '<p class="field-hint" id="passwordHint">At least 8 characters.</p>'; ?>
          </div>
          <div>
            <label class="form-label" for="confirmPassword">Your password again</label>
            <input class="form-control" type="password" id="confirmPassword" name="confirmPassword" autocomplete="new-password"<?php echo fieldState($confirmPasswordError, 'confirmPassword'); ?>>
            <?php echo fieldError($confirmPasswordError, 'confirmPassword'); ?>
          </div>
        </div>
        <button type="submit" class="btn btn-primary btn-lg">Create account</button>
      </form>
      <p>Already have one? <a href="logIn.php">Log in</a>, or <a href="actions/createDemoAccount.php">try the demo</a>.</p>
    </main>
  </div>
  <div class="auth-art" aria-hidden="true"><div><canvas class="detail" data-object="box"></canvas></div></div>
</div>
<?php echo $scripts3d; ?>
<script>
  // Match the warehouse hint to the choice above it
  document.querySelectorAll('input[name="Role"]').forEach(function (radio, i, all) {
    const show = () => { document.getElementById('groupHint').textContent = all[1].checked ? 'Enter the warehouse name and password your admin gave you. They let you in once your account is made.' : 'Pick a name for your new warehouse and a password your team will use to join, at least 8 characters.'; };
    radio.addEventListener('change', show); show();
  });
  const wrong = document.querySelector('[aria-invalid="true"]'); if (wrong) wrong.focus();
</script>
</body>
</html>
