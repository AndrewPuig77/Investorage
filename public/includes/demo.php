<?php
// Demo warehouses are thrown away: when the visitor signs out, or a day after they were last here.
require_once __DIR__ . '/backup.php';

const DEMO_HOURS = 24;

// Everything of a warehouse, and the warehouse itself. Call it inside a transaction.
function deleteWarehouse($conn, $GroupID) {
    clearWarehouse($conn, $GroupID, '9999-12-31 23:59:59');
    foreach (['Activity', 'Photos', 'SavedSearches', 'Imports', 'ImportDrafts', 'RoleAccess', 'WarehouseGroups'] as $table) {
        $stmt = $conn->prepare("DELETE FROM $table WHERE GroupID = ?");
        $stmt->bind_param("i", $GroupID);
        $stmt->execute();
        $stmt->close();
    }
}

function deleteDemo($conn, $GroupID, $onlyOld = false) {
    try {
        $conn->query("SET TRANSACTION ISOLATION LEVEL READ COMMITTED");
        $conn->begin_transaction();
        $stmt = $conn->prepare("SELECT 1 FROM WarehouseGroups WHERE GroupID = ? AND DemoSeenAt IS NOT NULL" . ($onlyOld ? " AND DemoSeenAt < NOW() - INTERVAL " . DEMO_HOURS . " HOUR" : "") . " FOR UPDATE");
        $stmt->bind_param("i", $GroupID);
        $stmt->execute();
        $found = $stmt->get_result()->num_rows > 0;
        $stmt->close();
        if ($found) {
            deleteWarehouse($conn, $GroupID);
        }
        $conn->commit();
        return $found;
    } catch (mysqli_sql_exception $e) {
        $conn->rollback();
        error_log("deleteDemo: " . $e->getMessage());
        return false;
    }
}

// Whoever starts a demo clears a few that were left behind
function deleteOldDemos($conn, $most = 3) {
    $old = $conn->query("SELECT GroupID FROM WarehouseGroups WHERE DemoSeenAt < NOW() - INTERVAL " . DEMO_HOURS . " HOUR ORDER BY DemoSeenAt LIMIT " . (int) $most);
    foreach ($old->fetch_all(MYSQLI_ASSOC) as $row) {
        deleteDemo($conn, (int) $row['GroupID'], true);
    }
}
