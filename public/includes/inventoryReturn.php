<?php
// Builds the link back to the inventory list after an action, keeping the
// user's search, filters, sort and page. Only known filter keys are kept, so
// the posted value can't be used to redirect anywhere else. $extra adds
// page instructions such as ['add' => '1'] or ['edit' => $sku]. With item=SKU it goes back to that item's page.
function inventoryListUrl($returnQuery, $flashKey = null, $flashText = null, array $extra = []) {
    parse_str((string) $returnQuery, $query);
    if (is_string($query['item'] ?? null)) {
        return '../item.php?' . http_build_query(['sku' => $query['item']] + ($flashKey !== null ? [$flashKey => $flashText] : []) + array_intersect_key($extra, ['undo' => 1]));
    }
    $allowed = ['search', 'category', 'status', 'stock', 'supplier', 'sort', 'order', 'page'];
    $query = array_filter(array_intersect_key($query, array_flip($allowed)), 'is_string');
    $query = array_merge($query, $extra);
    if ($flashKey !== null) {
        $query[$flashKey] = $flashText;
    }
    return '../searchInventory.php' . ($query ? '?' . http_build_query($query) : '');
}
