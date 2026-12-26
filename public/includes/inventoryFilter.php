<?php
// What the inventory list shows, from its filters. Needs spots.php and codes.php.

// $query has search, category, status, stock (low) and supplier. Returns [condition, types, values].
function inventoryFilter($conn, $GroupID, array $query) {
    $where  = 'GroupID = ?';
    $types  = 'i';
    $values = [$GroupID];
    $search = trim($query['search'] ?? '');
    if ($search !== '') {
        // The name of a spot finds what is in it
        $spotIDs = array_map('intval', array_column(findSpots($conn, $GroupID, $search), 'SpotID'));
        $inSpot  = $spotIDs ? ' OR InventoryID IN (SELECT InventoryID FROM SpotStock WHERE SpotID IN (' . implode(',', $spotIDs) . '))' : '';
        $where  .= " AND (Name LIKE ? OR Category LIKE ? OR SKU LIKE ? OR Description LIKE ? OR Barcode = ? OR Barcode = ?$inSpot)";
        $like    = '%' . addcslashes($search, '\\%_') . '%';
        $types  .= 'ssssss';
        array_push($values, $like, $like, $like, $like, ...array_slice(codeParams($search), 1));
    }
    foreach (['category' => 'Category', 'status' => 'Status'] as $key => $column) {
        if (($query[$key] ?? '') === '') continue;
        $where   .= " AND $column = ?";
        $types   .= 's';
        $values[] = $query[$key];
    }
    if (($supplier = max(0, (int) ($query['supplier'] ?? 0)))) {
        $where   .= ' AND SupplierID = ?';
        $types   .= 'i';
        $values[] = $supplier;
    }
    if (($query['stock'] ?? '') === 'low') {
        $where .= ' AND Stock <= LowStockWarning + 10';
    }
    return [$where, $types, $values];
}
