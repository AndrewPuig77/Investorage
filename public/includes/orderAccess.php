<?php
// Finds an incoming order the signed-in user may open or change, or null.
// The order must be placed by someone in the user's warehouse; roles without 'anyOrder' only
// reach their own. Call this before reading or changing an order or its items.
function findAccessibleOrder($conn, $orderID) {
    if (!isset($_SESSION['userID'], $_SESSION['GroupID']) || !is_string($orderID) || $orderID === '') {
        return null;
    }
    $sql = "
        SELECT o.*, c.Name AS Supplier, c.Email AS SupplierEmail, c.Phone AS SupplierPhone, c.Address AS SupplierAddress FROM Orders o
        LEFT JOIN Contacts c ON c.ContactID = o.ContactID
        INNER JOIN RoleAccess r ON o.UserID = r.UserID
        WHERE o.OrderID = ? AND r.GroupID = ?
    ";
    if (can('anyOrder')) {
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
