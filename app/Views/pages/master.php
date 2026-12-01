<?php

declare(strict_types=1);
require_once ROOT . '/app/Views/components/helpers.php';
$moduleConfig = $m;
$descriptions = [
    'menu' => 'Racikan, harga dan ketersediaan dalam satu katalog.',
    'bahan' => 'Saldo yang jelas. Setiap perubahan punya jejak.',
    'pengeluaran' => 'Biaya sehari-hari, dicatat dengan tertib.',
    'karyawan' => 'Tim di balik setiap seduhan. Seluruh data adalah simulasi.',
    'gaji' => 'Satu karyawan, satu periode. Catatan gaji tetap utuh.',
];
pagehead(
    'KELOLA USAHA / OWNER',
    $moduleConfig['title'],
    $descriptions[$module],
    '<a class="button primary" href="/' .
        $module .
        '?new=1#editor">' .
        icon('plus') .
        ' Tambah ' .
        $moduleConfig['singular'] .
        '</a>',
);
$old = $_SESSION['old'] ?? [];
$data = $old ?: $edit ?? [];
$showForm =
    isset($_GET['new']) ||
    $edit ||
    ($old && array_key_exists(array_key_first($moduleConfig['fields']), $old));
$fieldErrors = $_SESSION['errors'] ?? [];
?>

<?php if ($module === 'pengeluaran'): ?>
<section class="panel compact-panel">
    <form class="filter-bar wrap" method="get">
        <label
            >Dari tanggal<input
                type="date"
                name="from"
                value="<?= e($_GET['from'] ?? date('Y-m-01')) ?>"
                required /></label><label
            >Sampai tanggal<input
                type="date"
                name="to"
                value="<?= e($_GET['to'] ?? date('Y-m-d')) ?>"
                required /></label><button class="button secondary">Hitung periode</button>
        <div class="period-total">
            <span class="section-label">PENGELUARAN PERIODE</span><strong><?= rupiah($rangeTotal) ?></strong>
        </div>
    </form>
    <p class="caption muted">
        Total mengikuti rentang di atas. Daftar di bawah menampilkan seluruh catatan sesuai pencarian.
    </p>
</section>

<?php endif; ?>

<?php if ($showForm): ?>
<section class="panel editor-panel" id="editor">
    <div class="panel-heading">
        <div>
            <p class="eyebrow"><?= $edit ? 'PERBARUI DATA' : 'CATATAN BARU' ?></p>
            <h2><?= $edit ? 'Edit' : 'Tambah' ?> <?= e($moduleConfig['singular']) ?></h2>
            <p class="muted">Kolom bertanda * wajib diisi.</p>
        </div>
        <a href="/<?= e($module) ?>" class="icon-button" data-editor-close aria-label="Tutup form"
            ><?= icon('close') ?></a>
    </div>

    <?php if (($_SESSION['flash'][0] ?? '') === 'error'): ?>
    <div class="notice error" role="alert"><?= e($_SESSION['flash'][1]) ?></div>
    <?php endif; ?>
    <form
        method="post"
        action="/<?= e($module) ?><?= $edit ? '/' . e($edit[$moduleConfig['pk']]) . '/update' : '' ?>"
        class="form-grid"
        data-loading
    >
        <?= csrf() ?><input
            type="hidden"
            name="_return"
            value="/<?= e($module) ?>?<?= $edit ? 'edit=' . e($edit[$moduleConfig['pk']]) . ($module === 'gaji' ? '&periode=' . e($edit['periode']) : '') : 'new=1' ?>"
        />

        <?php if ($module === 'gaji'): ?>
        <input
            type="hidden"
            name="original_period"
            value="<?= e($edit['periode'] ?? ($data['periode'] ?? date('Y-m-01'))) ?>"
        />
        <?php endif; ?>

        <?php
        foreach ($moduleConfig['fields'] as $key => [$label, $type]):
            $value =
                $data[$key] ??
                match ($type) {
                    'select' => $moduleConfig['fields'][$key][2][0],
                    'datetime-local' => date('Y-m-d\TH:i'),
                    'date' => date('Y-m-01'),
                    'stock' => '100',
                    default => '',
                };
            if ($type === 'datetime-local' && $value) {
                $value = date('Y-m-d\TH:i', strtotime($value));
            }
            $inputType = match ($type) {
                'money', 'stock' => 'number',
                'nullable-date' => 'date',
                default => $type,
            };
            $inputConstraints = match ($type) {
                'money' => 'min="0.01" max="9999999999.99" step="0.01"',
                'stock' => 'min="0" step="0.001"',
                default => '',
            };
            $error = $fieldErrors[$key] ?? null;
            $invalid = $error ? ' aria-invalid="true" aria-describedby="error-' . e($key) . '"' : '';
            ?>
        <label for="field-<?= e($key) ?>"
            ><?= e($label) ?><?= in_array($type, ['optional', 'nullable-date'], true) ? '' : ' *' ?>
            <?php if ($type === 'select'): ?>
            <select id="field-<?= e($key) ?>" name="<?= e($key) ?>" <?= $invalid ?>>
                <?php foreach ($moduleConfig['fields'][$key][2] as $option): ?>
                <option <?= $value === $option ? 'selected' : '' ?>><?= e($option) ?></option>
                <?php endforeach; ?>
            </select>

            <?php elseif ($type === 'employee'): ?>
            <select id="field-<?= e($key) ?>" name="<?= e($key) ?>" required<?= $invalid ?>>
                <?php foreach ($employees as $employee): ?>
                <option
                    value="<?= e($employee['id_karyawan']) ?>"
                    <?= (string) $value === (string) $employee['id_karyawan'] ? 'selected' : '' ?>
                >
                    <?= e($employee['nama_karyawan']) ?>
                </option>
                <?php endforeach; ?>
            </select>

            <?php elseif ($type === 'optional'): ?>
            <textarea
                id="field-<?= e($key) ?>"
                name="<?= e($key) ?>"
                maxlength="1000"
                rows="3"
                <?= $invalid ?>
            >
