<?php

declare(strict_types=1);
function icon(string $name): string
{
    $paths = [
        'info' => 'M12 8h.01 M12 11v6 M22 12a10 10 0 11-20 0 10 10 0 0120 0',
        'arrow' => 'M5 12h14 M14 7l5 5-5 5',
        'chevron' => 'M9 5l7 7-7 7',
        'minus' => 'M5 12h14',
        'dashboard' => 'M3 3h7v7H3z M14 3h7v7h-7z M3 14h7v7H3z M14 14h7v7h-7z',
        'pos' => 'M5 4h14v16H5z M8 8h8 M8 12h3 M8 16h8',
        'orders' => 'M8 3h12v18H4V7z M8 3v5H4 M8 12h8 M8 16h6',
        'menu' => 'M4 4h16v16H4z M8 8h8 M8 12h8 M8 16h4',
        'bahan' => 'M3 7l9-4 9 4-9 4z M3 7v10l9 4 9-4V7 M12 11v10',
        'resep' => 'M4 4h7a3 3 0 013 3v14a4 4 0 00-4-2H4z M14 7a3 3 0 013-3h3v15h-3a4 4 0 00-3 2',
        'expenses' => 'M3 7h18v13H3z M3 7V4h15v3 M15 12h6v4h-6z',
        'users' =>
            'M16 21v-2a4 4 0 00-4-4H6a4 4 0 00-4 4v2 M9 11a4 4 0 100-8 4 4 0 000 8 M22 21v-2a4 4 0 00-3-3.87 M16 3a4 4 0 010 8',
        'report' => 'M4 3v18h17 M8 16v-5 M13 16V7 M18 16V4',
        'search' => 'M21 21l-5-5 M18 10a8 8 0 11-16 0 8 8 0 0116 0',
        'plus' => 'M12 5v14 M5 12h14',
        'logout' => 'M9 21H3V3h6 M10 12h11 M17 8l4 4-4 4',
        'refresh' => 'M20 8a8 8 0 10.5 7 M20 3v5h-5',
        'check' => 'M5 12l4 4L19 6',
        'leaf' => 'M20 3C9 2 3 7 5 15c7 7 16 0 15-12z M5 20L15 9',
        'print' => 'M6 8V3h12v5 M6 17H3V8h18v9h-3 M6 13h12v8H6z',
        'close' => 'M6 6l12 12 M18 6L6 18',
        'clock' => 'M12 8v5l3 2 M22 12a10 10 0 11-20 0 10 10 0 0120 0',
    ];
    return '<svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="' .
        ($paths[$name] ?? $paths['leaf']) .
        '"/></svg>';
}
function badge(string $status): string
{
    return '<span class="badge ' .
        strtolower(e($status)) .
        '">' .
        e(
            [
                'PAID' => 'Lunas',
                'DRAFT' => 'Draft',
                'CANCELED' => 'Dibatalkan',
                'AKTIF' => 'Aktif',
                'NONAKTIF' => 'Nonaktif',
            ][$status] ?? $status,
        ) .
        '</span>';
}
function pagination(int $total, int $page, int $perPage = 12): void
{
    if ($total <= $perPage) {
        return;
    }
    echo '<nav class="pagination" aria-label="Halaman data"><span>' .
        e($total) .
        ' data · Halaman ' .
        e($page) .
        ' dari ' .
        ceil($total / $perPage) .
        '</span><div>';
    foreach ([$page - 1 => 'Sebelumnya', $page + 1 => 'Berikutnya'] as $pageNumber => $label) {
        if ($pageNumber < 1 || $pageNumber > ceil($total / $perPage)) {
            continue;
        }
        $queryParameters = $_GET;
        $queryParameters['page'] = $pageNumber;
        echo '<a class="button secondary small" href="?' .
            e(http_build_query($queryParameters)) .
            '">' .
            $label .
            '</a> ';
    }
    echo '</div></nav>';
}
function pagehead(string $eyebrow, string $title, string $description, string $action = ''): void
{
    echo '<header class="page-head"><div><p class="eyebrow">' .
        e($eyebrow) .
        '</p><h1>' .
        e($title) .
        '</h1><p class="muted">' .
        e($description) .
        '</p></div>' .
        $action .
        '</header>';
}

function quantity_id(mixed $value): string
{
    return rtrim(rtrim(number_format((float) $value, 3, ',', '.'), '0'), ',');
}
