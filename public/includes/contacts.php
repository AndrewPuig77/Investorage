<?php
// Suppliers (who stock comes from) and customers (who it goes to). A name typed on an order finds the
// one that exists, or adds it.
const CONTACT_KINDS = ['supplier' => 'Suppliers', 'customer' => 'Customers'];

// The name as it is kept, or null when it can't be one. An empty name is ''.
function contactName($text) {
    $text = is_string($text) && mb_check_encoding($text, 'UTF-8') ? trim(preg_replace('/[\s\p{Cc}]+/u', ' ', $text)) : null;
    return $text === null || mb_strlen($text) > 190 ? null : $text;
}

// The number of the supplier or customer with this name, added if it's new. Null for an empty name.
function contactNamed($conn, $GroupID, $kind, $name) {
    if ((string) $name === '') {
        return null;
    }
    $stmt = $conn->prepare("SELECT ContactID, Removed FROM Contacts WHERE GroupID = ? AND Kind = ? AND Name = ?");
    $stmt->bind_param("iss", $GroupID, $kind, $name);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if ($row && !$row['Removed']) {
        return (int) $row['ContactID'];
    }
    // Two people can add the same name at once; both get the same one
    $stmt = $conn->prepare("INSERT INTO Contacts (GroupID, Kind, Name) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE ContactID = LAST_INSERT_ID(ContactID), Removed = 0");
    $stmt->bind_param("iss", $GroupID, $kind, $name);
    $stmt->execute();
    $id = (int) $stmt->insert_id;
    $stmt->close();
    return $id;
}

function findContact($conn, $GroupID, $id) {
    $stmt = $conn->prepare("SELECT * FROM Contacts WHERE ContactID = ? AND GroupID = ?");
    $stmt->bind_param("ii", $id, $GroupID);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row;
}

// The names to suggest while typing, as a <datalist>
function contactOptions($conn, $GroupID, $kind, $listID) {
    $stmt = $conn->prepare("SELECT Name FROM Contacts WHERE GroupID = ? AND Kind = ? AND Removed = 0 ORDER BY Name LIMIT 500");
    $stmt->bind_param("is", $GroupID, $kind);
    $stmt->execute();
    $names = array_column($stmt->get_result()->fetch_all(MYSQLI_ASSOC), 'Name');
    $stmt->close();
    return '<datalist id="' . $listID . '">' . implode('', array_map(fn($name) => '<option value="' . htmlspecialchars($name) . '"></option>', $names)) . '</datalist>';
}
