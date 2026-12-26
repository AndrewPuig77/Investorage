<?php
// createDemoAccount.php
require_once __DIR__ . '/../includes/bootstrap.php';
include '../includes/connection.php';
include '../includes/demo.php';
include '../includes/tries.php';

// Each demo is a whole warehouse, so nobody gets to start hundreds. A second go after a clash is the same demo.
if (!isset($_GET['try']) || !isset($_SESSION['demoTry'])) {
    if ($wait = waitToTry($conn, 'demo', ['from|' . visitorPlace() => 15, 'all' => 150], 60)) {
        header("Location: ../logIn.php?busy=" . $wait);
        exit();
    }
    $_SESSION['demoTry'] = true;
}
deleteOldDemos($conn);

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
    $stmt = $conn->prepare("INSERT INTO WarehouseGroups (GroupName, GroupPassword, DemoSeenAt) VALUES (?, ?, NOW())");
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

    // The people it buys from and sells to
    include '../includes/contacts.php';
    $contacts = [];
    $stmt = $conn->prepare("UPDATE Contacts SET Email = ?, Phone = ?, Address = ?, Notes = ? WHERE ContactID = ?");
    foreach ([
        ['supplier', 'Bright Electronics', 'orders@bright.example', '555 0101', "12 Harbor Road\nNewark, NJ 07102", 'Order before noon for next-day dispatch.'],
        ['supplier', 'Paper & Print Co.', 'sales@paperprint.example', '555 0102', "8 Mill Street\nTrenton, NJ 08608", ''],
        ['customer', 'Branch Office - New York', 'newyork@branch.example', '555 0103', "350 Fifth Avenue\nNew York, NY 10118", 'Deliver to the back entrance.'],
        ['customer', 'Riverside Office', 'desk@riverside.example', '555 0104', "41 River Street\nHoboken, NJ 07030", ''],
    ] as [$kind, $name, $email, $phone, $address, $notes]) {
        $contacts[$name] = contactNamed($conn, $GroupID, $kind, $name);
        $stmt->bind_param("ssssi", $email, $phone, $address, $notes, $contacts[$name]);
        $stmt->execute();
    }
    $stmt->close();
    ['Bright Electronics' => $electronics, 'Paper & Print Co.' => $paper, 'Branch Office - New York' => $newYork, 'Riverside Office' => $riverside] = $contacts;

    // Two colleagues, to try out the team page with. Nobody can log in as them.
    $stmt = $conn->prepare("INSERT INTO RoleAccess (email, entryDate, FirstName, LastName, password, Role, userName, GroupID) VALUES (?, ?, ?, ?, '', ?, ?, ?)");
    foreach ([['Sam', 'Rivera', 'Manager'], ['Alex', 'Kim', 'Floor']] as [$first, $last, $role]) {
        $email = strtolower($first) . '_' . randomCode() . '@investorage.example';
        $full  = "$first $last";
        $stmt->bind_param("ssssssi", $email, $date, $first, $last, $role, $full, $GroupID);
        $stmt->execute();
    }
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

    $stmt = $conn->prepare("INSERT INTO Inventory (SKU, Name, Category, Description, SalesPrice, CostPrice, Stock, LowStockWarning, Status, GroupID, User_Id, SupplierID) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    
    foreach ($inventoryItems as $item) {
        $cost = round($item[4] * 0.62, 2); // sample cost, below the selling price
        $supplierID = ['Electronics' => $electronics, 'Supplies' => $paper][$item[2]] ?? null;
        $stmt->bind_param("ssssddiisiii", $item[0], $item[1], $item[2], $item[3], $item[4], $cost, $item[5], $item[6], $item[7], $GroupID, $User_Id, $supplierID);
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
    $stmt = $conn->prepare("INSERT INTO Orders (OrderID, OrderDate, OrderStatus, ExpectedDeliveryDate, TotalAmount, UserID, ContactID) VALUES (?, NOW(), 'pending', DATE_ADD(NOW(), INTERVAL 7 DAY), ?, ?, ?)");
    $totalAmount1 = $orderTotal($orderItems1);
    $stmt->bind_param("sdii", $orderID1, $totalAmount1, $User_Id, $paper);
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
    $stmt = $conn->prepare("INSERT INTO Orders (OrderID, OrderDate, OrderStatus, ExpectedDeliveryDate, DateCompleted, TotalAmount, UserID, ContactID) VALUES (?, DATE_SUB(NOW(), INTERVAL 5 DAY), 'complete', DATE_SUB(NOW(), INTERVAL 2 DAY), DATE_SUB(NOW(), INTERVAL 2 DAY), ?, ?, ?)");
    $orderItems3 = [
        ['SKU003', 'Wireless Mouse Logitech', 'Electronics', 'Bluetooth wireless mouse with precision tracking', 49.99, 20, 20, 'In-Stock'],
        ['SKU007', 'Desk Lamp LED', 'Furniture', 'Adjustable LED desk lamp with dimmer', 44.99, 15, 10, 'In-Stock']
    ];
    $totalAmount2 = $orderTotal($orderItems3);
    $stmt->bind_param("sdii", $orderID3, $totalAmount2, $User_Id, $electronics);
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
    $stmt = $conn->prepare("INSERT INTO ExportOrders (ExportOrderID, ExportDate, Destination, ExportedBy, UserID, GroupID, TotalItems, TotalValue, ContactID) VALUES (?, DATE_SUB(NOW(), INTERVAL 3 DAY), ?, ?, ?, ?, ?, ?, ?)");
    $destination = 'Branch Office - New York';
    $totalItems = 15;
    $totalValue = 6999.85; // 5 laptops and 10 mice
    $stmt->bind_param("sssiiidi", $exportOrderID, $destination, $demoUserName, $User_Id, $GroupID, $totalItems, $totalValue, $newYork);
    $stmt->execute();
    $stmt->close();

    // Add export order items
    $exportItems = [
        ['SKU001', 'Electronics', 5, 1299.99],
        ['SKU003', 'Electronics', 10, 49.99]
    ];

    $stmt = $conn->prepare("INSERT INTO ExportOrderItems (ExportOrderID, SKU, Category, QuantityExported, Price) VALUES (?, ?, ?, ?, ?)");
    foreach ($exportItems as $item) {
        $stmt->bind_param("sssid", $exportOrderID, $item[0], $item[1], $item[2], $item[3]);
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
    // Looked up first: INSERT ... SELECT would lock rows of other warehouses while it searches
    $lookUp = function ($sql) use ($conn, $GroupID) {
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("i", $GroupID);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $rows;
    };
    $spotIDs = array_column($lookUp("SELECT s.SpotID, CONCAT(b.ShortCode, '-', s.Code) AS Code FROM Spots s INNER JOIN Buildings b ON b.BuildingID = s.BuildingID WHERE s.GroupID = ?"), 'SpotID', 'Code');
    $items   = array_column($lookUp("SELECT InventoryID, SKU, Name FROM Inventory WHERE GroupID = ?"), null, 'SKU');
    $stmt = $conn->prepare("INSERT INTO SpotStock (SpotID, InventoryID, Quantity) VALUES (?, ?, ?)");
    foreach ($places as [$sku, $code, $quantity]) {
        $stmt->bind_param("iii", $spotIDs[$code], $items[$sku]['InventoryID'], $quantity);
        $stmt->execute();
    }
    $stmt->close();

    // 7. An order someone still has to collect
    $stmt = $conn->prepare("INSERT INTO PickLists (GroupID, Destination, UserID, ContactID) VALUES (?, 'Riverside Office', ?, ?)");
    $stmt->bind_param("iii", $GroupID, $User_Id, $riverside);
    $stmt->execute();
    $pickID = $stmt->insert_id;
    $stmt->close();
    $stmt = $conn->prepare("INSERT INTO PickItems (PickID, InventoryID, SKU, Name, Quantity) VALUES (?, ?, ?, ?, ?)");
    foreach (['SKU001' => 2, 'SKU002' => 4, 'SKU005' => 10, 'SKU007' => 6, 'SKU009' => 5, 'SKU010' => 24] as $sku => $quantity) {
        $stmt->bind_param("iissi", $pickID, $items[$sku]['InventoryID'], $sku, $items[$sku]['Name'], $quantity);
        $stmt->execute();
    }
    $stmt->close();

    // 8. Supplies with a batch and a date: one expired, one that has to go soon
    include '../includes/batches.php';
    foreach ([['SKU010', 'KIT-2406', -12, 6], ['SKU010', 'KIT-2411', 18, 54], ['SKU010', 'KIT-2502', 210, 140], ['SKU005', 'HUB-A7', null, 75]] as [$sku, $code, $days, $quantity]) {
        addBatch($conn, $GroupID, $items[$sku]['InventoryID'], $code, $days === null ? null : date('Y-m-d', strtotime(localToday() . " $days days")), $quantity);
    }

    // Commit transaction
    $conn->commit();

    // Auto-login the demo user
    // New session ID on sign-in, so an ID planted before login is useless
    session_regenerate_id(true);
    unset($_SESSION["mark"], $_SESSION["demoTry"]);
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
    // Visitors starting a demo at the same moment can get in each other's way: have another go
    $try = (int) (is_string($_GET['try'] ?? null) ? $_GET['try'] : 0);
    if ($e instanceof mysqli_sql_exception && in_array($e->getCode(), [1213, 1205], true) && $try >= 0 && $try < 4) {
        usleep(random_int(50, 300) * 1000);
        header("Location: createDemoAccount.php?try=" . ($try + 1));
        exit();
    }
    error_log("Demo account creation failed: " . $e->getMessage());
    header("Location: ../index.php?error=" . urlencode("Failed to create demo account. Please try again."));
    exit();
}

$conn->close();
?>