<?php
// Reading CSV files from other programs, and writing our own

// A spreadsheet runs a cell that starts with one of these as a formula, so someone could hide one in a name.
// An apostrophe in front makes it plain text. Numbers are left alone, and readCell() takes it off again.
function safeCell($value) {
    $value = (string) $value;
    return $value !== '' && strpbrk($value[0], "=+-@\t\r") !== false && !is_numeric($value) ? "'" . $value : $value;
}

function putRow($file, array $row) {
    fputcsv($file, array_map('safeCell', $row), ',', '"', '');
}

function readCell($value) {
    $value = trim((string) $value);
    return preg_match("/^'[=+\-@]/", $value) ? substr($value, 1) : $value;
}

// Hands over the heading row, then each row, every cell trimmed. Knows commas and semicolons, and Excel's hidden mark.
function csvRows($path) {
    $file = fopen($path, 'r');
    $first = (string) fgets($file);
    $separator = substr_count($first, ';') > substr_count($first, ',') ? ';' : ',';
    rewind($file);
    if (fread($file, 3) !== "\xEF\xBB\xBF") {
        rewind($file);
    }
    while (($row = fgetcsv($file, 0, $separator, '"', '')) !== false) {
        yield array_map('readCell', $row);
    }
    fclose($file);
}

// Where each heading is: ['lineitem sku' => 17]
function csvColumns(array $headings) {
    return array_flip(array_reverse(array_map(fn($heading) => strtolower($heading), $headings), true));
}

// The uploaded file, or null when there is none that can be read
function uploadedFile($name) {
    $file = $_FILES[$name] ?? null;
    return is_array($file) && is_string($file['tmp_name']) && $file['error'] === UPLOAD_ERR_OK && $file['size'] > 0 ? $file['tmp_name'] : null;
}
