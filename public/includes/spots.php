<?php
// Where things are in the warehouse. Inventory.Stock is the total for an item and
// SpotStock says how much of it is in each spot; the rest is "not placed".
// Call these inside a transaction, after locking the item's Inventory row.

// Far beyond any real warehouse; they only stop a typing mistake from making a million spots
const MAX_BAYS      = 200;
const MAX_SHELVES   = 100;
const MAX_BUILDINGS = 50;
const MAX_AREAS     = 5000;
const MAX_SPOTS     = 100000;
const MAX_LENGTH    = 500000;   // 5 km, in centimetres

const SHELF_HEIGHT = 122;       // 4 ft, when nobody measured it

// What goes in front of a spot's code, by BuildingID: 'MAIN-' when there are several
// buildings, nothing when there is one
function buildingPrefixes($conn, $GroupID) {
    $stmt = $conn->prepare("SELECT BuildingID, ShortCode FROM Buildings WHERE GroupID = ?");
    $stmt->bind_param("i", $GroupID);
    $stmt->execute();
    $codes = array_column($stmt->get_result()->fetch_all(MYSQLI_ASSOC), 'ShortCode', 'BuildingID');
    $stmt->close();
    return array_map(fn($code) => count($codes) > 1 ? "$code-" : '', $codes);
}

// Every spot called $name: 'MAIN-B-2-3' is one spot, 'B-2-3' can be in several buildings
function findSpots($conn, $GroupID, $name) {
    $stmt = $conn->prepare("
        SELECT s.SpotID, s.AreaID, s.BuildingID, s.Code, s.Bay, s.Shelf FROM Spots s
        INNER JOIN Buildings b ON b.BuildingID = s.BuildingID
        WHERE s.GroupID = ? AND s.Code = ? ORDER BY b.ShortCode
    ");
    $stmt->bind_param("is", $GroupID, $name);
    $stmt->execute();
    $spots = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    if (!$spots) {
        foreach (buildingPrefixes($conn, $GroupID) as $buildingID => $prefix) {
            if ($prefix === '' || stripos($name, $prefix) !== 0) continue;
            $code = substr($name, strlen($prefix));
            $stmt->bind_param("is", $GroupID, $code);
            $stmt->execute();
            foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $spot) {
                if ((int) $spot['BuildingID'] === $buildingID) $spots[] = $spot;
            }
        }
    }
    $stmt->close();
    return $spots;
}

// A spot in this warehouse, locked so the map can't lose it meanwhile, or null.
// Its Code has the building in front when there are several.
function lockSpot($conn, $spotID, $GroupID) {
    $stmt = $conn->prepare("SELECT SpotID, BuildingID, Code FROM Spots WHERE SpotID = ? AND GroupID = ? FOR UPDATE");
    $stmt->bind_param("ii", $spotID, $GroupID);
    $stmt->execute();
    $spot = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$spot) {
        return null;
    }
    $spot['Code'] = (buildingPrefixes($conn, $GroupID)[$spot['BuildingID']] ?? '') . $spot['Code'];
    return $spot;
}

function spotQuantity($conn, $spotID, $inventoryID) {
    $stmt = $conn->prepare("SELECT Quantity FROM SpotStock WHERE SpotID = ? AND InventoryID = ? FOR UPDATE");
    $stmt->bind_param("ii", $spotID, $inventoryID);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return (int) ($row['Quantity'] ?? 0);
}

function placedQuantity($conn, $inventoryID) {
    $stmt = $conn->prepare("SELECT Quantity FROM SpotStock WHERE InventoryID = ? FOR UPDATE");
    $stmt->bind_param("i", $inventoryID);
    $stmt->execute();
    $placed = array_sum(array_column($stmt->get_result()->fetch_all(MYSQLI_ASSOC), 'Quantity'));
    $stmt->close();
    return $placed;
}

// Adds to a spot, or takes from it when $change is negative
function changeSpot($conn, $spotID, $inventoryID, $change) {
    $quantity = spotQuantity($conn, $spotID, $inventoryID) + $change;
    if ($quantity <= 0) {
        $stmt = $conn->prepare("DELETE FROM SpotStock WHERE SpotID = ? AND InventoryID = ?");
        $stmt->bind_param("ii", $spotID, $inventoryID);
    } else {
        $stmt = $conn->prepare("INSERT INTO SpotStock (SpotID, InventoryID, Quantity) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE Quantity = ?");
        $stmt->bind_param("iiii", $spotID, $inventoryID, $quantity, $quantity);
    }
    $stmt->execute();
    $stmt->close();
}

