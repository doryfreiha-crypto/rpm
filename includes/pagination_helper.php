<?php
/**
 * renderPagination — outputs a simple page-number bar.
 *
 * @param int      $currentPage   1-based current page
 * @param int      $totalPages    total number of pages
 * @param callable $urlFn         callable(int $page): string — returns the URL for a given page
 */
function renderPagination(int $currentPage, int $totalPages, callable $urlFn): void
{
    if ($totalPages <= 1) return;
    echo '<div class="pagination">';

    // Prev
    if ($currentPage > 1) {
        echo '<a class="pag-btn" href="' . e($urlFn($currentPage - 1)) . '">‹ Prev</a>';
    }

    // Page numbers (window of 7 centred on current)
    $start = max(1, $currentPage - 3);
    $end   = min($totalPages, $currentPage + 3);

    if ($start > 1) {
        echo '<a class="pag-btn" href="' . e($urlFn(1)) . '">1</a>';
        if ($start > 2) echo '<span class="pag-btn" style="cursor:default;border:none">…</span>';
    }

    for ($p = $start; $p <= $end; $p++) {
        $cls = $p === $currentPage ? 'pag-btn active' : 'pag-btn';
        echo '<a class="' . $cls . '" href="' . e($urlFn($p)) . '">' . $p . '</a>';
    }

    if ($end < $totalPages) {
        if ($end < $totalPages - 1) echo '<span class="pag-btn" style="cursor:default;border:none">…</span>';
        echo '<a class="pag-btn" href="' . e($urlFn($totalPages)) . '">' . $totalPages . '</a>';
    }

    // Next
    if ($currentPage < $totalPages) {
        echo '<a class="pag-btn" href="' . e($urlFn($currentPage + 1)) . '">Next ›</a>';
    }

    echo '</div>';
}
