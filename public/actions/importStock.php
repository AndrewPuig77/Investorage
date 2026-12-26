<?php
// importStock.php - a spreadsheet of stock, in three steps: do=read keeps the file and shows it on stockImport.php,
// do=check looks again with other choices, do=import saves it. do=undo takes a whole import back.
require_once __DIR__ . '/../includes/bootstrap.php';
include '../includes/connection.php';
include '../includes/spots.php';
include '../includes/batches.php';
include '../includes/orderRules.php';
include '../includes/codes.php';
include '../includes/contacts.php';
include '../includes/csv.php';
include '../includes/undo.php';
include '../includes/importing.php';

if (!isset($_SESSION["userID"], $_SESSION["GroupID"])) {
    header("Location: ../logIn.php");
    exit();
}
$User_Id = (int) $_SESSION["userID"];
$GroupID = (int) $_SESSION["GroupID"];
$text    = fn($key) => is_string($_POST[$key] ?? null) ? $_POST[$key] : '';
$do      = $_SERVER['REQUEST_METHOD'] === 'POST' ? $text('do') : 'none';
@set_time_limit(300);
@ini_set('memory_limit', '512M');

function toImport(array $query) {
    header("Location: ../stockImport.php?" . http_build_query($query));
    exit();
}
$run = function ($sql, array $values = []) use ($conn) {
    $stmt = $conn->prepare($sql);
    if ($values) {
        $values = array_values($values);
        $stmt->bind_param(implode('', array_map(fn($value) => is_int($value) ? 'i' : (is_float($value) ? 'd' : 's'), $values)), ...$values);
    }
    $stmt->execute();
    return $stmt;
};

