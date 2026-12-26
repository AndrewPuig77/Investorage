<?php
// saveTeam.php - what admins do on the team page. access.php has already checked that this is an admin.
require_once __DIR__ . '/../includes/bootstrap.php';
include '../includes/connection.php';
include '../includes/tries.php';

if (!isset($_SESSION["userID"], $_SESSION["GroupID"])) {
    header("Location: ../logIn.php");
    exit();
}
$GroupID = (int) $_SESSION["GroupID"];
$text    = fn($key) => is_string($_POST[$key] ?? null) ? $_POST[$key] : '';
$do      = $text('do');
$role    = $text('role');

function back($key, $message) {
    header("Location: ../team.php?" . http_build_query([$key => $message]));
    exit();
}
$run = function ($sql, $types, ...$values) use ($conn) {
    $stmt = $conn->prepare($sql);
    $stmt->bind_param($types, ...$values);
    $stmt->execute();
    return $stmt;
};
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    back('error', 'Choose someone first.');
}
if (in_array($do, ['role', 'joinRole', 'letIn'], true) && !isset(ROLES[$role])) {
    back('error', 'Choose a role from the list.');
}
if ($do === 'joinRole') {
    $run("UPDATE WarehouseGroups SET JoinRole = ? WHERE GroupID = ?", "si", $role, $GroupID);
    note($conn, 'people', "Set the role of new people to $role");
    back('message', "People who join now start as $role.");
}
if ($do === 'groupPassword') {
    $password = $text('password');
    if ($problem = passwordProblem($password)) {
        back('error', "The warehouse password $problem Nothing was changed.");
    }
    $run("UPDATE WarehouseGroups SET GroupPassword = ? WHERE GroupID = ?", "si", password_hash($password, PASSWORD_DEFAULT), $GroupID);
    note($conn, 'people', 'Changed the warehouse password');
    back('message', 'The warehouse password is changed. Use it for the next person who joins.');
}

// The rest is about one person. The whole team is locked, so two admins can't remove each other at once.
$conn->begin_transaction();
$team   = array_column($run("SELECT UserID, userName, Role, email FROM RoleAccess WHERE GroupID = ? FOR UPDATE", "i", $GroupID)->get_result()->fetch_all(MYSQLI_ASSOC), null, 'UserID');
$person = $team[(int) $text('person')] ?? null;
$stop   = function ($message) use ($conn) { $conn->rollback(); back('error', $message); };
if (!$person) {
    $stop('That person is not on your team.');
}
if (($team[$_SESSION['userID']]['Role'] ?? '') !== 'Admin') {
    $stop('Only admins can do that.');   // changed by someone else a moment ago
}
$id     = (int) $person['UserID'];
$name   = $person['userName'];
$me     = $id === (int) $_SESSION['userID'];
$admins = count(array_filter($team, fn($p) => $p['Role'] === 'Admin'));
$setRole = fn($to) => $run("UPDATE RoleAccess SET Role = ? WHERE UserID = ?", "si", $to, $id);

if ($person['Role'] === 'Waiting' && !in_array($do, ['letIn', 'turnAway'], true)) {
    $stop("Let $name in first.");
}
if ($person['Role'] !== 'Waiting' && in_array($do, ['letIn', 'turnAway'], true)) {
    $stop("$name is already on the team.");
}

switch ($do) {
    case 'letIn':
        $setRole($role);
        note($conn, 'people', "Let $name in as $role");
        $conn->commit();
        back('message', "$name is on the team now, as $role.");
    case 'turnAway':
        $run("DELETE FROM RoleAccess WHERE UserID = ? AND Role = 'Waiting'", "i", $id);
        note($conn, 'people', "Turned $name away ({$person['email']})");
        $conn->commit();
        back('message', "Turned $name away. Change the warehouse password if they shouldn't have it.");
    case 'role':
        if ($person['Role'] === 'Removed') {
            $stop("$name was removed. Let them back in first.");
        }
        if ($person['Role'] === 'Admin' && $role !== 'Admin' && $admins < 2) {
            $stop('A team needs at least one admin. Make someone else an admin first.');
        }
        $setRole($role);
        note($conn, 'people', "Changed the role of $name from {$person['Role']} to $role");
        $conn->commit();
        if ($me && $role !== 'Admin') {
            header("Location: ../account.php?message=" . urlencode("Your role is now $role."));
            exit();
        }
        back('message', "$name is now $role.");
    case 'remove':
        if ($me) {
            $stop("You can't remove yourself. Another admin can.");
        }
        $setRole('Removed');
        note($conn, 'people', "Removed $name from the team");
        $conn->commit();
        back('message', "Removed $name. They can't log in any more. Change the warehouse password if they knew it.");
    case 'restore':
        if ($person['Role'] !== 'Removed') {
            $stop("$name is already on the team.");
        }
        $setRole($run("SELECT JoinRole FROM WarehouseGroups WHERE GroupID = ?", "i", $GroupID)->get_result()->fetch_assoc()['JoinRole']);
        note($conn, 'people', "Let $name back in");
        $conn->commit();
        back('message', "$name is back. Check their role.");
    case 'password':
        if ($me || $person['Role'] === 'Removed') {
            $stop($me ? 'Change your own password under Account.' : "$name was removed. Let them back in first.");
        }
        // Easy to read out loud: no letters that look alike
        $password = implode('-', array_map(fn() => implode('', array_map(fn() => 'abcdefghjkmnpqrstuvwxyz23456789'[random_int(0, 30)], range(1, 4))), range(1, 3)));
        $run("UPDATE RoleAccess SET password = ?, TotpSecret = NULL WHERE UserID = ?", "si", password_hash($password, PASSWORD_DEFAULT), $id);
        note($conn, 'people', "Gave $name a new password");
        $conn->commit();
        $_SESSION['newPassword'] = ['name' => $name, 'password' => $password];
        header("Location: ../team.php");
        exit();
}
$stop('Choose what to do.');
