<?php
// Where things are in the warehouse. Inventory.Stock is the total for an item and
// SpotStock says how much of it is in each spot; the rest is "not placed".
// Call these inside a transaction, after locking the item's Inventory row.

const MAP_COLUMNS = 40;
const MAP_ROWS    = 24;
const MAX_BAYS    = 30;
const MAX_SHELVES = 12;

// A spot in this warehouse, locked so the map can't lose it meanwhile, or null
function lockSpot($conn, $spotID, $GroupID) {
    $stmt = $conn->prepare("SELECT SpotID, Code FROM Spots WHERE SpotID = ? AND GroupID = ? FOR UPDATE");
    $stmt->bind_param("ii", $spotID, $GroupID);
    $stmt->execute();
    $spot = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $spot ?: null;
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

// $area: name, short code, kind, x, y, w, h, bays, shelves. Creates its spots too.
function addArea($conn, $GroupID, array $area) {
    [$name, $code, $kind, $x, $y, $w, $h, $bays, $shelves] = $area;
    $stmt = $conn->prepare("INSERT INTO Areas (GroupID, Name, ShortCode, Kind, GridX, GridY, GridW, GridH, Bays, Shelves) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    $stmt->bind_param("isssiiiiii", $GroupID, $name, $code, $kind, $x, $y, $w, $h, $bays, $shelves);
    $stmt->execute();
    $areaID = $stmt->insert_id;
    $stmt->close();
    for ($bay = 1; $bay <= $bays; $bay++) {
        for ($shelf = 1; $shelf <= $shelves; $shelf++) {
            addSpot($conn, $GroupID, $areaID, defaultSpotCode($code, $kind, $bay, $shelf), $bay, $shelf);
        }
    }
    return $areaID;
}

function addSpot($conn, $GroupID, $areaID, $code, $bay, $shelf) {
    $stmt = $conn->prepare("INSERT INTO Spots (AreaID, GroupID, Code, Bay, Shelf) VALUES (?, ?, ?, ?, ?)");
    $stmt->bind_param("iisii", $areaID, $GroupID, $code, $bay, $shelf);
    $stmt->execute();
    $stmt->close();
}
