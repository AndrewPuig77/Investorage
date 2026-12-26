<?php
// assignJob.php - gives a job on the floor to someone. Managers choose who; everyone can take one or give their own back.
require_once __DIR__ . '/../includes/bootstrap.php';
include '../includes/connection.php';
include '../includes/picking.php';
include '../includes/jobs.php';

if (!isset($_SESSION["userID"], $_SESSION["GroupID"])) {
    header("Location: ../logIn.php");
    exit();
}
$GroupID = (int) $_SESSION["GroupID"];
$me      = (int) $_SESSION["userID"];
$text    = fn($key) => is_string($_POST[$key] ?? null) ? $_POST[$key] : '';
function backToWork($key, $message) {
    header("Location: ../work.php?" . http_build_query([$key => $message]));
    exit();
}
[$table, $column] = JOB_TABLES[$text('kind')] ?? backToWork('error', 'Choose a job first.');
$id  = $text('id');
$who = (int) $text('who');
if ($who && !isset(floorPeople($conn, $GroupID)[$who])) {
    backToWork('error', 'That person is not on your team, or can\'t work on the floor.');
}
$conn->begin_transaction();
$mine = $table === 'Orders' ? "SELECT o.AssignedTo FROM Orders o INNER JOIN RoleAccess r ON r.UserID = o.UserID WHERE o.OrderID = ? AND r.GroupID = ? AND o.OrderStatus = 'pending' FOR UPDATE" : "SELECT AssignedTo FROM $table WHERE $column = ? AND GroupID = ? FOR UPDATE";
$job = pickRows($conn, $mine, "si", $id, $GroupID)[0] ?? null;
if (!$job) {
    $conn->rollback();
    backToWork('error', 'That job is already done.');
}
$had = (int) $job['AssignedTo'];
if (!can('approve') && ($who ? $who !== $me || ($had && $had !== $me && isset(floorPeople($conn, $GroupID)[$had])) : $had !== $me)) {
    $conn->rollback();
    backToWork('error', $who === $me ? 'Someone else has that one already.' : 'Only admins and managers can give jobs to other people.');
}
$set = $who ?: null;
$stmt = $conn->prepare("UPDATE $table SET AssignedTo = ? WHERE $column = ?");
$stmt->bind_param("is", $set, $id);
$stmt->execute();
$conn->commit();
backToWork('message', $who === $me ? 'It\'s yours.' : ($who ? 'Given to ' . floorPeople($conn, $GroupID)[$who] . '.' : 'Anyone can take it now.'));
