<?php

declare(strict_types=1);
require_once ROOT . '/app/Views/components/helpers.php';
$user = $user ?? null;
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$isLogin = $path === '/login';
$isReceipt = str_ends_with((string) $path, '/struk');
$isPos = $path === '/pos';
$brandName = env('APP_NAME', 'TEH SARI');
$pageClass = 'app-page';
if ($isLogin) {
    $pageClass = 'login-page';
} elseif ($isReceipt) {
    $pageClass = 'receipt-page';
}
if ($isPos) {
    $pageClass .= ' pos-page';
}
?>
<!doctype html>
<html lang="id">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width,initial-scale=1" />
        <meta name="csrf-token" content="<?= e($_SESSION['_csrf']) ?>" />
        <meta name="theme-color" content="#194B38" />
        <title><?= e($title ?? 'Operasional') ?> · <?= e($brandName) ?></title>
        <link rel="icon" href="/assets/images/mark.svg" type="image/svg+xml" />
        <link rel="stylesheet" href="/assets/css/tokens.css" />
        <link rel="stylesheet" href="/assets/css/app.css" />
        <script type="module" src="/assets/js/app.js"></script>
    </head>
    <body class="<?= $pageClass ?>">
        <a class="skip-link" href="#main">Lewati ke konten</a>

        <?php if ($user && !$isReceipt): ?>
        <aside class="sidebar" id="sidebar" aria-label="Workspace Teh Sari">
            <a class="brand" href="<?= $user['is_owner'] ? '/dashboard' : '/pos' ?>">
                <img src="/assets/images/mark.svg" alt="" width="40" height="40" />
                <span><?= e($brandName) ?><small>THE DAILY TEA WORKSPACE</small></span>
            </a>
            <div class="workspace">
                <span class="workspace-mark"><?= icon('leaf') ?></span>
                <div><strong>Teh Sari</strong><small>Takeaway tea atelier</small></div>
                <span class="workspace-role"><?= $user['is_owner'] ? 'Owner' : 'Kasir' ?></span>
            </div>
            <nav aria-label="Navigasi utama" class="sidebar-nav">
                <p class="nav-label">LAYANAN HARIAN</p>

                <?php
                $links = $user['is_owner'] ? ['/dashboard' => ['dashboard', 'Ringkasan']] : [];
            $links += ['/pos' => ['pos', 'Kasir / POS'], '/pesanan' => ['orders', 'Pesanan']];
            if ($user['is_owner']) {
                $links += [
                    '/menu' => ['menu', 'Menu minuman'],
                    '/bahan' => ['bahan', 'Bahan baku'],
                    '/resep' => ['resep', 'Resep & komposisi'],
                ];
            }
            foreach ($links as $link => [$iconName, $label]):
                $active = $path === $link || ($link === '/pesanan' && str_starts_with((string) $path, '/pesanan/'));
                ?>
                <a
                    href="<?= $link ?>"
                    class="nav-link <?= $active ? 'active' : '' ?>"
                    <?= $active ? 'aria-current="page"' : '' ?>
                >
                    <?= icon($iconName) ?><span><?= e($label) ?></span>

                    <?php
                    if ($link === '/pesanan'):
                        $drafts = (new App\Repositories\OrderRepository())->draftCount($user);
                        if ($drafts):
                            ?>
                    <span class="nav-count" aria-label="<?= e($drafts) ?> draft"><?= e($drafts) ?></span>
                    <?php endif; ?>

                    <?php endif; ?>
                </a>

                <?php endforeach; ?>

                <?php if ($user['is_owner']): ?>
                <p class="nav-label">KELOLA USAHA</p>

                <?php
                foreach (
                    [
                        '/pengeluaran' => ['expenses', 'Pengeluaran'],
                        '/karyawan' => ['users', 'Karyawan'],
                        '/gaji' => ['expenses', 'Gaji karyawan'],
                        '/laporan' => ['report', 'Laporan penjualan'],
                        '/pengguna' => ['users', 'Pengguna & akses'],
                    ] as $link => [$iconName, $label]
                ):
                    ?>
                <a
                    href="<?= $link ?>"
                    class="nav-link <?= $path === $link ? 'active' : '' ?>"
                    <?= $path === $link ? 'aria-current="page"' : '' ?>
                    ><?= icon($iconName) ?><span><?= e($label) ?></span></a>

                <?php endforeach; ?>

                <?php endif; ?>
            </nav>
            <div class="sidebar-bottom">
                <p class="sidebar-note"><?= icon('leaf') ?> Satu gelas. Satu catatan.</p>
                <div class="account">
                    <span class="avatar"><?= e(mb_substr($user['nama'], 0, 1)) ?></span>
                    <div>
                        <strong><?= e($user['nama']) ?></strong><small><?= $user['is_owner'] ? 'Owner workspace' : 'Kasir takeaway' ?></small>
                    </div>
                    <form method="post" action="/logout">
                        <?= csrf() ?><button class="icon-button" aria-label="Keluar akun" title="Keluar akun">
                            <?= icon('logout') ?>
                        </button>
                    </form>
                </div>
            </div>
        </aside>
        <button type="button" class="nav-backdrop" aria-label="Tutup navigasi" data-nav-close hidden></button>
        <div class="app-shell">
            <header class="topbar">
                <button
                    type="button"
                    class="icon-button mobile-menu"
                    data-sidebar
                    aria-label="Buka navigasi"
                    aria-controls="sidebar"
                    aria-expanded="false"
                >
                    <?= icon('menu') ?>
                </button>
                <div class="breadcrumb">
                    <span>Teh Sari</span><span class="breadcrumb-separator">/</span><strong><?= e($title) ?></strong>
                </div>
                <div class="topbar-end">
                    <span class="service-label">Takeaway only</span><time id="wib-clock" datetime="<?= date('c') ?>"><?= e(date('d M Y · H:i')) ?> WIB</time><span
                        class="topbar-avatar"
                        aria-label="Peran <?= $user['is_owner'] ? 'Owner' : 'Kasir' ?>"
                        ><?= e(mb_substr($user['nama'], 0, 1)) ?></span>
                </div>
            </header>

            <?php endif; ?>
            <main id="main" class="<?= $user && !$isReceipt ? 'main-content' : '' ?>">
                <?php
                    if (isset($_SESSION['flash']) && !$isLogin):
                        [$kind, $flashMessage] = $_SESSION['flash'];
                        unset($_SESSION['flash']);
                        ?>
                <div class="notice <?= e($kind) ?>" role="<?= $kind === 'error' ? 'alert' : 'status' ?>">
                    <?= icon($kind === 'error' ? 'info' : 'check') ?><span><?= e($flashMessage) ?></span>
                </div>

                <?php endif; ?>
                <?= $content ?>
            </main>

            <?php if ($user && !$isReceipt): ?>
            <footer class="app-footer">
                <span>TEH SARI / OPERATIONS</span><span>Data simulasi akademik <span aria-hidden="true">·</span> <?= date('Y') ?></span>
            </footer>
        </div>

        <?php endif; ?>
        <div id="toast" role="status" aria-live="polite" class="toast" hidden></div>
        <dialog
            id="confirm-dialog"
            class="confirmation-dialog"
            aria-labelledby="confirm-title"
            aria-describedby="confirm-message"
        >
            <form method="dialog">
                <div class="dialog-heading">
                    <span class="dialog-symbol"><?= icon('info') ?></span><button class="icon-button" value="cancel" aria-label="Tutup dialog">
                        <?= icon('close') ?>
                    </button>
                </div>
                <p class="eyebrow">KONFIRMASI TINDAKAN</p>
                <h2 id="confirm-title">Periksa sebelum melanjutkan</h2>
                <p id="confirm-message"></p>
                <div class="dialog-actions">
                    <button class="button secondary" value="cancel">Kembali</button><button class="button danger" value="confirm">Ya, lanjutkan</button>
                </div>
            </form>
        </dialog>
    </body>
</html>
