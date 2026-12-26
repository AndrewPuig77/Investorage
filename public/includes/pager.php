<?php
// Back, the first page, the ones around this one, the last page, Next. $url turns a page number into a link.
function pager($page, $totalPages, callable $url) {
    if ($totalPages < 2) {
        return '';
    }
    $link = fn($to, $text, $more = '') => '<a href="' . htmlspecialchars($url($to)) . '"' . $more . '>' . $text . '</a>';
    $html = $page > 1 ? $link($page - 1, 'Back') : '';
    $last = 0;
    foreach (array_unique([1, ...range(max(1, $page - 1), min($totalPages, $page + 1)), $totalPages]) as $n) {
        if ($n > $last + 1) {
            $html .= '<span aria-hidden="true">&hellip;</span>';
        }
        $html .= $link($n, number_format($n), ' aria-label="Page ' . $n . '"' . ($n === $page ? ' aria-current="page"' : ''));
        $last = $n;
    }
    return '<nav class="pages" aria-label="Pages">' . $html . ($page < $totalPages ? $link($page + 1, 'Next') : '') . '</nav>';
}
