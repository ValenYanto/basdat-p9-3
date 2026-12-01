<?php

declare(strict_types=1);
?>
<form method="get" class="filter-bar report-filter" data-loading>
    <div class="segmented">
        <?php foreach ([1 => 'Hari ini', 7 => '7 hari', 30 => '30 hari'] as $days => $label): ?>
        <a
            href="?days=<?= $days ?>"
            class="<?= !isset($_GET['from']) && (int) ($_GET['days'] ?? 1) === $days ? 'selected' : '' ?>"
            ><?= $label ?></a>
        <?php endforeach; ?>
    </div>
    <div class="date-range">
        <label
            ><span class="sr-only">Tanggal awal</span><input type="date" name="from" value="<?= e($report['from']) ?>" required /></label><span>—</span><label
            ><span class="sr-only">Tanggal akhir</span><input type="date" name="to" value="<?= e($report['to']) ?>" required /></label><button class="button secondary" type="submit">Terapkan</button>
    </div>
</form>
