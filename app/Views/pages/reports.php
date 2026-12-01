<?php

declare(strict_types=1);
require_once ROOT . '/app/Views/components/helpers.php';
pagehead(
    'INSIGHT / OWNER',
    'Laporan penjualan.',
    'Pendapatan tercatat dan biaya, tanpa asumsi laba.',
    '<a class="button primary" href="/laporan?' .
        e(http_build_query(['from' => $report['from'], 'to' => $report['to'], 'export' => 'csv'])) .
        '">' .
        icon('report') .
        ' Ekspor CSV</a>',
);
require ROOT . '/app/Views/components/report-filter.php';
?>
<div class="stats-grid">
    <?php
    foreach (
        [
            ['Omzet PAID', rupiah($report['summary']['sales']), 'Pembayaran dalam rentang'],
            ['Transaksi lunas', $report['summary']['orders'], 'Draft dan batal tidak dihitung'],
            ['Pengeluaran', rupiah($report['expenses']), 'Biaya operasional tercatat'],
            ['Gaji periode', rupiah($report['salary']), 'Bulan periode, dapat belum dibayar'],
        ] as $statIndex => [$label, $value, $helper]
    ):
        ?>
    <article class="stat-card <?= $statIndex === 0 ? 'stat-primary' : '' ?>">
        <span><?= e($label) ?></span><strong><?= e($value) ?></strong><small><?= e($helper) ?></small>
    </article>
    <?php endforeach; ?>
</div>
<section class="panel">
    <div class="panel-heading">
        <div>
            <p class="section-label">GRAFIK PEMBAYARAN</p>
            <h2>Pergerakan omzet harian</h2>
        </div>
        <span class="legend"><i></i> <?= e($report['from'] . ' — ' . $report['to']) ?></span>
    </div>
    <?php require ROOT . '/app/Views/components/chart.php'; ?>
</section>
<div class="dashboard-grid report-analysis">
    <?php
        foreach (
            [
                [
                    'Metode pembayaran',
                    'methods',
                    ['metode_pembayaran' => 'Metode', 'orders' => 'Transaksi', 'amount' => 'Nominal'],
                ],
                [
                    'Penjualan per kasir',
                    'cashiers',
                    ['nama' => 'Kasir', 'orders' => 'Transaksi', 'amount' => 'Omzet'],
                ],
                [
                    'Menu terlaris',
                    'top',
                    ['nama_menu' => 'Minuman', 'units' => 'Gelas', 'amount' => 'Nilai penjualan'],
                ],
                [
                    'Estimasi bahan terpakai',
                    'usage',
                    ['nama_bahan' => 'Bahan', 'quantity' => 'Estimasi', 'satuan' => 'Satuan'],
                ],
            ] as [$heading, $source, $columns]
        ):
            ?>
    <section class="panel">
        <div class="panel-heading">
            <div>
                <p class="section-label">ANALISIS PERIODE</p>
                <h2><?= e($heading) ?></h2>
            </div>
        </div>
        <?php if ($source === 'usage'): ?>
        <p class="analysis-note">
            Menggunakan resep saat ini, bukan komposisi historis. Lihat Bahan baku untuk ledger aktual Fase 4.
        </p>
        <?php endif; ?>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <?php foreach ($columns as $key => $label): ?>
                        <th
                            class="<?= in_array($key, ['amount', 'orders', 'units', 'quantity'], true) ? 'num' : '' ?>"
                        >
                            <?= e($label) ?>
                        </th>
                        <?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($report[$source] as $row): ?>
                    <tr>
                        <?php foreach ($columns as $key => $label): ?>
                        <td
                            class="<?= in_array($key, ['amount', 'orders', 'units', 'quantity'], true) ? 'num' : '' ?>"
                        >
                            <?= $key === 'amount' ? rupiah($row[$key]) : e($row[$key]) ?>
                        </td>
                        <?php endforeach; ?>
                    </tr>
                    <?php
                    endforeach;
            if (!$report[$source]):
                ?>
                    <tr>
                        <td colspan="3" class="empty-cell">Tidak ada data pada rentang ini.</td>
                    </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>

    <?php endforeach; ?>
</div>
<p class="page-footnote">
    <?= icon('info') ?> Omzet dikurangi biaya operasional bukan laba. HPP belum tersedia. Gaji dikelompokkan
    berdasarkan periode bulan. Seluruh data simulasi akademik.
</p>
