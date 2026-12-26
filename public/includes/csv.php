<?php
// Reading CSV files from other programs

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
        yield array_map(fn($cell) => trim((string) $cell), $row);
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
