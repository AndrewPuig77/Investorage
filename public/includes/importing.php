<?php
// Bringing in a spreadsheet of stock: reads it, works out what each column is, and says what is wrong with
// which row. Needs csv.php, batches.php and orderRules.php. actions/importStock.php saves it.

const IMPORT_MOST_ROWS = 50000;
const IMPORT_FIELDS = [
    'SKU' => 'SKU', 'Name' => 'Name', 'Stock' => 'How many', 'Spot' => 'Shelf or spot', 'Category' => 'Category', 'Description' => 'Description',
    'SalesPrice' => 'Selling price', 'CostPrice' => 'Cost', 'Low' => 'Warn me at', 'Supplier' => 'Supplier', 'Barcode' => 'Barcode',
    'Batch' => 'Batch', 'Expires' => 'Expiry date', 'Status' => 'Status',
];
const IMPORT_STATUSES = ['In-Stock', 'Ordered', 'Backordered', 'Reserved', 'Dropped'];

// What other programs call our columns: small letters and numbers only, "#" and "no." as "number"
const IMPORT_NAMES = [
    'SKU' => ['sku', 'itemnumber', 'itemcode', 'itemid', 'code', 'productcode', 'productid', 'productnumber', 'partnumber', 'part', 'partid', 'articlenumber', 'article', 'articlecode', 'stylenumber', 'model', 'modelnumber', 'skunumber', 'skucode', 'stockcode', 'number', 'id', 'mpn', 'variantsku', 'referencia', 'codigo'],
    'Name' => ['name', 'itemname', 'productname', 'product', 'item', 'title', 'itemdescription', 'productdescription', 'productservicename', 'producttitle', 'partname', 'nombre', 'producto', 'articulo'],
    'Stock' => ['stock', 'quantity', 'qty', 'onhand', 'qtyonhand', 'quantityonhand', 'onhandqty', 'onhandquantity', 'qtyavailable', 'availableqty', 'available', 'quantityavailable', 'availablequantity', 'instock', 'qtyinstock', 'quantityinstock', 'stockqty', 'stockquantity', 'stockonhand', 'stocklevel', 'currentstock', 'currentqty', 'currentquantity', 'count', 'units', 'inventory', 'variantinventoryqty', 'balance', 'pieces', 'pcs', 'physicalcount', 'soh', 'cantidad', 'existencias'],
    'Spot' => ['spot', 'shelf', 'shelfposition', 'shelflocation', 'location', 'warehouselocation', 'stocklocation', 'bin', 'binlocation', 'binnumber', 'bincode', 'binname', 'rack', 'racklocation', 'position', 'aisle', 'slot', 'where', 'place', 'storagelocation', 'ubicacion'],
    'Category' => ['category', 'categoryname', 'productcategory', 'itemcategory', 'type', 'producttype', 'itemtype', 'department', 'group', 'itemgroup', 'productgroup', 'class', 'family', 'categoria'],
    'Description' => ['description', 'desc', 'details', 'longdescription', 'notes', 'comments', 'bodyhtml', 'descripcion'],
    'SalesPrice' => ['price', 'salesprice', 'saleprice', 'sellingprice', 'sellprice', 'unitprice', 'retailprice', 'retail', 'msrp', 'listprice', 'rrp', 'rate', 'salesrate', 'salespricerate', 'variantprice', 'precio', 'precioventa'],
    'CostPrice' => ['cost', 'costprice', 'unitcost', 'costperitem', 'costperunit', 'purchaseprice', 'purchasecost', 'buyprice', 'buyingprice', 'wholesaleprice', 'wholesale', 'averagecost', 'avgcost', 'costo', 'coste'],
    'Low' => ['warninglevel', 'lowstockwarning', 'warnmeat', 'reorderlevel', 'reorderpoint', 'minimum', 'minimumstock', 'min', 'minstock', 'minqty', 'minimumquantity', 'minimumqty', 'parlevel', 'par', 'lowstock', 'lowstocklevel', 'lowstockthreshold', 'safetystock', 'alertlevel', 'minimo'],
    'Supplier' => ['supplier', 'suppliername', 'vendor', 'vendorname', 'preferredvendor', 'mainsupplier', 'usualsupplier', 'proveedor'],
    'Barcode' => ['barcode', 'upc', 'upccode', 'ean', 'ean13', 'gtin', 'isbn', 'variantbarcode', 'barcodenumber', 'codigodebarras'],
    'Batch' => ['batch', 'batchnumber', 'lot', 'lotnumber', 'batchcode', 'lotcode', 'lote'],
    'Expires' => ['expires', 'expiry', 'expirydate', 'expirationdate', 'expiration', 'expdate', 'exp', 'bestbefore', 'bestby', 'useby', 'usebydate', 'expireson', 'caducidad'],
    'Status' => ['status', 'itemstatus', 'stockstatus'],
];

