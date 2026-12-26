<?php
// Shared by the two order lists, orderManagement.php (incoming) and exportWarehouseView.php (outgoing)
include 'includes/pager.php';

const ORDERS_PER_PAGE = 25;

// A bound query's rows
function orderRows($conn, $sql, $types, array $values) {
    $stmt = $conn->prepare($sql);
    $stmt->bind_param($types, ...$values);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $rows;
}

// "Desk Lamp, Chair, Mouse and 4 more", from the first three names on separate lines
function orderNames($names, $count) {
    $names = array_values(array_filter(explode("\n", (string) $names), 'strlen'));
    if (!$names) {
        return 'No items';
    }
    $rest = $count - count($names);
    return own(implode(', ', $names)) . ($rest > 0 ? ' and ' . number_format($rest) . ' more' : '');
}

// The two tabs, the search box, and what comes with them
function orderTabs($current, $incoming, $outgoing) {
    $tab = fn($page, $label, $count) => '<a href="' . $page . '"' . ($page === $current ? ' class="active" aria-current="page"' : '') . '>' . $label . ' <span class="tab-count">' . number_format($count) . '</span></a>';
    return '<nav class="tabs" aria-label="Which orders">' . $tab('orderManagement.php', 'Coming in', $incoming) . $tab('exportWarehouseView.php', 'Going out', $outgoing) . '</nav>';
}

const ORDER_SCRIPT = <<<'JS'
<script>
  // Ask before deleting
  document.addEventListener('submit', function (e) {
    if (e.target.dataset.confirm && !window.confirm(e.target.dataset.confirm)) e.preventDefault();
  });
</script>
JS;