<?= e($value) ?></textarea>

            <?php else: ?>
            <input
                id="field-<?= e($key) ?>"
                name="<?= e($key) ?>"
                type="<?= $inputType ?>"
                value="<?= e($value) ?>"
                <?= $type === 'nullable-date' ? '' : 'required' ?>
                <?= $inputConstraints ?>
                <?= $type === 'text' ? 'maxlength="' . e($moduleConfig['fields'][$key][2]) . '"' : '' ?><?= $invalid ?>
            />

            <?php endif; ?>

            <?php if ($error): ?>
            <small id="error-<?= e($key) ?>" class="field-error"><?= e($error) ?></small>
            <?php endif; ?>

            <?php if ($key === 'periode'): ?>
            <small>Tanggal 1 setiap bulan. Kunci periode dipertahankan saat edit.</small>
            <?php elseif ($key === 'stok_minimum'): ?>
            <small>Batas penanda stok perlu perhatian, bukan saldo awal.</small>
            <?php elseif ($key === 'harga'): ?>
            <small>Harga baru tidak mengubah harga snapshot pada pesanan lama.</small>
            <?php endif; ?>
        </label>

        <?php endforeach; ?>
        <div class="form-actions">
            <button class="button primary" type="submit">Simpan <?= e($moduleConfig['singular']) ?></button><a class="button secondary" href="/<?= e($module) ?>">Batal</a>
        </div>
    </form>
</section>

<?php endif; ?>
<section class="panel data-panel">
    <div class="panel-heading">
        <div>
            <p class="section-label">DATA WORKSPACE</p>
            <h2>Daftar <?= e($moduleConfig['singular']) ?> <span class="count"><?= e($total) ?></span></h2>
        </div>
        <form method="get" class="search-inline">
            <label class="search-field"
                ><?= icon('search') ?><span class="sr-only">Cari <?= e($moduleConfig['singular']) ?></span><input
                    type="search"
                    name="q"
                    placeholder="Cari <?= e($moduleConfig['singular']) ?>…"
                    value="<?= e($_GET['q'] ?? '') ?>" /></label><button class="button secondary">Cari</button>
        </form>
    </div>
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>ID</th>
                    <?php foreach ($moduleConfig['fields'] as $key => [$label, $type]): ?>
                    <th class="<?= in_array($type, ['money', 'stock'], true) ? 'num' : '' ?>">
                        <?= e(str_replace(' (Rp)', '', $label)) ?>
                    </th>
                    <?php
                    endforeach;
