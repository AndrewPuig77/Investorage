<?php
// Finds an incoming order the signed-in user may open or change, or null.
// The order must be placed by someone in the user's warehouse; staff only reach
// their own orders. Call this before reading or changing an order or its items.
function findAccessibleOrder($conn, $orderID) {
    if (!isset($_SESSION['userID'], $_SESSION['GroupID']) || !is_string($orderID) || $orderID === '') {
        return null;
    }
    $sql = "
        SELECT o.* FROM Orders o
        INNER JOIN RoleAccess r ON o.UserID = r.UserID
        WHERE o.OrderID = ? AND r.GroupID = ?
    ";
    if (strtolower($_SESSION['Role'] ?? '') === 'admin') {
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("si", $orderID, $_SESSION['GroupID']);
    } else {
        $stmt = $conn->prepare($sql . " AND o.UserID = ?");
        $stmt->bind_param("sii", $orderID, $_SESSION['GroupID'], $_SESSION['userID']);
    }
    $stmt->execute();
    $order = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $order ?: null;
}
