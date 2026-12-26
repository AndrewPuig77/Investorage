<?php
// A backup is one compressed file with a line of JSON for each row: everything of one warehouse except the
// accounts and passwords. Restoring gives every row a new number, so a file also fits a different warehouse
// and can never touch someone else's rows.

const BACKUP_VERSION   = 1;
const BACKUP_MOST_READ = 1024 * 1024 * 1024;   // unpacked; a small file can unpack to something endless

// Parents before what points to them. 'id' is the number the database gives, 'code' a text we make ourselves.
// 'refs' => [column => [table, what to do when it isn't there: 'skip' the row, or 'empty' the column]].
// 'from' picks this warehouse's rows, with ? for its number.
const BACKUP_TABLES = [
    'Contacts'         => ['id' => 'ContactID', 'from' => 'WHERE t.GroupID = ?'],
    'Inventory'        => ['id' => 'InventoryID', 'from' => 'WHERE t.GroupID = ?', 'user' => 'User_Id', 'refs' => ['SupplierID' => ['Contacts', 'empty']]],
    'Buildings'        => ['id' => 'BuildingID', 'from' => 'WHERE t.GroupID = ?'],
    'Areas'            => ['id' => 'AreaID', 'from' => 'WHERE t.GroupID = ?', 'refs' => ['BuildingID' => ['Buildings', 'skip']]],
    'Spots'            => ['id' => 'SpotID', 'from' => 'WHERE t.GroupID = ?', 'refs' => ['AreaID' => ['Areas', 'skip'], 'BuildingID' => ['Buildings', 'skip']]],
    'SpotStock'        => ['from' => 'INNER JOIN Spots s ON s.SpotID = t.SpotID WHERE s.GroupID = ?', 'refs' => ['SpotID' => ['Spots', 'skip'], 'InventoryID' => ['Inventory', 'skip']]],
    'Batches'          => ['own' => 'BatchID', 'from' => 'WHERE t.GroupID = ?', 'refs' => ['InventoryID' => ['Inventory', 'skip']]],
    'Orders'           => ['code' => 'OrderID', 'from' => 'INNER JOIN RoleAccess r ON r.UserID = t.UserID WHERE r.GroupID = ?', 'user' => 'UserID', 'refs' => ['ContactID' => ['Contacts', 'empty']]],
    'OrderItems'       => ['own' => 'id', 'from' => 'INNER JOIN Orders o ON o.OrderID = t.OrderID INNER JOIN RoleAccess r ON r.UserID = o.UserID WHERE r.GroupID = ?', 'user' => 'User_Id', 'refs' => ['OrderID' => ['Orders', 'skip']]],
    'ExportOrders'     => ['code' => 'ExportOrderID', 'from' => 'WHERE t.GroupID = ?', 'user' => 'UserID', 'refs' => ['ContactID' => ['Contacts', 'empty']]],
    'ExportOrderItems' => ['own' => 'id', 'from' => 'INNER JOIN ExportOrders e ON e.ExportOrderID = t.ExportOrderID WHERE e.GroupID = ?', 'refs' => ['ExportOrderID' => ['ExportOrders', 'skip']]],
    'Returns'          => ['own' => 'ReturnID', 'from' => 'WHERE t.GroupID = ?', 'user' => 'UserID', 'refs' => ['ExportOrderID' => ['ExportOrders', 'empty'], 'ContactID' => ['Contacts', 'empty']]],
    'RegularOrders'    => ['own' => 'RegularID', 'from' => 'WHERE t.GroupID = ?', 'user' => 'UserID', 'refs' => ['ContactID' => ['Contacts', 'empty']]],
    'ExportBatches'    => ['own' => 'ExportBatchID', 'from' => 'WHERE t.GroupID = ?', 'refs' => ['ExportOrderID' => ['ExportOrders', 'skip']]],
    'PickLists'        => ['id' => 'PickID', 'from' => 'WHERE t.GroupID = ?', 'user' => 'UserID', 'refs' => ['ContactID' => ['Contacts', 'empty']]],
    'PickItems'        => ['from' => 'INNER JOIN PickLists p ON p.PickID = t.PickID WHERE p.GroupID = ?', 'refs' => ['PickID' => ['PickLists', 'skip'], 'InventoryID' => ['Inventory', 'skip']]],
    'PickTakes'        => ['from' => 'INNER JOIN PickLists p ON p.PickID = t.PickID WHERE p.GroupID = ?', 'refs' => ['PickID' => ['PickLists', 'skip'], 'InventoryID' => ['Inventory', 'skip'], 'SpotID' => ['Spots', 'skip']]],
    'StockCounts'      => ['id' => 'CountID', 'from' => 'WHERE t.GroupID = ?', 'user' => 'UserID'],
    'CountLines'       => ['from' => 'INNER JOIN StockCounts c ON c.CountID = t.CountID WHERE c.GroupID = ?', 'user' => 'UserID', 'refs' => ['CountID' => ['StockCounts', 'skip'], 'InventoryID' => ['Inventory', 'skip'], 'SpotID' => ['Spots', 'skip']]],
    'inventory_log'    => ['own' => 'LogID', 'from' => 'INNER JOIN RoleAccess r ON r.UserID = t.User_Id WHERE r.GroupID = ?', 'user' => 'User_Id'],
];