if ($do === 'read') {
    $file = $_FILES['stockFile'] ?? null;
    if (in_array($file['error'] ?? null, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
        toImport(['error' => 'That file is bigger than the website accepts. Split it into smaller files.']);
    }
    if (!uploadedFile('stockFile')) {
        toImport(['error' => 'Choose a spreadsheet to import.']);
    }
    try {
        $name  = is_string($file['name']) && mb_check_encoding($file['name'], 'UTF-8') ? mb_substr(basename($file['name']), 0, 150) : 'Spreadsheet';
        $sheet = readStockFile($file['tmp_name'], $name);
    } catch (RuntimeException $e) {
        toImport(['error' => $e->getMessage()]);
    }
    toImport(['draft' => saveDraft($conn, $GroupID, $User_Id, $sheet, ['columns' => guessColumns($sheet['head']), 'fixes' => [], 'existing' => 'skip', 'draw' => true, 'skipBad' => false])]);
}

if ($do === 'undo') {
    $id = (int) $text('import');
    try {
        $conn->begin_transaction();
        $import = $run("SELECT * FROM Imports WHERE ImportID = ? AND GroupID = ? FOR UPDATE", [$id, $GroupID])->get_result()->fetch_assoc();
        if (!$import || $import['UndoneAt'] !== null) {
            $conn->rollback();
            toImport(['error' => 'That import was already taken back.']);
        }
        $undo = json_decode(gzuncompress($import['Kept']), true);
        // Since then: whatever was changed by hand, sent, counted or received stays the way it is now
        $touched = [];
        foreach (array_chunk(array_merge(array_column($undo['added'], 1), array_map(fn($one) => $one['before']['row']['SKU'], $undo['changed'])), 500) as $some) {
            foreach ($run("SELECT DISTINCT l.SKU FROM inventory_log l INNER JOIN RoleAccess r ON r.UserID = l.User_Id WHERE r.GroupID = ? AND l.LogID > ? AND l.SKU IN (" . implode(',', array_fill(0, count($some), '?')) . ")", [$GroupID, (int) $import['LogID'], ...array_map('strval', $some)])->get_result() as $row) {
                $touched[mb_strtolower($row['SKU'])] = true;
            }
        }
        $gone = $back = $kept = 0;
        $drop = [];
        foreach ($undo['added'] as [$itemID, $sku, $stock]) {
            $now = $run("SELECT i.Stock, EXISTS (SELECT 1 FROM PickItems p WHERE p.InventoryID = i.InventoryID) AS picked FROM Inventory i WHERE i.InventoryID = ? AND i.GroupID = ? FOR UPDATE", [$itemID, $GroupID])->get_result()->fetch_assoc();
            if (!$now) continue;
            if (isset($touched[mb_strtolower($sku)]) || (int) $now['Stock'] !== $stock || $now['picked']) {
                $kept++;
                continue;
            }
            $drop[] = (int) $itemID;
        }
        foreach (array_chunk($drop, 500) as $some) {
            $list = implode(',', $some);
            foreach (['SpotStock', 'Batches', 'Inventory'] as $table) {
                $conn->query("DELETE FROM $table WHERE InventoryID IN ($list)");
            }
            $gone += count($some);
        }
        foreach ($undo['changed'] as ['before' => $before, 'after' => $after]) {
            $itemID = (int) $before['row']['InventoryID'];
            $now    = itemState($conn, $itemID, $GroupID);
            if (!$now) continue;
            if (isset($touched[mb_strtolower($before['row']['SKU'])]) || $now['row']['Stock'] !== $after['row']['Stock']) {
                $kept++;
                continue;
            }
            $row = array_intersect_key($before['row'], array_flip(['SalesPrice', 'CostPrice', 'Stock', 'LowStockWarning', 'Barcode', 'SupplierID']));
            $run("UPDATE Inventory SET " . implode(' = ?, ', array_keys($row)) . " = ? WHERE InventoryID = ?", [...array_values($row), $itemID]);
            $run("DELETE FROM SpotStock WHERE InventoryID = ?", [$itemID]);
            foreach ($before['spots'] as $spotID => $quantity) {
                if (lockSpot($conn, $spotID, $GroupID)) changeSpot($conn, $spotID, $itemID, $quantity);
            }
            replaceBatches($conn, $GroupID, $itemID, $before['batches']);
            $back++;
        }
        $run("UPDATE Imports SET UndoneAt = NOW(), Kept = '' WHERE ImportID = ?", [$id]);
        $what = "Took back the import of {$import['FileName']}";
        $run("INSERT INTO inventory_log (SKU, ChangeType, OldValue, NewValue, CreatedAt, User_Id) VALUES (NULL, 'undo', '', ?, NOW(), ?)", ["$what: $gone items removed, $back put back", $User_Id]);
        note($conn, 'data', $what);
        $conn->commit();
    } catch (mysqli_sql_exception $e) {
        $conn->rollback();
        error_log("importStock.php undo: " . $e->getMessage());
        toImport(['error' => 'Something went wrong. Nothing was changed.']);
    }
    $parts = [];
    if ($gone) $parts[] = number_format($gone) . ($gone === 1 ? ' item' : ' items') . ' removed';
    if ($back) $parts[] = number_format($back) . ' put back to how ' . ($back === 1 ? 'it was' : 'they were');
    if ($kept) $parts[] = number_format($kept) . ' left alone, because ' . ($kept === 1 ? 'it has' : 'they have') . ' changed since';
    toImport(['message' => 'Import taken back: ' . ($parts ? implode(', ', $parts) : 'nothing was left of it') . '.']);
}
if (!in_array($do, ['check', 'import'], true)) {
    toImport(['error' => 'Choose a spreadsheet to import.']);
}

$draftID = (int) $text('draft');
$draft   = findDraft($conn, $GroupID, $User_Id, $draftID);
if (!$draft) {
    toImport(['error' => 'That file is no longer here. Choose it again.']);
}
[$sheet, $choices] = $draft;
if (is_array($_POST['map'] ?? null)) {
    $choices['columns'] = [];
    foreach ($_POST['map'] as $position => $field) {
        if (is_string($field) && isset(IMPORT_FIELDS[$field]) && isset($sheet['head'][$position]) && !in_array($field, $choices['columns'], true)) {
            $choices['columns'][(int) $position] = $field;
        }
    }
}
foreach (is_array($_POST['fix'] ?? null) ? $_POST['fix'] : [] as $number => $row) {
    if (isset($sheet['rows'][$number]) && is_array($row)) {
        $choices['fixes'][(int) $number] = array_merge($choices['fixes'][$number] ?? [], array_filter($row, 'is_string'));
    }
}
$choices['existing'] = in_array($text('existing'), ['skip', 'replace', 'add'], true) ? $text('existing') : $choices['existing'];
$choices['draw']     = $text('draw') === '1';
$choices['skipBad']  = $text('skipBad') === '1';

$saveChoices = json_encode($choices, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
$run("UPDATE ImportDrafts SET Choices = ? WHERE DraftID = ?", [$saveChoices, $draftID]);
if ($do === 'check') {
    toImport(['draft' => $draftID]);
}
$columns = $choices['columns'];
if (!array_intersect(['SKU', 'Name'], $columns)) {
    toImport(['draft' => $draftID, 'error' => 'Say which column is the name or the SKU first.']);
}
$read  = readItems($sheet, $columns, $choices['fixes']);
$items = $read['items'];
if ($read['problems'] && !$choices['skipBad']) {
    toImport(['draft' => $draftID, 'error' => 'Fix the rows below first, or tick the box to leave them out.']);
}
if (!$items) {
    toImport(['draft' => $draftID, 'error' => 'There is nothing to import.']);
}

$added = $changed = $skipped = $drawn = 0;
$undo  = ['added' => [], 'changed' => []];
$has   = array_fill_keys($columns, true);
$existing = $choices['existing'];
try {
    $conn->query("SET TRANSACTION ISOLATION LEVEL READ COMMITTED");
    $conn->begin_transaction();
    // One import at a time, so the same new item can't be added twice. A second click finds the draft gone.
    $run("SELECT 1 FROM WarehouseGroups WHERE GroupID = ? FOR UPDATE", [$GroupID])->get_result()->free();
    if (!$run("SELECT 1 FROM ImportDrafts WHERE DraftID = ? FOR UPDATE", [$draftID])->get_result()->num_rows) {
        $conn->rollback();
        toImport(['message' => 'That file is already imported.']);
    }
    matchItems($conn, $GroupID, $items);
    $lastLog = (int) $conn->query("SELECT COALESCE(MAX(LogID), 0) AS n FROM inventory_log")->fetch_assoc()['n'];

    $suppliers = [];
    foreach (array_unique(array_filter(array_column($items, 'Supplier'), 'strlen')) as $name) {
        $suppliers[$name] = contactNamed($conn, $GroupID, 'supplier', contactName($name));
    }

    $allSpots = [];
    foreach ($items as $item) {
        if ($existing === 'skip' && $item['id']) continue;
        foreach ($item['spots'] as $name => $quantity) $allSpots[(string) $name] = true;
    }
    $spotIDs = spotsNamed($conn, $GroupID, array_keys($allSpots));
    $unknown = array_diff_key($allSpots, $spotIDs);
    if ($unknown && $choices['draw'] && can('map')) {
        $drawn   = drawShelves($conn, $GroupID, array_keys($unknown));
        $spotIDs = spotsNamed($conn, $GroupID, array_keys($allSpots));
        // A name several spots share, or A-1 and A-01, both mean the place that was drawn
        foreach (array_diff_key($allSpots, $spotIDs) as $name => $yes) {
            [$rack, $bay, $shelf] = shelfParts((string) $name);
            foreach ($bay ? array_keys($unknown) : [] as $other) {
                if (isset($spotIDs[$other]) && shelfParts((string) $other) === [$rack, $bay, $shelf]) $spotIDs[$name] = $spotIDs[$other];
            }
        }
    }

    $many = function ($table, array $names, array $rows, $end = '') use ($run) {
        foreach (array_chunk($rows, 200) as $some) {
            $run("INSERT INTO $table (" . implode(', ', $names) . ") VALUES " . implode(', ', array_fill(0, count($some), '(' . implode(', ', array_fill(0, count($names), '?')) . ')')) . $end, array_merge(...$some));
        }
    };
    $now  = $conn->query("SELECT NOW() AS t")->fetch_assoc()['t'];
    $logs = $new = $spotRows = $batchRows = [];
    foreach ($items as $item) {
        $price = round((float) $item['SalesPrice'], 2);
        $cost  = $item['CostPrice'] === '' ? null : round((float) $item['CostPrice'], 2);
        $from  = $suppliers[$item['Supplier']] ?? null;
        $code  = $item['Barcode'] === '' ? null : $item['Barcode'];
        if (!$item['id']) {
            $new[] = [$code, $item['SKU'], $item['Name'], $item['Category'], $item['Description'], $price, $cost, $item['Stock'], (int) $item['Low'], $item['Status'], $from, $GroupID, $User_Id];
            $logs[] = [$item['SKU'], 'stockImport', 'N/A', mb_strimwidth($item['Name'], 0, 200, '…') . ", stock: {$item['Stock']}, price " . number_format($price, 2, '.', ''), $now, $User_Id];
            $added++;
            continue;
        }
        if ($existing === 'skip') {
            $skipped++;
            continue;
        }
        $before = itemState($conn, $item['id'], $GroupID);
        if (!$before) continue;
        $old   = $before['row'];
        $count = !empty($has['Stock']);   // a file without a number of units leaves the stock alone
        $stock = !$count ? (int) $old['Stock'] : ($existing === 'add' ? min(2147483647, (int) $old['Stock'] + $item['Stock']) : $item['Stock']);
        $run("UPDATE Inventory SET SalesPrice = ?, CostPrice = ?, Stock = ?, LowStockWarning = ?, Barcode = ?, SupplierID = ? WHERE InventoryID = ?", [
            empty($has['SalesPrice']) ? (float) $old['SalesPrice'] : $price, $cost ?? $old['CostPrice'], $stock, empty($has['Low']) ? (int) $old['LowStockWarning'] : (int) $item['Low'], $code ?? $old['Barcode'], $from ?? $old['SupplierID'], $item['id']]);
        if ($count) {
            if ($existing === 'replace' && $item['spots']) {
                $run("DELETE FROM SpotStock WHERE InventoryID = ?", [$item['id']]);
            } else {
                trimSpots($conn, $item['id'], $stock);
            }
            foreach ($item['spots'] as $name => $quantity) {
                if (isset($spotIDs[$name])) changeSpot($conn, $spotIDs[$name], $item['id'], $quantity);
            }
            if ($existing === 'add') {
                foreach ($item['batches'] as $batch) addBatch($conn, $GroupID, $item['id'], $batch['Code'], $batch['Expires'], $batch['Quantity']);
            } elseif ($item['batches']) {
                replaceBatches($conn, $GroupID, $item['id'], $item['batches']);
            } else {
                takeBatches($conn, $item['id'], (int) $old['Stock'], $stock);
            }
        }
        $after = itemState($conn, $item['id'], $GroupID);
        if ($after === $before) {
            $skipped++;
            continue;
        }
        $undo['changed'][] = ['before' => $before, 'after' => ['row' => ['Stock' => $after['row']['Stock']]]];
        $logs[] = [$old['SKU'], 'stockImport', "Stock: {$old['Stock']}, price {$old['SalesPrice']}", mb_strimwidth($old['Name'], 0, 200, '…') . ", stock: $stock, price {$after['row']['SalesPrice']}", $now, $User_Id];
        $changed++;
    }

    $many('Inventory', ['Barcode', 'SKU', 'Name', 'Category', 'Description', 'SalesPrice', 'CostPrice', 'Stock', 'LowStockWarning', 'Status', 'SupplierID', 'GroupID', 'User_Id'], $new);
    $ids = [];
    foreach (array_chunk(array_column($new, 1), 500) as $some) {
        foreach ($run("SELECT InventoryID, SKU FROM Inventory WHERE GroupID = ? AND SKU IN (" . implode(',', array_fill(0, count($some), '?')) . ")", [$GroupID, ...array_map('strval', $some)])->get_result() as $row) {
            $ids[mb_strtolower($row['SKU'])] = (int) $row['InventoryID'];
        }
    }
    foreach ($items as $item) {
        if ($item['id'] || !isset($ids[mb_strtolower($item['SKU'])])) continue;
        $id = $ids[mb_strtolower($item['SKU'])];
        $undo['added'][] = [$id, $item['SKU'], $item['Stock']];
        foreach ($item['spots'] as $name => $quantity) {
            if (isset($spotIDs[$name])) $spotRows[] = [$spotIDs[$name], $id, $quantity];
        }
        foreach ($item['batches'] as $batch) {
            $key = "$id|" . mb_strtolower($batch['Code']) . "|{$batch['Expires']}";
            if (isset($batchRows[$key])) $batchRows[$key][4] += $batch['Quantity'];
            else $batchRows[$key] = [$GroupID, $id, $batch['Code'], $batch['Expires'], $batch['Quantity']];
        }
    }
    $many('SpotStock', ['SpotID', 'InventoryID', 'Quantity'], $spotRows, ' ON DUPLICATE KEY UPDATE Quantity = Quantity + VALUES(Quantity)');
    $many('Batches', ['GroupID', 'InventoryID', 'Code', 'Expires', 'Quantity'], array_values($batchRows));
    $many('inventory_log', ['SKU', 'ChangeType', 'OldValue', 'NewValue', 'CreatedAt', 'User_Id'], $logs);

    // The history numbers of this import, so taking it back can tell what happened after it
    $own = $logs ? (int) $run("SELECT COALESCE(MAX(LogID), 0) AS n FROM inventory_log WHERE User_Id = ? AND LogID > ?", [$User_Id, $lastLog])->get_result()->fetch_assoc()['n'] : $lastLog;
    $importID = 0;
    if ($added + $changed) {
        $importID = $run("INSERT INTO Imports (GroupID, UserID, FileName, Added, Changed, LogID, Kept, CreatedAt) VALUES (?, ?, ?, ?, ?, ?, ?, NOW())",
            [$GroupID, $User_Id, $sheet['name'], $added, $changed, $own, gzcompress(json_encode($undo, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE), 6)])->insert_id;
        note($conn, 'data', "Imported {$sheet['name']}: $added items added, $changed updated" . ($drawn ? ", $drawn racks drawn" : ''));
    }
    // What an import from long ago looked like isn't needed any more
    $run("DELETE FROM Imports WHERE GroupID = ? AND CreatedAt < NOW() - INTERVAL 60 DAY", [$GroupID]);
    $run("DELETE FROM ImportDrafts WHERE DraftID = ?", [$draftID]);
    $conn->commit();
} catch (RuntimeException $e) {
    $conn->rollback();
    if (!$e instanceof mysqli_sql_exception) {
        toImport(['draft' => $draftID, 'error' => $e->getMessage()]);
    }
    error_log("importStock.php: " . $e->getMessage());
    toImport(['draft' => $draftID, 'error' => 'Something went wrong saving it. Nothing was imported, so you can try again.']);
}

$parts = [number_format($added) . ' added'];
if ($changed) $parts[] = number_format($changed) . ' updated';
if ($skipped) $parts[] = number_format($skipped) . ' already there and left alone';
if ($read['problems']) $parts[] = count($read['problems']) . ' rows left out';
if ($drawn) $parts[] = "$drawn racks and areas drawn on the map";
toImport(['message' => 'Stock imported: ' . implode(', ', $parts) . '.', 'done' => $importID]);
