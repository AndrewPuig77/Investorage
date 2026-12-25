<?php
// The rules for numbers on an order line, whoever sends them. Returns what is
// wrong as text, or null when the line is fine. The upper limits are the most
// the database columns can hold.
function orderLineProblem($price, $quantity, $lowStockWarning) {
    $text = fn($value) => is_string($value) || is_int($value) || is_float($value) ? trim((string) $value) : '';
    $isWhole = fn($value) => ctype_digit($text($value)) && (float) $text($value) <= 2147483647;

    if (!is_numeric($text($price)) || (float) $text($price) < 0 || (float) $text($price) > 9999999999.99) {
        return 'price must be a number, 0 or more';
    }
    if (!$isWhole($quantity)) {
        return 'quantity must be a whole number, 0 or more';
    }
    if (!$isWhole($lowStockWarning)) {
        return 'warning level must be a whole number, 0 or more';
    }
    return null;
}
