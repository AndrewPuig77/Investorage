<?php
// What customers send back. Needs picking.php.
const RETURN_REASONS = ['Not needed any more', 'Arrived damaged', 'Doesn\'t work', 'Wrong item sent', 'Too many sent', 'Other'];

// What was on an order that was sent, and how many of each came back so far. Here says if the item still exists.
function returnable($conn, $GroupID, $orderID) {
    return pickRows($conn, "
        SELECT x.SKU, MAX(i.Name) AS Name, MAX(i.InventoryID) IS NOT NULL AS Here, SUM(x.QuantityExported) AS Sent,
               (SELECT COALESCE(SUM(r.Quantity), 0) FROM Returns r WHERE r.ExportOrderID = x.ExportOrderID AND r.GroupID = ? AND r.SKU = x.SKU) AS Back
        FROM ExportOrderItems x LEFT JOIN Inventory i ON i.SKU = x.SKU AND i.GroupID = ? WHERE x.ExportOrderID = ? GROUP BY x.ExportOrderID, x.SKU ORDER BY MIN(x.id)", "iis", $GroupID, $GroupID, $orderID);
}
