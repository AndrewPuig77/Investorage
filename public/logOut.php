<?php

require_once __DIR__ . '/includes/bootstrap.php';

// Check if this is a demo account before destroying session
$isDemoAccount = isset($_SESSION['isDemoAccount']) && $_SESSION['isDemoAccount'];
$userId = $_SESSION['userID'] ?? null;
$groupId = $_SESSION['GroupID'] ?? null;

// If it's a demo account, clean it up
if ($isDemoAccount && $userId && $groupId) {
    include 'includes/connection.php';
    
    // Start transaction
    $conn->begin_transaction();
    
    try {
        // Delete all demo data in correct order to avoid foreign key constraints
        
        // 1. Delete inventory log entries
        $stmt = $conn->prepare("DELETE FROM inventory_log WHERE User_Id = ?");
        $stmt->bind_param("i", $userId);
        $stmt->execute();
        $stmt->close();
        
        // 2. Delete inventory items
        $stmt = $conn->prepare("DELETE FROM Inventory WHERE GroupID = ?");
        $stmt->bind_param("i", $groupId);
        $stmt->execute();
        $stmt->close();
        
        // 3. Delete order items
        $stmt = $conn->prepare("DELETE FROM OrderItems WHERE User_Id = ?");
        $stmt->bind_param("i", $userId);
        $stmt->execute();
        $stmt->close();
        
        // 4. Delete orders
        $stmt = $conn->prepare("DELETE FROM Orders WHERE UserID = ?");
        $stmt->bind_param("i", $userId);
        $stmt->execute();
        $stmt->close();
        
        // 5. Delete export order items
        $stmt = $conn->prepare("
            DELETE eoi FROM ExportOrderItems eoi
            INNER JOIN ExportOrders eo ON eoi.ExportOrderID = eo.ExportOrderID
            WHERE eo.UserID = ?
        ");
        $stmt->bind_param("i", $userId);
        $stmt->execute();
        $stmt->close();
        
        // 6. Delete export orders
        $stmt = $conn->prepare("DELETE FROM ExportOrders WHERE UserID = ?");
        $stmt->bind_param("i", $userId);
        $stmt->execute();
        $stmt->close();
        
        // The pick lists and the warehouse map
        foreach ([
            "DELETE t FROM PickTakes t INNER JOIN PickLists p ON p.PickID = t.PickID WHERE p.GroupID = ?",
            "DELETE i FROM PickItems i INNER JOIN PickLists p ON p.PickID = i.PickID WHERE p.GroupID = ?",
            "DELETE FROM PickLists WHERE GroupID = ?",
            "DELETE l FROM CountLines l INNER JOIN StockCounts c ON c.CountID = l.CountID WHERE c.GroupID = ?",
            "DELETE FROM StockCounts WHERE GroupID = ?",
            "DELETE FROM Contacts WHERE GroupID = ?",
            "DELETE FROM Batches WHERE GroupID = ?",
            "DELETE FROM ExportBatches WHERE GroupID = ?",
            "DELETE ss FROM SpotStock ss INNER JOIN Spots s ON ss.SpotID = s.SpotID WHERE s.GroupID = ?",
            "DELETE FROM Spots WHERE GroupID = ?",
            "DELETE FROM Areas WHERE GroupID = ?",
            "DELETE FROM Buildings WHERE GroupID = ?",
        ] as $mapQuery) {
            $stmt = $conn->prepare($mapQuery);
            $stmt->bind_param("i", $groupId);
            $stmt->execute();
            $stmt->close();
        }

        // 7. Delete the user and the sample colleagues
        $stmt = $conn->prepare("DELETE FROM RoleAccess WHERE GroupID = ?");
        $stmt->bind_param("i", $groupId);
        $stmt->execute();
        $stmt->close();
        
        // 8. Delete warehouse group (since it's demo-specific)
        $stmt = $conn->prepare("DELETE FROM WarehouseGroups WHERE GroupID = ?");
        $stmt->bind_param("i", $groupId);
        $stmt->execute();
        $stmt->close();
        
        // Commit all deletions
        $conn->commit();
        $conn->close();
        
    } catch (Exception $e) {
        // Rollback on error
        $conn->rollback();
        error_log("Failed to clean up demo account: " . $e->getMessage());
    }
}

/// Destroy session, including the browser's session cookie
session_unset();
session_destroy();
$cookie = session_get_cookie_params();
setcookie(session_name(), '', [
    'expires'  => time() - 3600,
    'path'     => $cookie['path'],
    'secure'   => $cookie['secure'],
    'httponly' => $cookie['httponly'],
    'samesite' => $cookie['samesite'] ?: 'Lax',
]);

include 'includes/indexElements.php';
echo $license;
?>
<html lang="en">
<head>
  <?php echo $head; ?>
  <title>Signed out | Investorage</title>
</head>
<body class="new">
<div class="auth">
  <div class="auth-side">
    <header><?php echo $brand('index.php'); ?></header>
    <main class="auth-box">
      <h1>You're signed out</h1>
      <p><?php echo $isDemoAccount ? 'The demo warehouse and everything in it has been deleted. Start a fresh one any time.' : 'See you next time.'; ?></p>
      <a href="logIn.php" class="btn btn-primary btn-lg" style="margin-top: 24px">Log in again</a>
      <?php if ($isDemoAccount): ?><a href="actions/createDemoAccount.php" class="btn btn-secondary">Start a new demo</a><?php endif; ?>
      <a href="index.php" class="btn btn-secondary">Home page</a>
    </main>
  </div>
  <div class="auth-art" aria-hidden="true"><div><canvas class="detail" data-object="box"></canvas></div></div>
</div>
<?php echo $scripts3d; ?>
</body>
</html>
