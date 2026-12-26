<?php
// saveAccount.php - saves your own name, email or password from the account page
require_once __DIR__ . '/../includes/bootstrap.php';
include '../includes/connection.php';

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
    back('message', 'Saved your name.');
}
if (!in_array($do, ['email', 'password', 'recovery'], true)) {
    back('error', 'Choose what to change.');
}

// Someone at an unlocked computer shouldn't be able to take over the account
$hash = $run("SELECT password FROM RoleAccess WHERE UserID = ?", "i", $id)->get_result()->fetch_assoc()['password'];
if (!password_verify($text('current'), $hash)) {
    back('error', 'That is not the password you have now. Nothing was changed.');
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
    $_SESSION['email'] = $email;
    back('message', "From now on, log in with $email.");
}
$new = $text('new');
if (mb_strlen($new) < 8 || strlen($new) > 72) {
    back('error', 'The new password needs 8 to 72 characters. Nothing was changed.');
}
if ($new !== $text('again')) {
    back('error', 'The new passwords are not the same. Nothing was changed.');
}
$hash = password_hash($new, PASSWORD_DEFAULT);
$run("UPDATE RoleAccess SET password = ? WHERE UserID = ?", "si", $hash, $id);
session_regenerate_id(true);
$_SESSION['mark'] = passwordMark($hash);   // stay signed in here; everywhere else is signed out
back('message', 'Your password is changed. Other browsers are signed out.');
