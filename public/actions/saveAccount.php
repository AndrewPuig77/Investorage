<?php
// saveAccount.php - saves your own name, email or password from the account page
require_once __DIR__ . '/../includes/bootstrap.php';
include '../includes/connection.php';
include '../includes/tries.php';
include '../includes/signin.php';

if (!isset($_SESSION["userID"], $_SESSION["GroupID"])) {
    header("Location: ../logIn.php");
    exit();
}
$id   = (int) $_SESSION["userID"];
$text = fn($key) => is_string($_POST[$key] ?? null) && mb_check_encoding($_POST[$key], 'UTF-8') ? $_POST[$key] : '';
$run  = function ($sql, $types, ...$values) use ($conn) {
    $stmt = $conn->prepare($sql);
    $stmt->bind_param($types, ...$values);
    $stmt->execute();
    return $stmt;
};
function back($key, $message) {
    header("Location: ../account.php?" . http_build_query([$key => $message]));
    exit();
}
$do = $_SERVER['REQUEST_METHOD'] === 'POST' ? $text('do') : '';

if ($do === 'name') {
    $first = trim(preg_replace('/\s+/u', ' ', $text('first')));
    $last  = trim(preg_replace('/\s+/u', ' ', $text('last')));
    if ($first === '' || $last === '' || mb_strlen("$first $last") > 100) {
        back('error', 'Enter your first and last name, up to 100 characters together.');
    }
    $run("UPDATE RoleAccess SET FirstName = ?, LastName = ?, userName = ? WHERE UserID = ?", "sssi", $first, $last, "$first $last", $id);
    if ("$first $last" !== $_SESSION['userName']) note($conn, 'people', "Changed their name to $first $last");
    back('message', 'Saved your name.');
}
// The code from the app proves that the phone has it, before it is needed to get in
if ($do === 'twoOn') {
    $secret = $_SESSION['newTotp'] ?? null;
    $step   = $secret && empty($_SESSION['isDemoAccount']) ? totpStep($secret, $text('code')) : null;
    if ($step === null) {
        back('error', $secret ? 'That code is not right. Check the clock on your phone, and try the next code.' : 'Start again: enter your password first.');
    }
    $run("UPDATE RoleAccess SET TotpSecret = ?, TotpStep = ? WHERE UserID = ?", "sii", $secret, $step, $id);
    unset($_SESSION['newTotp']);
    note($conn, 'people', 'Turned two-step login on');
    back('message', 'Two-step login is on. From now on you need your phone to log in.');
}
if ($do === 'twoCancel') {
    unset($_SESSION['newTotp']);
    back('message', 'Two-step login stays off.');
}
if (!in_array($do, ['email', 'password', 'recovery', 'twoStart', 'twoOff'], true)) {
    back('error', 'Choose what to change.');
}

// Someone at an unlocked computer shouldn't be able to take over the account
$hash = $run("SELECT password FROM RoleAccess WHERE UserID = ?", "i", $id)->get_result()->fetch_assoc()['password'];
if ($wait = waitForPassword($conn, 'mine', $id)) {
    back('error', waitText($wait));
}
if (!password_verify($text('current'), $hash)) {
    back('error', 'That is not the password you have now. Nothing was changed.');
}
forgetTry($conn);
if ($do === 'twoStart') {
    if (!empty($_SESSION['isDemoAccount'])) {
        back('error', 'The demo is deleted when you sign out, so it needs no second step.');
    }
    $_SESSION['newTotp'] = newTotpSecret();
    header("Location: ../account.php#two");
    exit();
}
if ($do === 'twoOff') {
    $run("UPDATE RoleAccess SET TotpSecret = NULL WHERE UserID = ?", "i", $id);
    note($conn, 'people', 'Turned two-step login off');
    back('message', 'Two-step login is off.');
}
if ($do === 'recovery') {
    if (!empty($_SESSION['isDemoAccount'])) {
        back('error', 'The demo is deleted when you sign out, so it needs no recovery code.');
    }
    $code = '';
    for ($n = 0; $n < 20; $n++) {
        $code .= ($n && $n % 4 === 0 ? '-' : '') . 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'[random_int(0, 31)];
    }
    $run("UPDATE RoleAccess SET RecoveryHash = ? WHERE UserID = ?", "si", recoveryHash($code), $id);
    $_SESSION['newRecovery'] = $code;
    note($conn, 'people', 'Made a recovery code');
    back('message', 'Your recovery code is ready.');
}
if ($do === 'email') {
    $email = trim($text('email'));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 255) {
        back('error', 'Enter a full email address. Nothing was changed.');
    }
    if ($run("SELECT 1 FROM RoleAccess WHERE email = ? AND UserID <> ?", "si", $email, $id)->get_result()->num_rows) {
        back('error', 'Another account already uses that email.');
    }
    $run("UPDATE RoleAccess SET email = ? WHERE UserID = ?", "si", $email, $id);
    note($conn, 'people', "Changed their email from {$_SESSION['email']} to $email");
    $_SESSION['email'] = $email;
    back('message', "From now on, log in with $email.");
}
$new = $text('new');
if ($problem = passwordProblem($new)) {
    back('error', "The new password $problem Nothing was changed.");
}
if ($new !== $text('again')) {
    back('error', 'The new passwords are not the same. Nothing was changed.');
}
$hash = password_hash($new, PASSWORD_DEFAULT);
$run("UPDATE RoleAccess SET password = ? WHERE UserID = ?", "si", $hash, $id);
note($conn, 'people', 'Changed their password');
session_regenerate_id(true);
$_SESSION['mark'] = passwordMark($hash);   // stay signed in here; everywhere else is signed out
back('message', 'Your password is changed. Other browsers are signed out.');
