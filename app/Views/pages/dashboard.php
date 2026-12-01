<?php

declare(strict_types=1);
require_once ROOT . '/app/Views/components/helpers.php';
$hour = (int) date('H');
$greeting = match (true) {
    $hour < 11 => 'pagi',
    $hour < 15 => 'siang',
    default => 'sore',
};
pagehead(
    'OWNER OVERVIEW',
    'Penjualan, dalam satu pandang.',
    'Selamat ' . $greeting . ', ' . $user['nama'] . '. Ini kabar workspace Anda.',
    '<div class="heading-actions"><a class="button secondary" href="' .
        e($_SERVER['REQUEST_URI']) .
        '">' .
        icon('refresh') .
        ' Refresh</a><a class="button primary" href="/pos">' .
        icon('plus') .
        ' Buat pesanan</a></div>',
);
require ROOT . '/app/Views/components/report-filter.php';
?>
<div class="stats-grid five-stats">
    <?php
    foreach (
        [
            ['Omzet PAID', rupiah($report['summary']['sales']), 'Pembayaran dalam periode', 'report'],
            ['Transaksi lunas', $report['summary']['orders'], 'Pesanan berhasil dicatat', 'orders'],
            ['Minuman terjual', $report['summary']['items'] . ' gelas', 'Jumlah item pesanan PAID', 'menu'],
            ['Pengeluaran', rupiah($report['expenses']), 'Biaya operasional periode', 'expenses'],
            ['Perhatian stok', count($report['low']) . ' bahan', 'Saldo saat ini ≤ minimum', 'bahan'],
        ] as $statIndex => [$label, $value, $sub, $ico]
    ):
        ?>
    <article class="stat-card <?= $statIndex === 0 ? 'stat-primary' : '' ?>">
        <div class="stat-label"><span><?= e($label) ?></span><?= icon($ico) ?></div>
        <strong><?= e($value) ?></strong><small><?= e($sub) ?></small>
    </article>

    <?php endforeach; ?>
</div>
<div class="dashboard-grid">
    <section class="panel chart-panel">
        <div class="panel-heading">
            <div>
                <p class="section-label">PERFORMA PENJUALAN</p>
                <h2>Ritme setiap seduhan</h2>
            </div>
            <span class="legend"><i></i> Omzet PAID</span>
        </div>
        <?php require ROOT . '/app/Views/components/chart.php'; ?>
    </section>
    <section class="panel top-menu-panel">
        <div class="panel-heading">
            <div>
                <p class="section-label">PILIHAN PELANGGAN</p>
                <h2>Menu paling diminati</h2>
            </div>
            <?= icon('leaf') ?>
        </div>

        <?php if (!$report['top']): ?>
        <div class="empty">
            <?= icon('menu') ?>
            <h3>Belum ada menu terjual</h3>
            <p>Pesanan lunas akan membentuk cerita penjualan Anda.</p>
            <a href="?days=30" class="button secondary">Lihat 30 hari</a>
        </div>
        <?php else: ?>
        <div class="top-list">
            <?php foreach (array_slice($report['top'], 0, 5) as $menuIndex => $item): ?>
            <div>
                <span class="rank"><?= str_pad((string) ($menuIndex + 1), 2, '0', STR_PAD_LEFT) ?></span><span
                    ><strong><?= e($item['nama_menu']) ?></strong><small><?= e($item['units']) ?> gelas terjual</small></span><b><?= rupiah($item['amount']) ?></b>
            </div>
            <?php endforeach; ?>
        </div>
        <a
            class="panel-bottom-link"
            href="/laporan?<?= e(http_build_query(['from' => $report['from'], 'to' => $report['to']])) ?>"
            >Buka laporan lengkap <?= icon('chevron') ?></a>
        <?php endif; ?>
    </section>
</div>
<div class="dashboard-grid lower-dashboard">
    <section class="panel">
        <div class="panel-heading">
            <div>
                <p class="section-label">AKTIVITAS TERBARU</p>
                <h2>Transaksi yang sudah tercatat</h2>
            </div>
            <a class="text-link" href="/pesanan?status=PAID">Semua pesanan</a>
        </div>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Pesanan / Waktu</th>
                        <th>Kasir</th>
                        <th>Metode</th>
                        <th class="num">Tagihan</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($report['recent'] as $recentOrder): ?>
                    <tr>
                        <td>
                            <a class="order-id" href="/pesanan/<?= e($recentOrder['id_pesanan']) ?>"
                                >#<?= str_pad((string) $recentOrder['id_pesanan'], 4, '0', STR_PAD_LEFT) ?></a><small class="block muted"
                                ><?= e(date('d M · H:i', strtotime($recentOrder['waktu_pembayaran']))) ?>
                                WIB</small>
                        </td>
                        <td><?= e($recentOrder['nama']) ?></td>
                        <td><span class="method-tag"><?= e($recentOrder['metode_pembayaran']) ?></span></td>
                        <td class="num strong"><?= rupiah($recentOrder['nominal']) ?></td>
                    </tr>
                    <?php
                    endforeach;
if (!$report['recent']):
    ?>
                    <tr>
                        <td colspan="4" class="empty-cell">
                            Belum ada pembayaran pada periode ini. Draft tetap dapat dilihat di Pesanan.
                        </td>
                    </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
    <section class="panel">
        <div class="panel-heading">
            <div>
                <p class="section-label">PERSEDIAAN SAAT INI</p>
                <h2>Siap untuk gelas berikutnya</h2>
            </div>
            <?= icon('bahan') ?>
        </div>
        <?php if (!$report['low']): ?>
        <div class="stock-ok">
            <span class="status-illustration"><?= icon('check') ?></span>
            <h3>Stok di atas batas minimum</h3>
            <p class="muted">Tetap cocokkan saldo sistem dengan stok fisik melalui opname.</p>
        </div>
        <?php else:
            foreach ($report['low'] as $ingredient):
                ?>
        <div class="stock-alert">
            <strong><?= e($ingredient['nama_bahan']) ?></strong><span><?= e($ingredient['stok'] . ' ' . $ingredient['satuan']) ?></span>
        </div>
        <?php endforeach; ?>

        <?php endif; ?>
        <a href="/bahan" class="button secondary full">Kelola persediaan</a>
    </section>
</div>
<p class="page-footnote">
    <?= icon('clock') ?> Diperbarui <?= date('d/m/Y H:i:s') ?> WIB. Omzet dikurangi pengeluaran bukan laba;
    HPP belum tersedia. Data simulasi akademik.
</p>
