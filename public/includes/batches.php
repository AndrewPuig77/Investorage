<?php
// Batches (lots) and expiry dates. A batch is so many of an item with the same number and date; what isn't in
// one is just stock. Together they never hold more than Inventory.Stock. Call these inside a transaction,
// after locking the item's Inventory row.

const EXPIRES_SOON = 30;   // days

// Y-m-d, null for an empty text, or false when it isn't a date
function batchDay($text) {
    $text = is_string($text) ? trim($text) : '';
    if ($text === '') {
        return null;
    }
    $day = DateTime::createFromFormat('!Y-m-d', $text);
    return $day && $day->format('Y-m-d') === $text && $text >= '2000' && $text < '2200' ? $text : false;
}

// The batch number as it is kept, or false when it can't be one
function batchCode($text) {
    $text = is_string($text) && mb_check_encoding($text, 'UTF-8') ? trim(preg_replace('/[\s\p{Cc}]+/u', ' ', $text)) : false;
    return $text === false || mb_strlen($text) > 60 ? false : $text;
}

// "Batch L12, expires Jan 3, 2027"
function batchName($batch) {
    $parts = [];
    if ($batch['Code'] !== '') $parts[] = "batch {$batch['Code']}";
    if ($batch['Expires'] !== null) $parts[] = 'expires ' . date('M j, Y', strtotime($batch['Expires']));
    return ucfirst(implode(', ', $parts));
}

// In the order they should be used: the first to expire first, then those without a date.
// Expired ones come last, because nobody should be using them.
function itemBatches($conn, $inventoryID) {
    $today = localToday();
    $stmt  = $conn->prepare("SELECT BatchID, Code, Expires, Quantity FROM Batches WHERE InventoryID = ? ORDER BY Expires IS NOT NULL AND Expires < ?, Expires IS NULL, Expires, BatchID");
    $stmt->bind_param("is", $inventoryID, $today);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $rows;
}

// The batches of several items at once: [InventoryID => [...]], the first to expire first
function batchesOf($conn, array $ids) {
    if (!$ids) {
        return [];
    }
    $stmt = $conn->prepare("SELECT InventoryID, BatchID, Code, Expires, Quantity FROM Batches WHERE InventoryID IN (" . implode(',', array_fill(0, count($ids), '?')) . ") ORDER BY Expires IS NULL, Expires, BatchID");
    $stmt->bind_param(str_repeat('i', count($ids)), ...$ids);
    $stmt->execute();
    $found = [];
    foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $row) {
        $found[$row['InventoryID']][] = $row;
    }
    $stmt->close();
    return $found;
}

function isExpired($batch) {
    return $batch['Expires'] !== null && $batch['Expires'] < localToday();
}

function expiredUnits($conn, $inventoryID) {
    return array_sum(array_map(fn($batch) => isExpired($batch) ? (int) $batch['Quantity'] : 0, itemBatches($conn, $inventoryID)));
}

// Puts units in the batch with this number and date, new or not
function addBatch($conn, $GroupID, $inventoryID, $code, $expires, $quantity) {
    if ($quantity < 1 || ($code === '' && $expires === null)) {
        return;
    }
    foreach (itemBatches($conn, $inventoryID) as $batch) {
        if (mb_strtolower($batch['Code']) === mb_strtolower($code) && $batch['Expires'] === $expires) {
            setBatch($conn, $batch['BatchID'], $batch['Quantity'] + $quantity);
            return;
        }
    }
    $stmt = $conn->prepare("INSERT INTO Batches (GroupID, InventoryID, Code, Expires, Quantity) VALUES (?, ?, ?, ?, ?)");
    $stmt->bind_param("iissi", $GroupID, $inventoryID, $code, $expires, $quantity);
    $stmt->execute();
    $stmt->close();
}

function setBatch($conn, $batchID, $quantity) {
    $stmt = $conn->prepare($quantity > 0 ? "UPDATE Batches SET Quantity = ? WHERE BatchID = ?" : "DELETE FROM Batches WHERE Quantity > ? AND BatchID = ?");
    $quantity = max(0, $quantity);
    $stmt->bind_param("ii", $quantity, $batchID);
    $stmt->execute();
    $stmt->close();
}

// When stock goes down from $old to $new: takes the difference out of the batches, in the order they should be
// used, with stock that isn't in a batch before anything expired. $expiredFirst is for clearing out: expired first,
// then what isn't in a batch. Returns what came from which batch: [['Code', 'Expires', 'Quantity']].
function takeBatches($conn, $inventoryID, $old, $new, $expiredFirst = false) {
    $rest = $old - $new;
    $batches = $rest > 0 ? itemBatches($conn, $inventoryID) : [];
    if (!$batches) {
        return [];
    }
    $good  = array_filter($batches, fn($batch) => !isExpired($batch));
    $bad   = array_filter($batches, 'isExpired');
    $loose = [['BatchID' => 0, 'Quantity' => max(0, $old - array_sum(array_column($batches, 'Quantity')))]];
    $taken = [];
    foreach ($expiredFirst ? [...$bad, ...$loose, ...$good] : [...$good, ...$loose, ...$bad] as $batch) {
        $take = min($rest, (int) $batch['Quantity']);
        if ($take < 1) {
            continue;
        }
        $rest -= $take;
        if ($batch['BatchID']) {
            setBatch($conn, $batch['BatchID'], $batch['Quantity'] - $take);
            $taken[] = ['Code' => $batch['Code'], 'Expires' => $batch['Expires'], 'Quantity' => $take];
        }
    }
    return $taken;
}

// Makes the item's batches exactly these: [['Code', 'Expires', 'Quantity']]
function replaceBatches($conn, $GroupID, $inventoryID, array $batches) {
    $stmt = $conn->prepare("DELETE FROM Batches WHERE InventoryID = ?");
    $stmt->bind_param("i", $inventoryID);
    $stmt->execute();
    $stmt->close();
    foreach ($batches as $batch) {
        addBatch($conn, $GroupID, $inventoryID, $batch['Code'], $batch['Expires'], (int) $batch['Quantity']);
    }
}

// What was filled in on a form as a list of ['code', 'expires', 'qty'], or the problem as text. At most $most units;
// with $fill, one row may leave its number of units empty and gets the rest.
function readBatches($rows, $most, $fill = false) {
    $batches = [];
    $empty   = null;
    foreach (is_array($rows) ? array_slice($rows, 0, 200) : [] as $row) {
        $row     = is_array($row) ? $row : [];
        $code    = batchCode($row['code'] ?? '');
        $expires = batchDay($row['expires'] ?? '');
        $qty     = is_string($row['qty'] ?? null) ? trim($row['qty']) : '';
        if ($code === false) return 'a batch number can have up to 60 characters';
        if ($expires === false) return 'choose a real expiry date';
        if ($code === '' && $expires === null) {
            if ($qty !== '' && $qty !== '0') return 'give the batch a number or an expiry date';
            continue;
        }
        if ($qty === '' && $fill && $empty === null) {
            $empty = count($batches);
        } elseif (!ctype_digit($qty) || strlen($qty) > 10) {
            return 'enter how many are in each batch';
        }
        $batches[] = ['Code' => $code, 'Expires' => $expires, 'Quantity' => (int) $qty];
    }
    $sum = array_sum(array_column($batches, 'Quantity'));
    if ($sum > $most) {
        return 'the batches hold ' . number_format($sum) . ' together, but there are only ' . number_format($most);
    }
    if ($empty !== null) {
        $batches[$empty]['Quantity'] = $most - $sum;
    }
    return $batches;
}