// After an item's total goes down: units that weren't placed go first, then the
// spots holding the fewest, so spots never add up to more than the total
function trimSpots($conn, $inventoryID, $stock) {
    $stmt = $conn->prepare("SELECT SpotID, Quantity FROM SpotStock WHERE InventoryID = ? ORDER BY Quantity, SpotID FOR UPDATE");
    $stmt->bind_param("i", $inventoryID);
    $stmt->execute();
    $spots = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    $excess = array_sum(array_column($spots, 'Quantity')) - $stock;
    foreach ($spots as $spot) {
        if ($excess <= 0) {
            break;
        }
        $take = min($excess, (int) $spot['Quantity']);
        changeSpot($conn, $spot['SpotID'], $inventoryID, -$take);
        $excess -= $take;
    }
}

// The name a spot gets unless someone renames it: B-2-3 is rack B, bay 2, shelf 3
function defaultSpotCode($shortCode, $kind, $bay, $shelf) {
    return $kind === 'rack' ? "$shortCode-$bay-$shelf" : $shortCode;
}

function addBuilding($conn, $GroupID, $name, $code, $width, $depth, $siteX = 0, $siteY = 0) {
    $stmt = $conn->prepare("INSERT INTO Buildings (GroupID, Name, ShortCode, Width, Depth, SiteX, SiteY) VALUES (?, ?, ?, ?, ?, ?, ?)");
    $stmt->bind_param("issiiii", $GroupID, $name, $code, $width, $depth, $siteX, $siteY);
    $stmt->execute();
    $buildingID = $stmt->insert_id;
    $stmt->close();
    return $buildingID;
}

// $area: name, code, kind, x, y, w, d, bays, shelves, facing, shelfHeight. Creates its spots too.
function addArea($conn, $GroupID, $buildingID, array $area) {
    $code = $area['kind'] === 'zone' ? null : $area['code'];
    $facing = $area['facing'] ?? 'S';
    $height = $area['shelfHeight'] ?? null;
    $stmt = $conn->prepare("INSERT INTO Areas (GroupID, BuildingID, Name, ShortCode, Kind, PosX, PosY, Width, Depth, Bays, Shelves, Facing, ShelfHeight) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    $stmt->bind_param("iisssiiiiiisi", $GroupID, $buildingID, $area['name'], $code, $area['kind'], $area['x'], $area['y'], $area['w'], $area['d'], $area['bays'], $area['shelves'], $facing, $height);
    $stmt->execute();
    $areaID = $stmt->insert_id;
    $stmt->close();
    addSpots($conn, $GroupID, $buildingID, $areaID, $area);
    return $areaID;
}

// Adds the spots an area should have beyond the bays and shelves it already had
function addSpots($conn, $GroupID, $buildingID, $areaID, array $area, $hadBays = 0, $hadShelves = 0) {
    $rows = [];
    $save = function () use (&$rows, $conn, $GroupID, $buildingID, $areaID) {
        if (!$rows) return;
        // The IDs are our own whole numbers; only the codes came from someone
        $one = "($areaID, " . (int) $buildingID . ', ' . (int) $GroupID . ', ?, ?, ?)';
        $stmt = $conn->prepare('INSERT INTO Spots (AreaID, BuildingID, GroupID, Code, Bay, Shelf) VALUES ' . implode(', ', array_fill(0, count($rows), $one)));
        $stmt->bind_param(str_repeat('sii', count($rows)), ...array_merge(...$rows));
        $stmt->execute();
        $stmt->close();
        $rows = [];
    };
    for ($bay = 1; $bay <= $area['bays']; $bay++) {
        for ($shelf = 1; $shelf <= $area['shelves']; $shelf++) {
            if ($bay <= $hadBays && $shelf <= $hadShelves) continue;
            $rows[] = [defaultSpotCode($area['code'], $area['kind'], $bay, $shelf), $bay, $shelf];
            if (count($rows) === 500) $save();
        }
    }
    $save();
}