if ($module === 'bahan'):
    ?>
                    <th class="num">Saldo stok</th>
                    <th>Kondisi</th>
                    <?php endif; ?>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($rows as $row): ?>
                <tr>
                    <td class="muted">#<?= e($row[$moduleConfig['pk']]) ?></td>

                    <?php
    foreach ($moduleConfig['fields'] as $key => [$label, $type]):
        $value = $row[$key];
        $cellClass = match (true) {
            in_array($type, ['money', 'stock'], true) => 'num',
            $type === 'optional' => 'cell-note',
            default => '',
        };
        ?>
                    <td class="<?= $cellClass ?>">
                        <?php if ($type === 'money'): ?>
                        <?= rupiah($value) ?>
                        <?php elseif ($type === 'select' && str_starts_with($key, 'status')): ?>
                        <?= badge($value) ?>
                        <?php elseif ($type === 'stock'): ?>
                        <?= quantity_id($value) ?>
                        <?php elseif ($type === 'employee'):
                            foreach ($employees as $employee) {
                                if ($employee['id_karyawan'] === $value) {
                                    echo e($employee['nama_karyawan']);
                                }
                            }
                            ?>

                        <?php elseif ($type === 'datetime-local'): ?>
                        <?= e(date('d M Y · H:i', strtotime($value))) ?>
                        <?php else: ?>
                        <?= e($value ?? '—') ?>
                        <?php endif; ?>
                    </td>

                    <?php endforeach; ?>

                    <?php
                    if ($module === 'bahan'):
                        $low = (float) $row['stok'] <= (float) $row['stok_minimum'];
                        ?>
                    <td class="num strong <?= $low ? 'danger-text' : '' ?>">
                        <?= e(quantity_id($row['stok']) . ' ' . $row['satuan']) ?>
                    </td>
                    <td>
                        <span class="badge <?= $low ? 'draft' : 'paid' ?>"
                            ><?= $low ? 'Perlu perhatian' : 'Di atas minimum' ?></span>
                    </td>
                    <?php endif; ?>
                    <td>
                        <div class="row-actions">
                            <a
                                class="button secondary small"
                                href="/<?= e($module) ?>?edit=<?= e($row[$moduleConfig['pk']]) ?><?= $module === 'gaji' ? '&periode=' . e($row['periode']) : '' ?>#editor"
                                >Edit</a>

                            <?php
                                $archive = (bool) $row['_has_history'];
                    $deleteExplanation = match (true) {
                        $archive => 'Riwayat tersimpan dan data tidak dihapus permanen.',
                        $module === 'bahan' => 'Bahan yang dipakai resep atau ledger tidak dapat dihapus.',
                        default => 'Tindakan ini akan dicatat pada audit.',
                    };
                    ?>
                            <form
                                method="post"
                                action="/<?= e($module) ?>/<?= e($row[$moduleConfig['pk']]) ?>/delete"
                                data-confirm="<?= $archive ? 'Nonaktifkan' : 'Hapus' ?> <?= e($moduleConfig['singular']) ?> #<?= e($row[$moduleConfig['pk']]) ?>? <?= $deleteExplanation ?>"
                            >
                                <?= csrf() ?><input type="hidden" name="_return" value="/<?= e($module) ?>" />
                                <?php if ($module === 'gaji'): ?>
                                <input type="hidden" name="periode" value="<?= e($row['periode']) ?>" />
                                <?php endif; ?>
                                <button class="text-button danger-text">
                                    <?= $archive ? 'Nonaktifkan' : 'Hapus' ?>
                                </button>
                            </form>

                            <?php if ($module === 'bahan'): ?>
                            <button
                                class="button secondary small"
                                type="button"
                                data-stock-id="<?= e($row['id_bahan']) ?>"
                                data-stock-name="<?= e($row['nama_bahan']) ?>"
                                data-stock-unit="<?= e($row['satuan']) ?>"
                            >
                                Mutasi stok
                            </button>
                            <?php endif; ?>
                        </div>
                    </td>
                </tr>

                <?php
                endforeach;
if (!$rows):
    ?>
                <tr>
                    <td colspan="10" class="empty-cell">
                        <h3>Belum ada data yang cocok</h3>
                        <p>Ubah pencarian atau tambahkan catatan baru.</p>
                        <a class="button secondary" href="/<?= e($module) ?>?new=1"
                            >Tambah <?= e($moduleConfig['singular']) ?></a>
                    </td>
                </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php pagination($total, $page); ?>
</section>

