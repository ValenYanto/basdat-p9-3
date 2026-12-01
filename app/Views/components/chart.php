<?php

declare(strict_types=1);
$points = $report['chart'];
$max = max(1, ...array_map(static fn ($row) => (float) $row['sales'], $points));
$hasSales = (bool) array_filter($points, static fn ($row) => (float) $row['sales'] > 0);
?>

<?php if (!$hasSales): ?>
<div class="empty chart-empty">
    <?= icon('report') ?>
    <h3>Belum ada pembayaran pada periode ini</h3>
    <p>Data simulasi sebelumnya berada di November 2026. Ubah periode atau selesaikan pesanan baru.</p>
    <div class="empty-actions">
        <a href="?days=30" class="button secondary">Lihat 30 hari</a><a href="/pos" class="text-link">Buat pesanan</a>
    </div>
</div>

<?php else:
    $coordinates = [];
    $count = count($points);
    foreach ($points as $index => $point) {
        $xPosition = $count === 1 ? 350 : 20 + ($index / max(1, $count - 1)) * 660;
        $yPosition = 190 - ((float) $point['sales'] / $max) * 158;
        $coordinates[] = [round($xPosition, 2), round($yPosition, 2)];
    }
    $line = implode(' ', array_map(static fn ($xy) => implode(',', $xy), $coordinates));
    $area =
        'M' .
        $coordinates[0][0] .
        ',190 L' .
        implode(' L', array_map(static fn ($xy) => implode(',', $xy), $coordinates)) .
        ' L' .
        $coordinates[array_key_last($coordinates)][0] .
        ',190 Z';
    ?>
<div
    class="sales-chart"
    role="img"
    aria-label="Omzet harian <?= e($report['from'] . ' hingga ' . $report['to']) ?>. Nilai tersedia pada tabel per hari."
>
    <div class="chart-scale">
        <span><?= rupiah($max) ?></span><span><?= rupiah($max / 2) ?></span><span>Rp 0</span>
    </div>
    <div class="chart-canvas">
        <svg viewBox="0 0 700 210" preserveAspectRatio="none" aria-hidden="true">
            <path class="chart-gridline" d="M0 32H700 M0 111H700 M0 190H700" />
            <path class="chart-area" d="<?= e($area) ?>" />
            <polyline class="chart-line" points="<?= e($line) ?>" />
            <?php
                foreach ($coordinates as $index => [$xPosition, $yPosition]):
                    if ($count <= 31):
                        ?>
            <circle class="chart-dot" cx="<?= e($xPosition) ?>" cy="<?= e($yPosition) ?>" r="3">
                <title><?= e($points[$index]['day'] . ' · ' . rupiah($points[$index]['sales'])) ?></title>
            </circle>
            <?php endif; ?>

            <?php endforeach; ?>
        </svg>
        <div class="chart-labels">
            <?php
                        foreach ($points as $index => $point):
                            if (
                                $count < 8 ||
                                $index === 0 ||
                                $index === $count - 1 ||
                                $index % max(1, (int) ceil($count / 6)) === 0
                            ):
                                ?>
            <span><?= e(date('d M', strtotime($point['day']))) ?></span>
            <?php endif; ?>

            <?php endforeach; ?>
        </div>
    </div>
</div>

<?php endif; ?>
<details class="chart-data">
    <summary>Lihat nilai per hari</summary>
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Tanggal</th>
                    <th class="num">Omzet PAID</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($points as $point): ?>
                <tr>
                    <td><?= e($point['day']) ?></td>
                    <td class="num"><?= rupiah($point['sales']) ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</details>
