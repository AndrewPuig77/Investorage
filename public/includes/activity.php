<?php
// Who did what, other than changes to stock (those are in inventory_log). Admins read it on activity.php.

const ACTIVITY_KINDS = ['people' => 'People and accounts', 'orders' => 'Orders', 'contacts' => 'Suppliers and customers', 'map' => 'Map', 'data' => 'Backups and files'];

// $who is ['UserID', 'userName', 'GroupID'] when it isn't the person who is signed in
function note($conn, $kind, $what, ?array $who = null) {
    $groupID = (int) ($who['GroupID'] ?? $_SESSION['GroupID'] ?? 0);
    $userID  = (int) ($who['UserID'] ?? $_SESSION['userID'] ?? 0);
    $name    = mb_strimwidth((string) ($who['userName'] ?? $_SESSION['userName'] ?? ''), 0, 100, '…');
    $what    = mb_strimwidth($what, 0, 480, '…');
    $stmt = $conn->prepare("INSERT INTO Activity (GroupID, UserID, UserName, Kind, What, CreatedAt) VALUES (?, ?, ?, ?, ?, NOW())");
    $stmt->bind_param("iisss", $groupID, $userID, $name, $kind, $what);
    $stmt->execute();
    $stmt->close();
}
