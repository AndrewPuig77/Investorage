<?php
// Stock counts. Needs spots.php.

// What the system says is in a place right now, without what was already taken for orders that
// haven't been sent. $spotID 0 is stock that isn't in a spot.
function expectedThere($conn, $inventoryID, $spotID) {
    $one = function ($sql, ...$values) use ($conn) {
        $stmt = $conn->prepare($sql);
        $stmt->bind_param(str_repeat('i', count($values)), ...$values);
        $stmt->execute();
        $n = (int) ($stmt->get_result()->fetch_row()[0] ?? 0);
        $stmt->close();
        return $n;
    };
    $there = $spotID
        ? $one("SELECT Quantity FROM SpotStock WHERE InventoryID = ? AND SpotID = ?", $inventoryID, $spotID)
        : $one("SELECT Stock FROM Inventory WHERE InventoryID = ?", $inventoryID) - $one("SELECT COALESCE(SUM(Quantity), 0) FROM SpotStock WHERE InventoryID = ?", $inventoryID);
    return max(0, $there - $one("SELECT COALESCE(SUM(Quantity), 0) FROM PickTakes WHERE InventoryID = ? AND SpotID = ?", $inventoryID, $spotID));
}
