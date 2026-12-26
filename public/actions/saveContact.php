<?php
// saveContact.php - adds or changes a supplier or customer, removes one (do=remove) or joins two (do=join)
require_once __DIR__ . '/../includes/bootstrap.php';
include '../includes/connection.php';
include '../includes/contacts.php';

if (!isset($_SESSION["userID"], $_SESSION["GroupID"])) {
    header("Location: ../logIn.php");
    exit();
}
$GroupID = (int) $_SESSION["GroupID"];
$text    = fn($key) => is_string($_POST[$key] ?? null) && mb_check_encoding($_POST[$key], 'UTF-8') ? trim($_POST[$key]) : '';
$id      = (int) $text('id');
$do      = $text('do');

function go($page, $key, $message) {
    header("Location: ../$page" . (str_contains($page, '?') ? '&' : '?') . http_build_query([$key => $message]));
    exit();
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    go('contacts.php', 'error', 'Choose a supplier or customer first.');
}
$old = $id ? findContact($conn, $GroupID, $id) : null;
if ($id && !$old) {
    go('contacts.php', 'error', 'That one is no longer in your list.');
}
$kind = $old['Kind'] ?? ($text('kind') === 'customer' ? 'customer' : 'supplier');
$page = $id ? "contact.php?id=$id" : "contact.php?kind=$kind";
$run  = function ($sql, $types, ...$values) use ($conn) {
    $stmt = $conn->prepare($sql);
    $stmt->bind_param($types, ...$values);
    $stmt->execute();
    return $stmt;
};

if ($do === 'remove' || $do === 'join') {
    if (!can('approve')) {
        go($page, 'error', 'Only admins and managers can remove or join them.');
    }
    if (!$old) {
        go('contacts.php', 'error', 'That one is no longer in your list.');
    }
    $conn->begin_transaction();
    try {
        $keep = null;
        if ($do === 'join') {
            $other = $run("SELECT ContactID, Name FROM Contacts WHERE GroupID = ? AND Kind = ? AND Name = ? FOR UPDATE", "iss", $GroupID, $kind, (string) contactName($text('other')))->get_result()->fetch_assoc();
            $keep  = (int) ($other['ContactID'] ?? 0);
            if (!$keep || $keep === $id) {
                $conn->rollback();
                go($page, 'error', $keep ? 'Choose a different name than this one.' : "There is no $kind with that name.");
            }
            foreach (['Orders', 'ExportOrders', 'PickLists'] as $table) {
                $run("UPDATE $table SET ContactID = ? WHERE ContactID = ?", "ii", $keep, $id);
            }
            // Details the kept one doesn't have yet
            $run("UPDATE Contacts SET Removed = 0, Email = IF(Email = '', ?, Email), Phone = IF(Phone = '', ?, Phone), Address = IF(Address = '', ?, Address), Notes = IF(COALESCE(Notes, '') = '', ?, Notes) WHERE ContactID = ?",
                "ssssi", $old['Email'], $old['Phone'], $old['Address'], $old['Notes'], $keep);
        }
        $run("UPDATE Inventory SET SupplierID = ? WHERE GroupID = ? AND SupplierID = ?", "iii", $keep, $GroupID, $id);
        $used = false;
        foreach (['Orders', 'ExportOrders', 'PickLists'] as $table) {
            $used = $used || $run("SELECT 1 FROM $table WHERE ContactID = ? LIMIT 1", "i", $id)->get_result()->num_rows;
        }
        $run($used ? "UPDATE Contacts SET Removed = 1 WHERE ContactID = ?" : "DELETE FROM Contacts WHERE ContactID = ?", "i", $id);
        $conn->commit();
    } catch (mysqli_sql_exception $e) {
        $conn->rollback();
        error_log("saveContact.php: " . $e->getMessage());
        go($page, 'error', 'Something went wrong. Nothing was changed.');
    }
    note($conn, 'contacts', $keep ? "Joined the $kind {$old['Name']} with {$other['Name']}" : "Removed the $kind {$old['Name']}");
    if ($keep) {
        go("contact.php?id=$keep", 'message', "Joined {$old['Name']} with {$other['Name']}.");
    }
    go("contacts.php?kind=$kind", 'message', "Removed {$old['Name']}." . ($used ? ' Their orders are still there.' : ''));
}

$name    = contactName($_POST['name'] ?? '');
$email   = $text('email');
$phone   = $text('phone');
$address = str_replace("\r\n", "\n", $text('address'));
$notes   = str_replace("\r\n", "\n", $text('notes'));
$wait    = $kind === 'supplier' && $text('wait') !== '' ? $text('wait') : null;
$problem = match (true) {
    $name === null || $name === ''   => 'Enter a name of up to 190 characters.',
    $email !== '' && (strlen($email) > 190 || !filter_var($email, FILTER_VALIDATE_EMAIL)) => "$email doesn't look like an email address.",
    mb_strlen($phone) > 50           => 'The phone number can have up to 50 characters.',
    mb_strlen($address) > 500        => 'The address can have up to 500 characters.',
    mb_strlen($notes) > 2000         => 'The notes can have up to 2,000 characters.',
    $wait !== null && (!ctype_digit($wait) || (int) $wait > 365) => 'The days until a delivery comes can be 0 to 365.',
    default                          => null,
};
if ($problem) {
    go($page, 'error', "$problem Nothing was saved.");
}
$same = $run("SELECT ContactID, Removed FROM Contacts WHERE GroupID = ? AND Kind = ? AND Name = ? AND ContactID <> ?", "issi", $GroupID, $kind, $name, $id)->get_result()->fetch_assoc();
if ($same && ($id || !$same['Removed'])) {
    go($id ? $page : "contact.php?id={$same['ContactID']}", 'error', "There is already a $kind called $name." . ($id ? ' To make them one, choose Join.' : ' This is it.'));
}
try {
    $id = $id ?: contactNamed($conn, $GroupID, $kind, $name);   // brings back one that was removed
    $run("UPDATE Contacts SET Name = ?, Email = ?, Phone = ?, Address = ?, Notes = ?, LeadDays = ?, Removed = 0 WHERE ContactID = ?", "sssssii", $name, $email, $phone, $address, $notes, $wait === null ? null : (int) $wait, $id);
} catch (mysqli_sql_exception $e) {
    error_log("saveContact.php: " . $e->getMessage());
    go($page, 'error', $e->getCode() === 1062 ? "There is already a $kind called $name." : 'Something went wrong. Nothing was saved.');
}
note($conn, 'contacts', !$old ? "Added the $kind $name" : ($old['Name'] === $name ? "Changed the details of the $kind $name" : "Renamed the $kind {$old['Name']} to $name"));
go("contact.php?id=$id", 'message', $old ? "Saved $name." : "Added $name.");
