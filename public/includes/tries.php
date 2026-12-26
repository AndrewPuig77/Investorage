<?php
// Slows down guessing. Every try is noted first and counted after, so sending many at once doesn't get round it.
// Only a fingerprint is kept of who tried, and it is gone within a day or so.

// Where a visitor comes from. Someone with IPv6 has a whole block of addresses to themselves, so that counts as one.
function visitorPlace() {
    $address = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
    $bytes   = @inet_pton($address);
    return $bytes !== false && strlen($bytes) === 16 && !str_starts_with($address, '::ffff:') ? bin2hex(substr($bytes, 0, 8)) : $address;
}

// Notes a try for each of $limits, [what is tried => how many are allowed]. Returns the minutes to wait, 0 when it may go on.
function waitToTry($conn, $kind, array $limits, $minutes = 15) {
    global $tryMarks;
    if (random_int(1, 50) === 1) {
        $conn->query("DELETE FROM Tries WHERE TriedAt < NOW() - INTERVAL 1 DAY LIMIT 5000");
    }
    $add   = $conn->prepare("INSERT INTO Tries (Mark, TriedAt) VALUES (?, NOW())");
    $count = $conn->prepare("SELECT COUNT(*) AS n, TIMESTAMPDIFF(SECOND, NOW(), MIN(TriedAt) + INTERVAL $minutes MINUTE) AS secs FROM Tries WHERE Mark = ? AND TriedAt > NOW() - INTERVAL $minutes MINUTE");
    $tryMarks = [];
    $wait     = 0;
    foreach ($limits as $what => $most) {
        $mark = hash('sha256', $kind . '|' . mb_strtolower((string) $what));
        $add->bind_param("s", $mark);
        $add->execute();
        $tryMarks[$add->insert_id] = $mark;
        $count->bind_param("s", $mark);
        $count->execute();
        $found = $count->get_result()->fetch_assoc();
        if ($found['n'] > $most) {
            $wait = max($wait, (int) ceil(max(1, $found['secs']) / 60));
        }
    }
    if ($wait) {
        forgetTry($conn);   // waiting and trying again doesn't make the wait longer
    }
    return $wait;
}

// It was right after all: this try doesn't count
function forgetTry($conn) {
    global $tryMarks;
    $stmt = $conn->prepare("DELETE FROM Tries WHERE TryID = ?");
    foreach (array_keys($tryMarks ?? []) as $id) {
        $stmt->bind_param("i", $id);
        $stmt->execute();
    }
    $tryMarks = [];
}

// For a password someone types: per account from one place, from that place in all, and on that account from anywhere
function waitForPassword($conn, $kind, $account) {
    $place = visitorPlace();
    return waitToTry($conn, $kind, ["$account|$place" => 10, "from|$place" => 50, "on|$account" => 100]);
}

function waitText($minutes) {
    return 'Too many tries. Wait ' . ($minutes === 1 ? 'a minute' : "$minutes minutes") . ', then try again.';
}

function passwordProblem($password) {
    return mb_strlen($password) < 8 || strlen($password) > 72 ? 'needs 8 to 72 characters.' : null;
}
