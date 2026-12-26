<?php
// createDemoAccount.php
require_once __DIR__ . '/../includes/bootstrap.php';
include '../includes/connection.php';

// Generate unique demo account credentials
$demoEmail = 'demo_' . randomCode() . '@investorage.com';
$demoPassword = 'demo123'; // Simple password for demo
$demoFirstName = 'Demo';
$demoLastName = 'User';
$demoUserName = 'Demo User';
$demoRole = 'Admin'; // Give full access for testing
$date = date("Y-m-d");

// Create a demo warehouse group
$demoGroupName = 'Demo Warehouse ' . randomCode();
$demoGroupPassword = 'demo';

// Start transaction for data consistency
$conn->begin_transaction();

try {
    // 1. Create warehouse group
    $stmt = $conn->prepare("INSERT INTO WarehouseGroups (GroupName, GroupPassword) VALUES (?, ?)");
    $hashedGroupPassword = password_hash($demoGroupPassword, PASSWORD_DEFAULT);
    $stmt->bind_param("ss", $demoGroupName, $hashedGroupPassword);
    $stmt->execute();
    $GroupID = $stmt->insert_id;
    $stmt->close();

    // 2. Create demo user account
    $stmt = $conn->prepare("INSERT INTO RoleAccess (email, entryDate, FirstName, LastName, password, Role, userName, GroupID) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
    $hashedPassword = password_hash($demoPassword, PASSWORD_DEFAULT);
    $stmt->bind_param("sssssssi", $demoEmail, $date, $demoFirstName, $demoLastName, $hashedPassword, $demoRole, $demoUserName, $GroupID);
    $stmt->execute();
    $User_Id = $stmt->insert_id;
    $stmt->close();

    // 3. Add sample inventory items
    $inventoryItems = [
        ['SKU001', 'Laptop Dell XPS 15', 'Electronics', 'High-performance laptop with 16GB RAM', 1299.99, 25, 5, 'In-Stock'],
        ['SKU002', 'Office Chair Ergonomic', 'Furniture', 'Adjustable height ergonomic office chair', 349.99, 50, 10, 'In-Stock'],
        ['SKU003', 'Wireless Mouse Logitech', 'Electronics', 'Bluetooth wireless mouse with precision tracking', 49.99, 100, 20, 'In-Stock'],
        ['SKU004', 'Standing Desk 60"', 'Furniture', 'Electric height adjustable standing desk', 599.99, 15, 3, 'In-Stock'],
        ['SKU005', 'USB-C Hub 7-in-1', 'Electronics', 'Multi-port USB-C hub with HDMI', 79.99, 75, 15, 'In-Stock'],
        ['SKU006', 'Monitor 27" 4K', 'Electronics', '4K UHD monitor with HDR support', 399.99, 8, 5, 'In-Stock'],
        ['SKU007', 'Desk Lamp LED', 'Furniture', 'Adjustable LED desk lamp with dimmer', 44.99, 60, 10, 'In-Stock'],
        ['SKU008', 'Webcam 1080p', 'Electronics', 'Full HD webcam with built-in microphone', 89.99, 3, 5, 'In-Stock'],
        ['SKU009', 'Keyboard Mechanical', 'Electronics', 'RGB mechanical gaming keyboard', 129.99, 40, 10, 'In-Stock'],
        ['SKU010', 'Office Supplies Kit', 'Supplies', 'Complete office supplies starter kit', 29.99, 200, 50, 'In-Stock']
    ];

    $stmt = $conn->prepare("INSERT INTO Inventory (SKU, Name, Category, Description, SalesPrice, CostPrice, Stock, LowStockWarning, Status, GroupID, User_Id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    
    foreach ($inventoryItems as $item) {
        $cost = round($item[4] * 0.62, 2); // sample cost, below the selling price
        $stmt->bind_param("ssssddiisii", $item[0], $item[1], $item[2], $item[3], $item[4], $cost, $item[5], $item[6], $item[7], $GroupID, $User_Id);
        $stmt->execute();
        
        // Log the addition
        $logStmt = $conn->prepare("INSERT INTO inventory_log (SKU, ChangeType, OldValue, NewValue, CreatedAt, User_Id) VALUES (?, 'add', 'N/A', ?, NOW(), ?)");
        $newValue = "Added item: {$item[1]}, stock={$item[5]}";
        $logStmt->bind_param("ssi", $item[0], $newValue, $User_Id);
        $logStmt->execute();
        $logStmt->close();
    }
    $stmt->close();

    // 4. Create sample import orders (pending)
    $orderID1 = 'ORD_DEMO_' . randomCode();
    $orderID2 = 'ORD_DEMO_' . randomCode();
    
    // First import order
    $orderItems1 = [
        ['SKU011', 'Printer Laser Color', 'Electronics', 'Color laser printer with WiFi', 449.99, 10, 2, 'Ordered'],
        ['SKU012', 'Paper Ream A4', 'Supplies', '500 sheets premium white paper', 9.99, 200, 50, 'Ordered'],
        ['SKU013', 'Toner Cartridge Set', 'Supplies', 'CMYK toner cartridge set', 189.99, 20, 5, 'Ordered']
    ];
    // Totals come from the lines, so the orders list and the order itself agree
    $orderTotal = fn($items) => round(array_sum(array_map(fn($item) => $item[4] * $item[5], $items)), 2);
    $stmt = $conn->prepare("INSERT INTO Orders (OrderID, OrderDate, OrderStatus, ExpectedDeliveryDate, TotalAmount, UserID) VALUES (?, NOW(), 'pending', DATE_ADD(NOW(), INTERVAL 7 DAY), ?, ?)");
    $totalAmount1 = $orderTotal($orderItems1);
    $stmt->bind_param("sdi", $orderID1, $totalAmount1, $User_Id);
    $stmt->execute();
    $stmt->close();

    // Add items to first order
    $stmt = $conn->prepare("INSERT INTO OrderItems (OrderID, SKU, Name, Category, Description, SalesPrice, Stock, LowStockWarning, Status, User_Id, Quantity) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    foreach ($orderItems1 as $item) {
        $stmt->bind_param("sssssdissii", $orderID1, $item[0], $item[1], $item[2], $item[3], $item[4], $item[5], $item[6], $item[7], $User_Id, $item[5]);
        $stmt->execute();
    }
    $stmt->close();

    // Second import order (completed)
    $orderID3 = 'ORD_DEMO_COMPLETE_' . randomCode();
    $stmt = $conn->prepare("INSERT INTO Orders (OrderID, OrderDate, OrderStatus, ExpectedDeliveryDate, DateCompleted, TotalAmount, UserID) VALUES (?, DATE_SUB(NOW(), INTERVAL 5 DAY), 'complete', DATE_SUB(NOW(), INTERVAL 2 DAY), DATE_SUB(NOW(), INTERVAL 2 DAY), ?, ?)");
    $orderItems3 = [
        ['SKU003', 'Wireless Mouse Logitech', 'Electronics', 'Bluetooth wireless mouse with precision tracking', 49.99, 20, 20, 'In-Stock'],
        ['SKU007', 'Desk Lamp LED', 'Furniture', 'Adjustable LED desk lamp with dimmer', 44.99, 15, 10, 'In-Stock']
    ];
    $totalAmount2 = $orderTotal($orderItems3);
    $stmt->bind_param("sdi", $orderID3, $totalAmount2, $User_Id);
    $stmt->execute();
    $stmt->close();

    $stmt = $conn->prepare("INSERT INTO OrderItems (OrderID, SKU, Name, Category, Description, SalesPrice, Stock, LowStockWarning, Status, User_Id, Quantity) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    foreach ($orderItems3 as $item) {
        $stmt->bind_param("sssssdissii", $orderID3, $item[0], $item[1], $item[2], $item[3], $item[4], $item[5], $item[6], $item[7], $User_Id, $item[5]);
        $stmt->execute();
    }
    $stmt->close();

    // 5. Create sample export orders
    $exportOrderID = 'EXP_DEMO_' . randomCode();
    $stmt = $conn->prepare("INSERT INTO ExportOrders (ExportOrderID, ExportDate, Destination, ExportedBy, UserID, GroupID, TotalItems, TotalValue) VALUES (?, DATE_SUB(NOW(), INTERVAL 3 DAY), ?, ?, ?, ?, ?, ?)");
    $destination = 'Branch Office - New York';
    $totalItems = 15;
    $totalValue = 6999.85; // 5 laptops and 10 mice
    $stmt->bind_param("sssiiid", $exportOrderID, $destination, $demoUserName, $User_Id, $GroupID, $totalItems, $totalValue);
    $stmt->execute();
    $stmt->close();

    // Add export order items
    $exportItems = [
        ['SKU001', 'Electronics', 5],
        ['SKU003', 'Electronics', 10]
    ];

    $stmt = $conn->prepare("INSERT INTO ExportOrderItems (ExportOrderID, SKU, Category, QuantityExported) VALUES (?, ?, ?, ?)");
    foreach ($exportItems as $item) {
        $stmt->bind_param("sssi", $exportOrderID, $item[0], $item[1], $item[2]);
        $stmt->execute();
    }
    $stmt->close();

    // 6. A small site: a main warehouse with racks of different heights, and a smaller store beside it
    include '../includes/spots.php';
    $feet = fn($n) => (int) round($n * 30.48);
    $sites = [
        // name, code, width, depth, place on the plot, what stands in it; all in feet
        ['Main warehouse', 'MAIN', 84, 50, 0, 0, [
            // name, code, kind, x, y, width, depth, bays, shelves, front
            ['Electronics', '', 'zone', 3, 3, 40, 14, 0, 0, 'S'],
            ['Rack A', 'A', 'rack', 6, 6, 32, 3.5, 4, 3, 'S'],
            ['Rack B', 'B', 'rack', 6, 21, 32, 3.5, 3, 3, 'S'],
            ['Rack C', 'C', 'rack', 6, 36, 32, 3.5, 3, 5, 'S'],
            ['Loading dock', 'DOCK', 'open', 58, 3, 22, 14, 1, 1, 'S'],
            ['Packing table', 'PACK', 'open', 58, 34, 16, 8, 1, 1, 'S'],
        ]],
        ['East store', 'EAST', 46, 38, 104, 6, [
            ['Rack A', 'A', 'rack', 5, 5, 24, 3.5, 3, 8, 'S'],
            ['Rack B', 'B', 'rack', 5, 20, 24, 3.5, 3, 2, 'S'],
            ['Bulk floor', 'BULK', 'open', 34, 5, 9, 26, 1, 1, 'S'],
        ]],
    ];
    foreach ($sites as [$name, $code, $width, $depth, $x, $y, $areas]) {
        $buildingID = addBuilding($conn, $GroupID, $name, $code, $feet($width), $feet($depth), $feet($x), $feet($y));
        foreach ($areas as [$name, $code, $kind, $x, $y, $width, $depth, $bays, $shelves, $facing]) {
            addArea($conn, $GroupID, $buildingID, ['name' => $name, 'code' => $code, 'kind' => $kind, 'x' => $feet($x), 'y' => $feet($y),
                'w' => $feet($width), 'd' => $feet($depth), 'bays' => $bays, 'shelves' => $shelves, 'facing' => $facing]);
        }
    }
    $places = [
        ['SKU001', 'MAIN-A-1-1', 25], ['SKU006', 'MAIN-A-2-1', 8], ['SKU003', 'MAIN-A-1-2', 60], ['SKU003', 'EAST-A-1-7', 40],
        ['SKU005', 'MAIN-A-3-2', 75], ['SKU008', 'MAIN-A-3-3', 3], ['SKU009', 'MAIN-A-4-2', 40],
        ['SKU002', 'MAIN-B-1-1', 30], ['SKU002', 'MAIN-DOCK', 20], ['SKU004', 'MAIN-B-2-1', 15], ['SKU007', 'MAIN-B-2-3', 60],
        ['SKU010', 'MAIN-C-2-1', 100], ['SKU010', 'MAIN-C-2-4', 20], ['SKU010', 'EAST-A-2-3', 50], // 30 left to put away
    ];
    $stmt = $conn->prepare("
        INSERT INTO SpotStock (SpotID, InventoryID, Quantity)
        SELECT s.SpotID, i.InventoryID, ? FROM Spots s
        INNER JOIN Buildings b ON b.BuildingID = s.BuildingID
        INNER JOIN Inventory i ON i.GroupID = s.GroupID
        WHERE s.GroupID = ? AND CONCAT(b.ShortCode, '-', s.Code) = ? AND i.SKU = ?
    ");
    foreach ($places as [$sku, $code, $quantity]) {
        $stmt->bind_param("iiss", $quantity, $GroupID, $code, $sku);
        $stmt->execute();
    }
    $stmt->close();

    // Commit transaction
    $conn->commit();

    // Auto-login the demo user
    // New session ID on sign-in, so an ID planted before login is useless
    session_regenerate_id(true);
    $_SESSION["email"] = $demoEmail;
    $_SESSION["userName"] = $demoUserName;
    $_SESSION["userID"] = $User_Id;
    $_SESSION["Role"] = $demoRole;
    $_SESSION["GroupID"] = $GroupID;
    $_SESSION["isDemoAccount"] = true; // Flag for demo account

    // Redirect to active home with success message
    header("Location: ../activeHome.php?demo=1");
    exit();

} catch (Exception $e) {
    // Rollback on error
    $conn->rollback();
    error_log("Demo account creation failed: " . $e->getMessage());
    header("Location: ../index.php?error=" . urlencode("Failed to create demo account. Please try again."));
    exit();
}

$conn->close();
?>