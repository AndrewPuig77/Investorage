<?php
// Where to put stock away. Needs spots.php.

// Up to $most spots for an item, the best first: [['id', 'code', 'why']]. Where it already is, then an empty one
// near the same category, then any empty one. A shelf at the height of your hands comes before a high one.
// $not has the SpotIDs as keys of empty ones that were offered already.
function suggestSpots($conn, $GroupID, $inventoryID, $category, $most = 3, array $not = []) {
    $prefixes = buildingPrefixes($conn, $GroupID);
    $found = [];
    $add = function ($sql, $types, array $values, $why) use ($conn, $prefixes, $most, $not, &$found) {
        if (count($found) >= $most) return;
        $stmt = $conn->prepare("$sql LIMIT " . ($most + count($not)));
        $stmt->bind_param($types, ...$values);
        $stmt->execute();
        foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $spot) {
            if (count($found) < $most && ($why === 'already there' || !isset($not[$spot['SpotID']]))) $found[$spot['SpotID']] ??= ['id' => (int) $spot['SpotID'], 'code' => ($prefixes[$spot['BuildingID']] ?? '') . $spot['Code'], 'why' => $why];
        }
        $stmt->close();
    };
    $add("SELECT s.SpotID, s.BuildingID, s.Code FROM SpotStock ss INNER JOIN Spots s ON s.SpotID = ss.SpotID WHERE ss.InventoryID = ? AND s.GroupID = ? ORDER BY ss.Quantity DESC, s.SpotID", "ii", [$inventoryID, $GroupID], 'already there');
    $height = "ABS(s.Shelf - 2), s.Shelf";
    if ((string) $category !== '' && count($found) < $most) {
        $stmt = $conn->prepare("SELECT s.AreaID, AVG(s.Bay) AS bay FROM Inventory i INNER JOIN SpotStock ss ON ss.InventoryID = i.InventoryID INNER JOIN Spots s ON s.SpotID = ss.SpotID
            WHERE i.GroupID = ? AND i.Category = ? GROUP BY s.AreaID ORDER BY COUNT(*) DESC, s.AreaID LIMIT 3");
        $stmt->bind_param("is", $GroupID, $category);
        $stmt->execute();
        $areas = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        foreach ($areas as $area) {
            $add("SELECT s.SpotID, s.BuildingID, s.Code FROM Spots s LEFT JOIN SpotStock ss ON ss.SpotID = s.SpotID WHERE s.AreaID = ? AND ss.SpotID IS NULL ORDER BY ABS(s.Bay - ?), $height", "id", [$area['AreaID'], $area['bay']], "near other $category");
        }
    }
    $add("SELECT s.SpotID, s.BuildingID, s.Code FROM Spots s LEFT JOIN SpotStock ss ON ss.SpotID = s.SpotID WHERE s.GroupID = ? AND ss.SpotID IS NULL ORDER BY s.AreaID, $height, s.Bay", "i", [$GroupID], 'empty');
    return array_values($found);
}