// What to tell the person; nothing has been changed
class BackupProblem extends Exception {}

// Hands the file to $write piece by piece, so a big warehouse doesn't have to fit in memory
function writeBackup($conn, $GroupID, callable $write) {
    $GroupID = (int) $GroupID;
    $zip  = deflate_init(ZLIB_ENCODING_GZIP);
    $line = function (array $row) use ($zip, $write) {
        $text = deflate_add($zip, json_encode($row, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE) . "\n", ZLIB_NO_FLUSH);
        if ($text !== '') $write($text);
    };
    $conn->query("START TRANSACTION WITH CONSISTENT SNAPSHOT");   // one moment in time, while others keep working
    $group  = $conn->query("SELECT GroupName, MapUnit, JoinRole, NOW() AS made FROM WarehouseGroups WHERE GroupID = $GroupID")->fetch_assoc();
    $people = $conn->query("SELECT UserID, email, userName FROM RoleAccess WHERE GroupID = $GroupID")->fetch_all(MYSQLI_ASSOC);
    $line(['app' => 'investorage', 'version' => BACKUP_VERSION, 'people' => $people] + $group);
    $rows = 0;
    foreach (BACKUP_TABLES as $table => $about) {
        $result = $conn->query("SELECT t.* FROM $table t " . str_replace('?', (string) $GroupID, $about['from']), MYSQLI_USE_RESULT);
        while ($row = $result->fetch_assoc()) {
            unset($row['GroupID']);
            $line([$table, $row]);
            $rows++;
        }
        $result->free();
    }
    $line(['end' => $rows]);
    $write(deflate_add($zip, '', ZLIB_FINISH));
    $conn->commit();
    return $rows;
}

// The lines of a backup, checked to be one. Not compressed is fine too.
function backupLines($path) {
    $file = @gzopen($path, 'rb');
    if (!$file) {
        throw new BackupProblem('That file could not be read.');
    }
    $read = 0;
    try {
        while (($text = gzgets($file, 4 * 1024 * 1024)) !== false) {
            $read += strlen($text);
            if ($read > BACKUP_MOST_READ) {
                throw new BackupProblem('That file is too big.');
            }
            $line = json_decode($text, true, 8);
            if (!is_array($line)) {
                throw new BackupProblem('That is not a complete Investorage backup.');
            }
            yield $line;
        }
    } finally {
        gzclose($file);
    }
}

// Empties the warehouse. The activity log is only cleared up to $until.
function clearWarehouse($conn, $GroupID, $until) {
    foreach (array_reverse(BACKUP_TABLES) as $table => $about) {
        $stmt = $conn->prepare("DELETE t FROM $table t {$about['from']}" . ($table === 'inventory_log' ? ' AND t.CreatedAt <= ?' : ''));
        $table === 'inventory_log' ? $stmt->bind_param("is", $GroupID, $until) : $stmt->bind_param("i", $GroupID);
        $stmt->execute();
        $stmt->close();
    }
}

