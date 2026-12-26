<?php
// What assets/js/sitemodel.js needs to draw the site ($buildingID 0) or one building. Lengths in centimetres.
function mapScene($conn, array $buildings, array $areas, $buildingID, array $litBuildings = []) {
    $scene = ['building' => $buildingID ?: null, 'shelf' => SHELF_HEIGHT, 'areas' => [], 'loads' => []];
    $scene['buildings'] = array_map(fn($b) => ['id' => (int) $b['BuildingID'], 'name' => $b['Name'], 'code' => $b['ShortCode'], 'w' => (int) $b['Width'], 'd' => (int) $b['Depth'], 'x' => (int) $b['SiteX'], 'y' => (int) $b['SiteY'], 'lit' => $litBuildings[$b['BuildingID']] ?? 0], array_values($buildings));
    foreach ($areas as $a) {
        if ($buildingID && (int) $a['BuildingID'] !== $buildingID) continue;
        $scene['areas'][] = ['id' => (int) $a['AreaID'], 'b' => (int) $a['BuildingID'], 'name' => $a['Name'], 'code' => $a['ShortCode'], 'kind' => $a['Kind'], 'x' => (int) $a['PosX'], 'y' => (int) $a['PosY'],
            'w' => (int) $a['Width'], 'd' => (int) $a['Depth'], 'bays' => (int) $a['Bays'], 'shelves' => (int) $a['Shelves'], 'facing' => $a['Facing'], 'sh' => $a['ShelfHeight'] === null ? null : (int) $a['ShelfHeight']];
    }
    if ($buildingID) {
        $stmt = $conn->prepare("
            SELECT s.AreaID, s.Bay, s.Shelf, SUM(ss.Quantity), MAX(i.Stock <= i.LowStockWarning) FROM Spots s
            INNER JOIN SpotStock ss ON ss.SpotID = s.SpotID
            INNER JOIN Inventory i ON i.InventoryID = ss.InventoryID
            WHERE s.BuildingID = ? GROUP BY s.SpotID, s.AreaID, s.Bay, s.Shelf");
        $stmt->bind_param("i", $buildingID);
        $stmt->execute();
        $scene['loads'] = array_map(fn($row) => array_map('intval', $row), $stmt->get_result()->fetch_all(MYSQLI_NUM));
        $stmt->close();
    }
    return $scene;
}
