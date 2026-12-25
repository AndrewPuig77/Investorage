<?php
// findSpot.php - suggests spots while someone types where stock should go. Answers in JSON.
require_once __DIR__ . '/../includes/bootstrap.php';
include '../includes/connection.php';
include '../includes/spots.php';

header('Content-Type: application/json; charset=utf-8');
if (!isset($_SESSION["userID"], $_SESSION["GroupID"])) {
    http_response_code(401);
    exit('[]');
}
$GroupID  = (int) $_SESSION["GroupID"];
$text     = fn($key) => is_string($_GET[$key] ?? null) ? mb_substr(trim($_GET[$key]), 0, 60) : '';
$q        = $text('q');
$sku      = $text('sku');
$prefixes = buildingPrefixes($conn, $GroupID);

// "MAIN-B" means spots that start with B in that building
$buildingID = 0;
foreach ($prefixes as $id => $prefix) {
    if ($prefix !== '' && stripos($q, $prefix) === 0) {
        $buildingID = $id;
        $q = substr($q, strlen($prefix));
    }
}

$find = function ($where, $types, ...$params) use ($conn, $GroupID) {
    $stmt = $conn->prepare("
        SELECT s.SpotID, s.BuildingID, s.Code, s.Bay, s.Shelf, a.Name, a.Kind,
               EXISTS (SELECT 1 FROM SpotStock ss WHERE ss.SpotID = s.SpotID) AS Used
        FROM Spots s INNER JOIN Areas a ON a.AreaID = s.AreaID
        WHERE s.GroupID = ? AND $where LIMIT 10
    ");
    $stmt->bind_param("i$types", $GroupID, ...$params);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $rows;
};

$holding = "s.SpotID IN (SELECT ss.SpotID FROM SpotStock ss INNER JOIN Inventory i ON i.InventoryID = ss.InventoryID WHERE i.GroupID = ? AND i.SKU = ?)";
if ($q === '' && !$buildingID) {
    // Beside what is already there first, then the first empty spots
    $same  = $find($holding, "is", $GroupID, $sku);
    $empty = $find("NOT EXISTS (SELECT 1 FROM SpotStock ss WHERE ss.SpotID = s.SpotID)", "");
    $found = array_slice(array_merge($same, $empty), 0, 10);
} else {
    $like  = addcslashes($q, '%_\\') . '%';
    $same  = [];
    $found = $buildingID
        ? $find("s.Code LIKE ? AND s.BuildingID = ?", "si", $like, $buildingID)
        : $find("s.Code LIKE ?", "s", $like);
}
$holds = array_column($same, 'SpotID');
echo json_encode(array_map(fn($spot) => [
    'name' => ($prefixes[$spot['BuildingID']] ?? '') . $spot['Code'],
    'what' => ($spot['Kind'] === 'rack' ? "{$spot['Name']}, bay {$spot['Bay']}, shelf {$spot['Shelf']}" : $spot['Name'])
        . (in_array($spot['SpotID'], $holds, true) ? ', has some already' : ($spot['Used'] ? '' : ', empty')),
], $found));