function headingKey($heading) {
    $text = strtr(mb_strtolower((string) $heading), ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ñ' => 'n', '#' => ' number ']);
    $text = preg_replace(['/\(.*?\)/', '/\b(no|num|nr)\b\.?/', '/[^a-z0-9]/'], ['', 'number', ''], $text);
    return $text !== '' ? $text : preg_replace('/[^a-z0-9]/', '', mb_strtolower((string) $heading));
}

// Which of our columns each heading is: [position => field]. The first and closest match wins.
function guessColumns(array $headings) {
    $keys  = array_map('headingKey', $headings);
    $found = [];
    foreach (IMPORT_NAMES as $field => $names) {
        $best = null;
        foreach ($keys as $position => $key) {
            $rank = array_search($key, $names, true);
            if ($rank !== false && !isset($found[$position]) && ($best === null || $rank < $best[0])) {
                $best = [$rank, $position];
            }
        }
        if ($best) $found[$best[1]] = $field;
    }
    // Longer headings that contain a tell-tale word, such as "Main warehouse qty"
    foreach (['Stock' => '/qty|quantity|onhand|instock/', 'Spot' => '/shelf|bin(?!d)|location|aisle/', 'Expires' => '/expir|bestbefore/', 'Barcode' => '/barcode|^upc|^ean/', 'Supplier' => '/supplier|vendor/',
        'CostPrice' => '/cost/', 'SalesPrice' => '/price/', 'Low' => '/reorderpoint|reorderlevel|minim/', 'SKU' => '/sku|itemnumber|partnumber/', 'Name' => '/name|product/', 'Category' => '/category/'] as $field => $words) {
        if (in_array($field, $found, true)) continue;
        foreach ($keys as $position => $key) {
            if (!isset($found[$position]) && preg_match($words, $key) && !preg_match('/value|total|reorderq|amount|ordered|incoming|reserved|committed|sold|date$(?<!expirydate)|count$|email|phone/', $key)) {
                $found[$position] = $field;
                break;
            }
        }
    }
    // Only a description to go by: that is the name
    if (!in_array('Name', $found, true) && ($position = array_search('Description', $found, true)) !== false) {
        $found[$position] = 'Name';
    }
    ksort($found);
    return $found;
}

// Reads the file: ['name', 'head' => heading row, 'rows' => [row number in the file => cells]]. Some programs put a
// title above the headings, so the row that looks most like headings is taken. Throws RuntimeException with what is wrong.
function readStockFile($path, $name) {
    $start = (string) file_get_contents($path, false, null, 0, 4);
    if (str_starts_with($start, "PK\x03\x04") || str_starts_with($start, "\xD0\xCF\x11\xE0")) {
        throw new RuntimeException('That is an Excel file this browser could not open. In Excel, choose File, Save As, "CSV UTF-8", and upload that.');
    }
    if (str_starts_with($start, "\xFF\xFE") || str_starts_with($start, "\xFE\xFF")) {   // Excel's "Unicode text"
        file_put_contents($path, mb_convert_encoding((string) file_get_contents($path), 'UTF-8', 'UTF-16'));
    }
    $rows = [];
    $n    = 0;
    foreach (csvRows($path) as $cells) {
        $n++;
        if (implode('', $cells) === '') continue;
        // Older programs save in Windows' own letters
        $rows[$n] = array_map(fn($cell) => mb_check_encoding($cell, 'UTF-8') ? $cell : mb_convert_encoding($cell, 'UTF-8', 'Windows-1252'), array_slice($cells, 0, 100));
        if (count($rows) > IMPORT_MOST_ROWS + 10) {
            throw new RuntimeException('That file has more than ' . number_format(IMPORT_MOST_ROWS) . ' rows. Split it into smaller files.');
        }
    }
    if (preg_match('/[\x00-\x08\x0E-\x1F]/', implode('', array_merge(...array_slice($rows, 0, 20))))) {
        throw new RuntimeException('That is not a spreadsheet. Choose an Excel or CSV file.');
    }
    $best = [0, null];
    foreach (array_slice($rows, 0, 10, true) as $number => $cells) {
        $score = count(guessColumns($cells));
        if ($score > $best[0]) $best = [$score, $number];
    }
    $head = $best[1] ?? array_key_first($rows);
    if ($head === null) {
        throw new RuntimeException('That file is empty.');
    }
    $under = array_filter($rows, fn($number) => $number > $head, ARRAY_FILTER_USE_KEY);
    if (!$under) {
        throw new RuntimeException('The file has headings but no items under them.');
    }
    return ['name' => $name, 'head' => $rows[$head], 'rows' => $under];
}

// "$1,299.50", "1.299,50 €" and "12 pcs" as plain numbers. What isn't a number comes back as it was.
function plainNumber($text) {
    $number = preg_replace('/^[^\d\-+.,(]+|\s*(?:[a-z.]+|[€$£¥%])$/iu', '', trim($text));
    $number = str_replace(["\u{00A0}", ' ', "'"], '', $number);
    if (preg_match('/^\d{1,3}(\.\d{3})*,\d{1,2}$/', $number) || preg_match('/^\d+,\d{1,2}$/', $number)) {
        $number = str_replace(['.', ','], ['', '.'], $number);
    } elseif (preg_match('/^-?\d{1,3}(,\d{3})+(\.\d+)?$/', $number)) {
        $number = str_replace(',', '', $number);
    }
    return is_numeric($number) ? $number : trim($text);
}

// A date as Y-m-d, however it was written, or null when it is not clear. $dayFirst for 31/12/2027.
function plainDate($text, $dayFirst) {
    $text = trim(preg_replace('/[T ]\d{1,2}:\d{2}.*$/', '', trim($text)));
    if (preg_match('/^(\d{4})[-\/.](\d{1,2})[-\/.](\d{1,2})$/', $text, $m)) {
        [$y, $mo, $d] = [$m[1], $m[2], $m[3]];
    } elseif (preg_match('/^(\d{1,2})[-\/.](\d{1,2})[-\/.](\d{4}|\d{2})$/', $text, $m)) {
        [$mo, $d, $y] = $dayFirst ? [$m[2], $m[1], $m[3]] : [$m[1], $m[2], $m[3]];
        $y = strlen($y) === 2 ? "20$y" : $y;
    } elseif (preg_match('/[a-z]{3}/i', $text) && preg_match('/\d{4}/', $text) && preg_match('/\b\d{1,2}\b/', $text) && ($time = strtotime($text))) {
        return date('Y-m-d', $time);
    } else {
        return null;
    }
    return checkdate((int) $mo, (int) $d, (int) $y) ? sprintf('%04d-%02d-%02d', $y, $mo, $d) : null;
}

// Every row checked and put together. $columns is [position => field], $fixes [row number => [field => text]].
// Returns ['items' => [...], 'problems' => [row number => [what is wrong, the row, the fields to fix]], 'joined' => rows added to another].
function readItems(array $sheet, array $columns, array $fixes = []) {
    $empty    = array_fill_keys(array_keys(IMPORT_FIELDS), '');
    $has      = array_fill_keys($columns, true);
    $dayFirst = false;
    $dates    = array_search('Expires', $columns, true);
    foreach ($dates === false ? [] : $sheet['rows'] as $cells) {
        if (preg_match('/^(\d{1,2})[-\/.]\d{1,2}[-\/.]\d{2,4}$/', $cells[$dates] ?? '', $m) && (int) $m[1] > 12) {
            $dayFirst = true;   // one 31/12 says how they all are written
            break;
        }
    }
    $items = $problems = $byName = $barcodes = [];
    $joined = 0;
    foreach ($sheet['rows'] as $number => $cells) {
        $row = $empty;
        foreach ($columns as $position => $field) {
            $row[$field] = $cells[$position] ?? '';
        }
        $fixed = array_intersect_key($fixes[$number] ?? [], $empty);
        $row   = array_merge($row, array_map(fn($text) => is_string($text) && mb_check_encoding($text, 'UTF-8') ? trim($text) : '', $fixed));

        foreach (['Stock', 'SalesPrice', 'CostPrice', 'Low'] as $field) {
            $row[$field] = plainNumber($row[$field]);
        }
        foreach (['Stock', 'Low'] as $field) {   // 12.0, as some programs write it
            if (is_numeric($row[$field]) && (float) $row[$field] === floor((float) $row[$field]) && abs((float) $row[$field]) < 1e10) $row[$field] = (string) (int) $row[$field];
        }
        if ($row['Barcode'] !== '' && preg_match('/^(\d+)\.0+$/', $row['Barcode'], $m)) $row['Barcode'] = $m[1];
        $row['Stock']      = $row['Stock'] === '' ? '0' : $row['Stock'];
        $row['SalesPrice'] = $row['SalesPrice'] === '' ? '0' : $row['SalesPrice'];
        $row['Low']        = $row['Low'] === '' ? '10' : $row['Low'];
        $row['Status']     = array_values(array_filter(IMPORT_STATUSES, fn($s) => headingKey($s) === headingKey($row['Status'])))[0] ?? 'In-Stock';
        $day = $row['Expires'] === '' ? '' : (plainDate($row['Expires'], $dayFirst) ?? $row['Expires']);
        if (empty($has['Name']) && $row['Name'] === '') $row['Name'] = $row['SKU'];

        // A total under the list, or a heading in between, isn't an item
        if (($row['SKU'] === '' || $row['Name'] === '' || $row['Name'] === $row['SKU']) && preg_match('/^(grand |sub)?totals?:?$/i', $row['SKU'] . ($row['SKU'] === '' ? $row['Name'] : ''))) continue;

        [$problem, $field] = match (true) {
            $row['SKU'] === '' && $row['Name'] === ''   => ['needs a SKU or a name', 'Name'],
            mb_strlen($row['SKU']) > 50 || preg_match('/\p{Cc}/u', $row['SKU']) => ['has a SKU of more than 50 characters', 'SKU'],
            $row['Name'] === ''                         => ['needs a name', 'Name'],
            mb_strlen($row['Name']) > 255               => ['has a name of more than 255 characters', 'Name'],
            mb_strlen($row['Category']) > 100           => ['has a category of more than 100 characters', 'Category'],
            strlen($row['Description']) > 60000         => ['has a description that is too long', 'Description'],
            orderLineProblem(0, $row['Stock'], 0) !== null => ["\"{$row['Stock']}\" is not a number of units", 'Stock'],
            orderLineProblem($row['SalesPrice'], 0, 0) !== null => ["\"{$row['SalesPrice']}\" is not a price", 'SalesPrice'],
            $row['CostPrice'] !== '' && orderLineProblem($row['CostPrice'], 0, 0) !== null => ["\"{$row['CostPrice']}\" is not a cost", 'CostPrice'],
            orderLineProblem(0, 0, $row['Low']) !== null => ["\"{$row['Low']}\" is not a warning level", 'Low'],
            !preg_match('/^[\x20-\x7E]{0,64}$/', $row['Barcode']) => ['has a barcode with signs a barcode can\'t have', 'Barcode'],
            (bool) preg_match('/^\d\.\d+E\+\d+$/i', $row['Barcode']) => ['has a barcode that Excel shortened. Type the whole number', 'Barcode'],
            batchDay($day) === false                    => ["\"{$row['Expires']}\" is not a date we can read", 'Expires'],
            batchCode($row['Batch']) === false          => ['has a batch of more than 60 characters', 'Batch'],
            mb_strlen($row['Spot']) > 40                => ['has a shelf name of more than 40 characters', 'Spot'],
            contactName($row['Supplier']) === null      => ['has a supplier name of more than 190 characters', 'Supplier'],
            default                                     => [null, null],
        };
        $row['Expires'] = (string) $day;

        $key  = $row['SKU'] !== '' ? 's' . mb_strtolower($row['SKU']) : 'n' . mb_strtolower($row['Name']);
        $same = $items[$key] ?? null;
        if ($problem === null && $same && mb_strtolower($same['Name']) !== mb_strtolower($row['Name'])) {
            [$problem, $field] = ["has the same SKU as {$same['Name']} in row {$same['number']}", 'SKU'];
        }
        if ($problem === null && $row['Barcode'] !== '' && ($barcodes[$row['Barcode']] ?? $key) !== $key) {
            [$problem, $field] = ["has the same barcode as {$items[$barcodes[$row['Barcode']]]['Name']}", 'Barcode'];
        }
        if ($problem === null && $same && $same['Stock'] + (int) $row['Stock'] > 2147483647) {
            [$problem, $field] = ['makes the number of units too big', 'Stock'];
        }
        if ($problem !== null) {
            $problems[$number] = [$problem, $row, $field];
            continue;
        }
        if ($row['Barcode'] !== '') $barcodes[$row['Barcode']] = $key;

        // The same item on more than one shelf, or in more than one batch, is one item
        $stock = (int) $row['Stock'];
        $item  = $same ?? ['number' => $number, 'spots' => [], 'batches' => [], 'Stock' => 0] + $row;
        $item['Stock'] = ($same['Stock'] ?? 0) + $stock;
        $joined += $same !== null;
        foreach ($same ? ['Category', 'Description', 'CostPrice', 'Supplier', 'Barcode'] : [] as $field) {
            if ($item[$field] === '') $item[$field] = $row[$field];
        }
        if ($row['Spot'] !== '' && $stock) {
            $spot = mb_strtoupper(preg_replace('/\s+/u', ' ', $row['Spot']));
            $item['spots'][$spot] = ($item['spots'][$spot] ?? 0) + $stock;
        }
        if (($row['Batch'] !== '' || $row['Expires'] !== '') && $stock) {
            $item['batches'][] = ['Code' => batchCode($row['Batch']), 'Expires' => batchDay($row['Expires']), 'Quantity' => $stock];
        }
        $items[$key] = $item;
    }
    return ['items' => $items, 'problems' => $problems, 'joined' => $joined];
}

// Looks up what is already here: adds 'id' to each item (0 for a new one), and gives a SKU to those without one.
// An item without a SKU is the one with the same name. Barcodes that belong to something else are taken off, with a note.
function matchItems($conn, $GroupID, array &$items) {
    $find = function ($sql, array $texts) use ($conn, $GroupID) {
        $rows = [];
        foreach (array_chunk($texts, 500) as $some) {
            $stmt = $conn->prepare(str_replace('(?)', '(' . implode(',', array_fill(0, count($some), '?')) . ')', $sql));
            $some = array_map('strval', $some);
            $stmt->bind_param('i' . str_repeat('s', count($some)), $GroupID, ...$some);
            $stmt->execute();
            array_push($rows, ...$stmt->get_result()->fetch_all(MYSQLI_ASSOC));
            $stmt->close();
        }
        return $rows;
    };
    $skus = $names = $bars = [];
    foreach ($items as $item) {
        if ($item['SKU'] !== '') $skus[] = $item['SKU']; else $names[] = $item['Name'];
        if ($item['Barcode'] !== '') $bars[] = $item['Barcode'];
    }
    $bySku  = array_column(array_map(fn($row) => ['key' => mb_strtolower($row['SKU'])] + $row, $find("SELECT InventoryID, SKU FROM Inventory WHERE GroupID = ? AND SKU IN (?)", $skus)), null, 'key');
    $byName = array_column(array_map(fn($row) => ['key' => mb_strtolower($row['Name'])] + $row, $find("SELECT InventoryID, SKU, Name FROM Inventory WHERE GroupID = ? AND Name IN (?)", $names)), null, 'key');
    $byBar  = array_column($find("SELECT InventoryID, Barcode, Name FROM Inventory WHERE GroupID = ? AND Barcode IN (?)", $bars), null, 'Barcode');
    $made   = 0;
    $taken  = [];
    if ($names) {
        $stmt = $conn->prepare("SELECT SKU FROM Inventory WHERE GroupID = ? AND SKU LIKE 'ITEM-%'");
        $stmt->bind_param("i", $GroupID);
        $stmt->execute();
        $taken = array_fill_keys(array_map('strtoupper', array_column($stmt->get_result()->fetch_all(MYSQLI_ASSOC), 'SKU')), true);
        $stmt->close();
    }
    $next = 1;
    $noted = [];
    foreach ($items as &$item) {
        $here = $item['SKU'] !== '' ? $bySku[mb_strtolower($item['SKU'])] ?? null : $byName[mb_strtolower($item['Name'])] ?? null;
        $item['id'] = (int) ($here['InventoryID'] ?? 0);
        if ($here) {
            $item['SKU'] = $here['SKU'];
        } elseif ($item['SKU'] === '') {
            do {
                $sku = 'ITEM-' . str_pad((string) $next++, 4, '0', STR_PAD_LEFT);
            } while (isset($taken[$sku]) || isset($items['s' . strtolower($sku)]));
            $item['SKU'] = $sku;
            $made++;
        }
        $owner = $item['Barcode'] !== '' ? $byBar[$item['Barcode']] ?? null : null;
        if ($owner && (int) $owner['InventoryID'] !== $item['id']) {
            $noted[] = "{$item['Name']}: the barcode {$item['Barcode']} is already on {$owner['Name']}, so it is left out.";
            $item['Barcode'] = '';
        }
    }
    unset($item);
    return ['made' => $made, 'notes' => $noted];
}

// The spots with these names: [name => SpotID]. Names that several buildings share are left out.
function spotsNamed($conn, $GroupID, array $names) {
    $wanted = array_fill_keys(array_map('strval', $names), true);
    $found  = $twice = [];
    if (!$wanted) return [];
    $prefixes = buildingPrefixes($conn, $GroupID);
    $stmt = $conn->prepare("SELECT SpotID, BuildingID, Code FROM Spots WHERE GroupID = ?");
    $stmt->bind_param("i", $GroupID);
    $stmt->execute();
    foreach ($stmt->get_result() as $row) {
        $prefix = $prefixes[$row['BuildingID']] ?? '';
        foreach (array_unique([mb_strtoupper($prefix . $row['Code']), mb_strtoupper($row['Code'])]) as $n => $name) {
            if (!isset($wanted[$name])) continue;
            if (isset($found[$name])) $twice[$name] = true;
            $found[$name] = (int) $row['SpotID'];
        }
    }
    $stmt->close();
    return array_diff_key($found, $twice);
}

// How a shelf name splits up: ['A', 1, 2] for A-01-02, A1-2 or A.01.B, and [name, 0, 0] when it is just a place
function shelfParts($name) {
    $level = fn($text) => ctype_digit($text) ? (int) $text : (preg_match('/^[A-Z]$/', $text) ? ord($text) - 64 : 0);
    $parts = preg_split('/[\s\-_.\/]+/', trim($name), -1, PREG_SPLIT_NO_EMPTY);
    if (count($parts) === 1 && preg_match('/^([A-Z]+)(\d+)$/', $parts[0], $m)) {
        $parts = [$m[1], $m[2], '1'];                          // A12
    } elseif (count($parts) === 2 && preg_match('/^([A-Z]+)(\d+)$/', $parts[0], $m)) {
        $parts = [$m[1], $m[2], $parts[1]];                    // A12-3
    } elseif (count($parts) === 2) {
        $parts[] = '1';                                        // A-12
    }
    if (count($parts) < 3) {
        return [$name, 0, 0];
    }
    $shelf = $level(array_pop($parts));
    $bay   = array_pop($parts);
    $bay   = ctype_digit($bay) ? (int) $bay : 0;
    return $bay >= 1 && $bay <= MAX_BAYS && $shelf >= 1 && $shelf <= MAX_SHELVES ? [implode('-', $parts), $bay, $shelf] : [$name, 0, 0];
}

// Draws racks for shelf names that aren't on the map yet, in a building of their own beside the others.
// Every rack is as long and as high as the names say. Returns how many racks and areas it drew.
function drawShelves($conn, $GroupID, array $names) {
    $racks = $open = [];
    foreach ($names as $name) {
        $name = (string) $name;
        [$rack, $bay, $shelf] = shelfParts($name);
        if ($bay) $racks[$rack][$bay][$shelf] ??= $name; else $open[$name] = true;
    }
    uksort($racks, 'strnatcmp');
    $spots = array_sum(array_map(fn($bays) => max(array_keys($bays)) * max(array_map(fn($shelves) => max(array_keys($shelves)), $bays)), $racks)) + count($open);
    $there = $conn->query("SELECT (SELECT COUNT(*) FROM Areas WHERE GroupID = " . (int) $GroupID . ") AS areas, (SELECT COUNT(*) FROM Spots WHERE GroupID = " . (int) $GroupID . ") AS spots")->fetch_assoc();
    if ($there['areas'] + count($racks) + count($open) > MAX_AREAS || $there['spots'] + $spots > MAX_SPOTS) {
        throw new RuntimeException('Those shelf names make too many racks to draw at once. Import without drawing them.');
    }
    $used = [];
    $code = function ($name) use (&$used) {
        $base = substr(preg_replace('/[^A-Z0-9]/', '', mb_strtoupper($name)), 0, 10) ?: 'R';
        for ($n = 1, $try = $base; isset($used[$try]); $try = substr($base, 0, 10 - strlen((string) ++$n)) . $n);
        $used[$try] = true;
        return $try;
    };

    // Racks in rows with an aisle between them, in as many columns as keep the floor about twice as wide as deep
    [$bayWide, $deep, $aisle, $edge] = [244, 107, 320, 200];
    $longest = $racks ? max(array_map(fn($bays) => max(array_keys($bays)), $racks)) * $bayWide : 600;
    $inRow   = max(1, (int) round(sqrt(count($racks) * ($deep + $aisle) * 1.8 / ($longest + $aisle))));
    $areas   = [];
    $n = 0;
    foreach ($racks as $rack => $bays) {
        $areas[] = ['name' => mb_substr("Rack $rack", 0, 60), 'code' => $code((string) $rack), 'kind' => 'rack', 'names' => $bays, 'bays' => max(array_keys($bays)), 'shelves' => max(array_map(fn($shelves) => max(array_keys($shelves)), $bays)),
            'x' => $edge + ($n % $inRow) * ($longest + $aisle), 'y' => $edge + intdiv($n, $inRow) * ($deep + $aisle), 'w' => max(array_keys($bays)) * $bayWide, 'd' => $deep];
        $n++;
    }
    $bottom = $edge + (int) ceil(count($racks) / $inRow) * ($deep + $aisle);
    $width  = $racks ? $edge * 2 + min($inRow, count($racks)) * $longest + (min($inRow, count($racks)) - 1) * $aisle : 1200;
    $width  = max($width, 1200);
    $across = max(1, intdiv($width - $edge * 2 + 100, 400));
    foreach (array_keys($open) as $n => $name) {
        $areas[] = ['name' => mb_substr((string) $name, 0, 60), 'code' => $code((string) $name), 'kind' => 'open', 'names' => [1 => [1 => (string) $name]], 'bays' => 1, 'shelves' => 1,
            'x' => $edge + ($n % $across) * 400, 'y' => $bottom + intdiv($n, $across) * 400, 'w' => 300, 'd' => 300];
    }
    $depth = $bottom + (int) ceil(count($open) / $across) * 400 + ($open ? 0 : 0) + $edge;
    if ($width > MAX_LENGTH || $depth > MAX_LENGTH) {
        throw new RuntimeException('Those shelf names make a building that is too big. Import without drawing them.');
    }

    $stmt = $conn->prepare("SELECT ShortCode, SiteX + Width AS right_side FROM Buildings WHERE GroupID = ?");
    $stmt->bind_param("i", $GroupID);
    $stmt->execute();
    $others = array_column($stmt->get_result()->fetch_all(MYSQLI_ASSOC), 'right_side', 'ShortCode');
    $stmt->close();
    if (count($others) >= MAX_BUILDINGS) {
        throw new RuntimeException('There is no room for another building on the map. Import without drawing the shelves.');
    }
    for ($n = 1, $short = 'MAIN'; isset($others[$short]); $short = 'NEW' . $n++);
    $buildingID = addBuilding($conn, $GroupID, $others ? 'Imported shelves' . ($n > 2 ? ' ' . ($n - 1) : '') : 'Main warehouse', $short, $width, $depth, $others ? max($others) + 600 : 0, 0);
    $rename = $conn->prepare("UPDATE Spots SET Code = ? WHERE AreaID = ? AND Bay = ? AND Shelf = ?");
    foreach ($areas as $area) {
        $areaID = addArea($conn, $GroupID, $buildingID, $area);
        // The names from the file, and the shelves between them written the same way
        $sample = reset($area['names']);
        $sample = reset($sample);
        $write  = null;
        if ($area['kind'] === 'rack' && preg_match('/^(.*?)(\d+)([\s\-_.\/]+)(\d+|[A-Z])$/', $sample, $m)) {
            [, $front, $b, $between, $s] = $m;
            $write = fn($bay, $shelf) => $front . str_pad((string) $bay, strlen($b), '0', STR_PAD_LEFT) . $between . (ctype_digit($s) ? str_pad((string) $shelf, strlen($s), '0', STR_PAD_LEFT) : ($shelf <= 26 ? chr(64 + $shelf) : $shelf));
        }
        $names = [];
        for ($bay = 1; $bay <= $area['bays']; $bay++) {
            for ($shelf = 1; $shelf <= $area['shelves']; $shelf++) {
                $names[] = [$area['names'][$bay][$shelf] ?? ($write ? $write($bay, $shelf) : null), $bay, $shelf, isset($area['names'][$bay][$shelf])];
            }
        }
        usort($names, fn($a, $b) => $b[3] <=> $a[3]);   // names from the file go first
        foreach ($names as [$name, $bay, $shelf]) {
            if ($name === null || $name === defaultSpotCode($area['code'], $area['kind'], $bay, $shelf)) continue;
            try {
                $rename->bind_param("siii", $name, $areaID, $bay, $shelf);
                $rename->execute();
            } catch (mysqli_sql_exception $e) {
                if ($e->getCode() !== 1062) throw $e;   // the usual name stays
            }
        }
    }
    return count($areas);
}

// Drafts: a file that was read and is being checked. One for each person, gone after a day.
function saveDraft($conn, $GroupID, $userID, array $sheet, array $choices) {
    $conn->query("DELETE FROM ImportDrafts WHERE CreatedAt < NOW() - INTERVAL 1 DAY OR UserID = " . (int) $userID);
    $data = gzcompress(json_encode($sheet, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE), 6);
    $text = json_encode($choices, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    $stmt = $conn->prepare("INSERT INTO ImportDrafts (GroupID, UserID, Data, Choices, CreatedAt) VALUES (?, ?, ?, ?, NOW())");
    $stmt->bind_param("iiss", $GroupID, $userID, $data, $text);
    $stmt->execute();
    return $stmt->insert_id;
}

function findDraft($conn, $GroupID, $userID, $id) {
    $stmt = $conn->prepare("SELECT Data, Choices FROM ImportDrafts WHERE DraftID = ? AND GroupID = ? AND UserID = ?");
    $stmt->bind_param("iii", $id, $GroupID, $userID);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row ? [json_decode(gzuncompress($row['Data']), true), json_decode($row['Choices'], true)] : null;
}
