<?php
// Barcodes. An item has its maker's barcode (Barcode) or, on labels printed here, its SKU as one.

// Some scanners read the 12 digits of a US barcode as 13 with a 0 in front
// and labels on boxes put the batch and date behind the item's number (GS1).
function codeParams($code) {
    $typed = $code;
    if (preg_match('/^(?:\][A-Za-z]\d)?\x1D?(?:01(\d{14}).|\(01\)(\d{14}))/', $code, $label)) {
        $code = preg_replace('/^0/', '', $label[1] ?: $label[2]);
    }
    $other = match (true) {
        (bool) preg_match('/^0\d{12}$/', $code) => substr($code, 1),
        (bool) preg_match('/^\d{12}$/', $code)  => "0$code",
        default                                 => $code,
    };
    return [$typed, $code, $other];
}

// The InventoryIDs (whole numbers, "0" for none) with this SKU or barcode, ready for IN (...).
// Two searches in one, because MySQL reads every item when it is a single OR.
function idsByCode($conn, $GroupID, $code) {
    $stmt = $conn->prepare("
        SELECT InventoryID FROM Inventory WHERE GroupID = ? AND SKU = ?
        UNION SELECT InventoryID FROM Inventory WHERE GroupID = ? AND Barcode IN (?, ?)");
    [$sku, $barcode, $other] = codeParams($code);
    $stmt->bind_param("isiss", $GroupID, $sku, $GroupID, $barcode, $other);
    $stmt->execute();
    $ids = array_map('intval', array_column($stmt->get_result()->fetch_all(MYSQLI_ASSOC), 'InventoryID'));
    $stmt->close();
    return $ids ? implode(',', $ids) : '0';
}

// What is wrong with a barcode someone typed, or null. $InventoryID is the item it is for.
function barcodeProblem($conn, $GroupID, $barcode, $InventoryID = 0) {
    if (!preg_match('/^[\x20-\x7E]{0,64}$/', $barcode)) {
        return 'A barcode can have up to 64 letters, numbers and signs.';
    }
    if ($barcode === '') {
        return null;
    }
    $stmt = $conn->prepare("SELECT Name FROM Inventory WHERE InventoryID <> ? AND InventoryID IN (" . idsByCode($conn, $GroupID, $barcode) . ") LIMIT 1");
    $stmt->bind_param("i", $InventoryID);
    $stmt->execute();
    $other = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $other ? "The barcode $barcode is already on {$other['Name']}." : null;
}

// The code for one unit with its batch and expiry date: a GS1 code when the item has a maker's barcode
// (8, 12, 13 or 14 digits), else just its own code
function labelCode($code, $lot = '', $expires = null) {
    if ($lot === '' && !$expires || !preg_match('/^(\d{8}|\d{12,14})$/', $code) || !preg_match('/^[\x21-\x7E]{0,20}$/', $lot)) {
        return $code;
    }
    return "\x1D01" . str_pad($code, 14, '0', STR_PAD_LEFT) . ($expires ? '17' . date('ymd', strtotime($expires)) : '') . ($lot !== '' ? "10$lot" : '');
}

// The bars and spaces of Code 128 (sets B and C) as an SVG, or null when the text can't be a barcode
// \x1D (FNC1) starts a GS1 code and ends a part of it that has no fixed length.
function code128Svg($text) {
    if (!preg_match('/^[\x1D\x20-\x7E]{1,64}$/', $text)) {
        return null;
    }
    static $widths = '212222222122222221121223121322131222122213122312132212221213221312231212112232122132122231113222123122123221223211221132221231213212223112312131311222321122321221312212322112322211212123212321232121111323131123131321112313132113132311211313231113231311112133112331132131113123113321133121313121211331231131213113213311213131311123311321331121312113312311332111314111221411431111111224111422121124121421141122141221112214112412122114122411142112142211241211221114413111241112134111111242121142121241114212124112124211411212421112421211212141214121412121111143111341131141114113114311411113411311113141114131311141411131211412211214211232';
    $values = [];
    $set = null;
    for ($i = 0, $length = strlen($text); $i < $length;) {
        if ($text[$i] === "\x1D") {
            if ($set === null) { $values[] = 105; $set = 'C'; }
            $values[] = 102;
            $i++;
            continue;
        }
        $digits = strspn($text, '0123456789', $i);
        // Pairs of digits take half the room in set C, which is worth a switch from 4 digits on
        if ($digits >= 4 && $digits % 2 === 0 || $set === 'C' && $digits >= 2) {
            if ($set !== 'C') { $values[] = $set === null ? 105 : 99; $set = 'C'; }
            $values[] = (int) substr($text, $i, 2);
            $i += 2;
        } else {
            if ($set !== 'B') { $values[] = $set === null ? 104 : 100; $set = 'B'; }
            $values[] = ord($text[$i++]) - 32;
        }
    }
    $sum = $values[0];
    foreach ($values as $n => $value) {
        $sum += $n * $value;
    }
    $values[] = $sum % 103;
    $path = '';
    $x = 10;   // the quiet zone a scanner needs
    foreach ($values as $value) {
        foreach (str_split(substr($widths, $value * 6, 6)) as $n => $width) {
            if ($n % 2 === 0) $path .= "M$x 0h{$width}v1h-{$width}z";
            $x += (int) $width;
        }
    }
    foreach (str_split('2331112') as $n => $width) {   // the end
        if ($n % 2 === 0) $path .= "M$x 0h{$width}v1h-{$width}z";
        $x += (int) $width;
    }
    return '<svg class="bars" viewBox="0 0 ' . ($x + 10) . ' 1" preserveAspectRatio="none" shape-rendering="crispEdges" aria-hidden="true"><path d="' . $path . '"/></svg>';
}