<?php if ($module === 'bahan'): ?>
<section class="panel">
    <div class="panel-heading">
        <div>
            <p class="section-label">LEDGER PERSEDIAAN</p>
            <h2>Jejak perubahan stok</h2>
            <p class="muted">30 mutasi terbaru. Saldo awal Fase 3 tidak dipotong ulang.</p>
        </div>
        <?= icon('clock') ?>
    </div>
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Waktu WIB</th>
                    <th>Bahan</th>
                    <th>Jenis</th>
                    <th class="num">Perubahan</th>
                    <th>Aktor</th>
                    <th>Alasan</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($mutations as $mutation): ?>
                <tr>
                    <td><?= e(date('d M Y · H:i', strtotime($mutation['waktu']))) ?></td>
                    <td class="strong"><?= e($mutation['nama_bahan']) ?></td>
                    <td>
                        <span class="method-tag"><?= e($mutation['jenis']) ?></span>
                        <?php if ($mutation['id_pesanan']): ?>
                        <a class="text-link" href="/pesanan/<?= e($mutation['id_pesanan']) ?>"
                            >#<?= e($mutation['id_pesanan']) ?></a>
                        <?php endif; ?>
                    </td>
                    <td class="num">
                        <?= e(((float) $mutation['delta_jumlah'] > 0 ? '+' : '') . quantity_id($mutation['delta_jumlah']) . ' ' . $mutation['satuan']) ?>
                    </td>
                    <td><?= e($mutation['nama']) ?></td>
                    <td class="cell-note"><?= e($mutation['alasan']) ?></td>
                </tr>
                <?php
                endforeach;
    if (!$mutations):
        ?>
                <tr>
                    <td colspan="6" class="empty-cell">
                        Belum ada perubahan stok sejak pemasangan aplikasi.
                    </td>
                </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>
<dialog id="stock-dialog" aria-labelledby="stock-title" <?= $stockRecovery ? 'data-open' : '' ?>>
    <div class="dialog-heading">
        <span class="eyebrow">PERSEDIAAN / CATAT MUTASI</span><button type="button" class="icon-button" data-close-dialog aria-label="Tutup mutasi stok">
            <?= icon('close') ?>
        </button>
    </div>
    <h2 id="stock-title">Mutasi <?= e($stockRecovery['nama_bahan'] ?? 'stok') ?></h2>

    <?php if ($stockRecovery && ($_SESSION['flash'][0] ?? '') === 'error'): ?>
    <div class="notice error" role="alert"><?= e($_SESSION['flash'][1]) ?></div>
    <?php endif; ?>
    <p id="stock-unit" class="caption muted">
        <?= $stockRecovery ? 'Satuan: ' . e($stockRecovery['satuan']) : 'Gunakan satuan bahan yang dipilih.' ?>
    </p>
    <form
        method="post"
        action="<?= $stockRecovery ? '/bahan/' . e($stockRecovery['id_bahan']) . '/stock' : '' ?>"
        id="stock-form"
        class="stack"
        data-loading
    >
        <?= csrf() ?><input
            type="hidden"
            name="_return"
            value="/bahan<?= $stockRecovery ? '?stock=' . e($stockRecovery['id_bahan']) : '' ?>"
        /><label
            >Jenis mutasi<select name="jenis">
                <option value="RESTOCK" <?= ($old['jenis'] ?? '') === 'RESTOCK' ? 'selected' : '' ?>>
                    RESTOCK — tambah saldo
                </option>
                <option value="PENYESUAIAN" <?= ($old['jenis'] ?? '') === 'PENYESUAIAN' ? 'selected' : '' ?>>
                    PENYESUAIAN — saldo fisik akhir
                </option>
            </select></label><label
            >Jumlah / saldo akhir<input
                type="number"
                name="jumlah"
                step="0.001"
                min="0"
                value="<?= $stockRecovery ? e($old['jumlah'] ?? '') : '' ?>"
                required
        /></label>
        <p class="field-help">
            Restock menambah saldo. Penyesuaian menetapkan saldo akhir hasil stok opname, termasuk nol.
        </p>
        <label
            >Alasan<input
                name="alasan"
                maxlength="500"
                value="<?= $stockRecovery ? e($old['alasan'] ?? '') : '' ?>"
                required
                placeholder="Contoh: pembelian bahan / hasil stok opname" /></label><button class="button primary">Catat mutasi</button>
    </form>
</dialog>

<?php endif; ?>