// Puts everything in the file in place of what the warehouse has. Call it inside a transaction.
// Returns [when the backup was made, how many items, how many rows had to be left out].
function restoreBackup($conn, $GroupID, $userID, $path) {
    $lines = backupLines($path);
    $head  = $lines->valid() ? $lines->current() : [];
    $made  = is_string($head['made'] ?? null) ? DateTime::createFromFormat('Y-m-d H:i:s', $head['made']) : false;
    if (($head['app'] ?? '') !== 'investorage' || !$made) {
        throw new BackupProblem('That is not an Investorage backup.');
    }
    if (($head['version'] ?? 0) !== BACKUP_VERSION) {
        throw new BackupProblem('That backup is from a newer version of Investorage.');
    }

    // One restore at a time, and nobody joins or leaves halfway
    $stmt = $conn->prepare("SELECT 1 FROM WarehouseGroups WHERE GroupID = ? FOR UPDATE");
    $stmt->bind_param("i", $GroupID);
    $stmt->execute();
    $stmt->close();

    // The people who are still here keep their name on what they did; the rest goes to whoever restores it
    $stmt = $conn->prepare("SELECT LOWER(email) AS email, UserID FROM RoleAccess WHERE GroupID = ?");
    $stmt->bind_param("i", $GroupID);
    $stmt->execute();
    $here  = array_column($stmt->get_result()->fetch_all(MYSQLI_ASSOC), 'UserID', 'email');
    $stmt->close();
    $users = [];
    foreach (is_array($head['people'] ?? null) ? $head['people'] : [] as $person) {
        if (is_scalar($person['UserID'] ?? null) && is_string($person['email'] ?? null)) {
            $users[$person['UserID']] = $here[strtolower($person['email'])] ?? $userID;
        }
    }

    $made = $made->format('Y-m-d H:i:s');
    clearWarehouse($conn, $GroupID, $made);

    $columns = $inserts = $new = $waiting = [];
    foreach (BACKUP_TABLES as $table => $about) {
        $columns[$table] = array_flip(array_column($conn->query("SHOW COLUMNS FROM $table")->fetch_all(MYSQLI_ASSOC), 'Field'));
    }
    $insert = function ($sql, array $rows) use ($conn, &$inserts) {
        $sql .= implode(', ', array_fill(0, count($rows), '(' . implode(', ', array_fill(0, count($rows[0]), '?')) . ')'));
        $stmt = $inserts[$sql] ??= $conn->prepare($sql);
        $values = array_merge(...array_map('array_values', $rows));
        try {
            $stmt->bind_param(str_repeat('s', count($values)), ...$values);
            $stmt->execute();
        } catch (mysqli_sql_exception $e) {
            if (in_array($e->getCode(), [1205, 1213], true)) throw $e;
            error_log("restoreBackup: " . $e->getMessage());
            throw new BackupProblem('That backup is damaged.');
        }
        return $stmt->insert_id;
    };
    $rows = $skipped = $items = 0;
    $waitingKey = '';
    $end  = null;
    for ($lines->next(); $lines->valid(); $lines->next()) {
        $line = $lines->current();
        if (isset($line['end']) || $end !== null) {
            $end = $end === null ? $line['end'] : -1;   // nothing comes after the end
            continue;
        }
        [$table, $row] = [$line[0] ?? null, $line[1] ?? null];
        if (!is_string($table) || !isset(BACKUP_TABLES[$table]) || !is_array($row)) {
            throw new BackupProblem('That backup is damaged.');
        }
        $rows++;
        $about = BACKUP_TABLES[$table];
        $row   = array_filter(array_intersect_key($row, $columns[$table]), fn($value) => $value === null || is_scalar($value));
        $old   = $row[$about['id'] ?? $about['code'] ?? ''] ?? null;
        unset($row[$about['id'] ?? $about['own'] ?? '']);
        foreach ($about['refs'] ?? [] as $column => [$parent, $missing]) {
            $was = $row[$column] ?? null;
            if ($column === 'SpotID' && $table !== 'SpotStock' && (int) $was === 0) {
                continue;   // not on a shelf
            }
            $row[$column] = $was === null ? null : ($new[$parent][$was] ?? null);
            if ($row[$column] === null && $missing === 'skip') {
                $skipped++;
                continue 2;
            }
        }
        if (isset($about['user'])) {
            $row[$about['user']] = $users[$row[$about['user']] ?? 0] ?? $userID;
        }
        if (isset($row['AssignedTo'])) {
            $row['AssignedTo'] = $users[$row['AssignedTo']] ?? null;
        }
        if (isset($columns[$table]['GroupID']) && $table !== 'inventory_log') {
            $row['GroupID'] = $GroupID;
        }
        if (isset($about['code'])) {
            // The same number can be in use in another warehouse, when this file came from there
            $row[$about['code']] = $code = freeCode($conn, $table, $about['code'], (string) $old);
        }
        // Rows nothing points to are saved many at a time
        $alone = isset($about['id']) || isset($about['code']);
        $key   = "INSERT INTO $table (`" . implode('`, `', array_keys($row)) . "`) VALUES ";
        if ($waiting && ($alone || $key !== $waitingKey || count($waiting) >= 200)) {
            $insert($waitingKey, $waiting);
            $waiting = [];
        }
        if ($alone) {
            $number = $insert($key, [$row]);
        } else {
            $waiting[]  = $row;
            $waitingKey = $key;
        }
        if (isset($about['id'])) {
            $new[$table][$old] = $number;
        } elseif (isset($about['code'])) {
            $new[$table][$old] = $code;
        }
        $items += $table === 'Inventory';
    }
    if ($waiting) {
        $insert($waitingKey, $waiting);
    }
    if ($end !== $rows) {
        throw new BackupProblem('That backup is not complete. Download it again, or use another one.');
    }

    $unit = ($head['MapUnit'] ?? '') === 'm' ? 'm' : 'ft';
    $stmt = $conn->prepare("UPDATE WarehouseGroups SET MapUnit = ? WHERE GroupID = ?");
    $stmt->bind_param("si", $unit, $GroupID);
    $stmt->execute();
    $stmt->close();
    return [$made, $items, $skipped];
}

function freeCode($conn, $table, $column, $code) {
    static $find = [];
    $find[$table] ??= $conn->prepare("SELECT 1 FROM $table WHERE $column = ?");
    if ($code !== '') {
        $find[$table]->bind_param("s", $code);
        $find[$table]->execute();
        if (!$find[$table]->get_result()->num_rows) {
            return $code;
        }
    }
    return ($table === 'Orders' ? 'ORD_' : 'EXP_') . randomCode();
}

// "10M" from the server's settings in bytes; 0 means no limit
function settingBytes($name) {
    $value = trim((string) ini_get($name));
    return (int) $value * (['k' => 1024, 'm' => 1048576, 'g' => 1073741824][strtolower(substr($value, -1))] ?? 1) ?: PHP_INT_MAX;
}
