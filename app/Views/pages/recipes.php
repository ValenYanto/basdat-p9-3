<?php

declare(strict_types=1);
require_once ROOT . '/app/Views/components/helpers.php';
$selectedMenuId = $id;
pagehead(
    'RACIKAN / OWNER',
    'Komposisi yang konsisten.',
    'Takaran per gelas, tersambung langsung ke perhitungan stok.',
);
$selectedMenu = null;
foreach ($menus as $menu) {
    if ((int) $menu['id_menu'] === $selectedMenuId) {
        $selectedMenu = $menu;
    }
}
?>
<div class="recipe-layout">
    <aside class="panel">
        <p class="section-label">KATALOG MINUMAN</p>
        <h2>Pilih racikan</h2>
        <form method="get" class="stack recipe-select-form">
            <label
                >Menu<select name="menu">
                    <?php foreach ($menus as $menu): ?>
                    <option
                        value="<?= e($menu['id_menu']) ?>"
                        <?= (int) $menu['id_menu'] === $selectedMenuId ? 'selected' : '' ?>
                    >
                        <?= e($menu['nama_menu']) ?>
                    </option>
                    <?php endforeach; ?>
                </select></label><button class="button secondary">Buka resep</button>
        </form>
        <p class="recipe-note">
            <?= icon('info') ?> Resep kosong memblokir checkout menu. Perubahan berlaku untuk pembayaran
            berikutnya.
        </p>
    </aside>
    <section class="panel">
        <?php if ($selectedMenuId): ?>
        <div class="panel-heading">
            <div>
                <p class="eyebrow">KOMPOSISI / 1 GELAS</p>
                <h2><?= e($selectedMenu['nama_menu'] ?? 'Racikan minuman') ?></h2>
            </div>
            <?php if ($selectedMenu): ?>
            <?= badge($selectedMenu['status_menu']) ?>
            <?php endif; ?>
        </div>
        <form method="post" action="/resep/<?= e($selectedMenuId) ?>" class="stack" data-loading>
            <?= csrf() ?><input type="hidden" name="_return" value="/resep?menu=<?= e($selectedMenuId) ?>" />
            <p class="muted caption">
                Pilih bahan dan takarannya. Satuan mengikuti bahan baku; kosongkan pilihan atau hapus baris
                yang tidak digunakan.
            </p>
            <div id="recipe-rows" class="recipe-rows">
                <?php
                $recipes = $_SESSION['old']['id_bahan'] ?? null;
            if (is_array($recipes)) {
                $recipe = [];
                foreach ($recipes as $index => $ingredient) {
                    $recipe[] = [
                        'id_bahan' => $ingredient,
                        'jumlah_bahan' => $_SESSION['old']['jumlah_bahan'][$index] ?? '',
                    ];
                }
            }
            $recipe[] = ['id_bahan' => '', 'jumlah_bahan' => ''];
            $recipeRow = static function (array $row) use ($ingredients): void {
                ?>
                <div class="recipe-row">
                    <label
                        >Bahan & satuan<select name="id_bahan[]">
                            <option value="">— Tidak digunakan —</option>
                            <?php foreach ($ingredients as $ingredient): ?>
                            <option
                                value="<?= e($ingredient['id_bahan']) ?>"
                                <?= (string) $row['id_bahan'] === (string) $ingredient['id_bahan'] ? 'selected' : '' ?>
                            >
                                <?= e($ingredient['nama_bahan'] . ' (' . $ingredient['satuan'] . ')') ?>
                            </option>
                            <?php endforeach; ?>
                        </select></label><label
                        >Takaran / gelas<input
                            type="number"
                            name="jumlah_bahan[]"
                            value="<?= e($row['jumlah_bahan']) ?>"
                            step="0.001"
                            min="0.001"
                            placeholder="Contoh: 10" /></label><button type="button" class="button secondary" data-remove-recipe>Hapus baris</button>
                </div>

                <?php
            };
            foreach ($recipe as $row) {
                $recipeRow($row);
            }
            ?>
            </div>
            <template id="recipe-template">
                <?php $recipeRow(['id_bahan' => '', 'jumlah_bahan' => '']); ?>
            </template>
            <div class="recipe-actions">
                <button type="button" class="button secondary" id="add-recipe">
                    <?= icon('plus') ?> Tambah bahan</button><button class="button primary">Simpan komposisi</button>
            </div>
        </form>

        <?php else: ?>
        <div class="empty">
            <?= icon('resep') ?>
            <h3>Tambahkan menu terlebih dahulu</h3>
            <a href="/menu?new=1" class="button primary">Tambah menu</a>
        </div>
        <?php endif; ?>
    </section>
</div>
<p class="page-footnote">
    <?= icon('info') ?> Pemakaian historis berbasis resep saat ini diberi label estimasi di laporan. Ledger
    Fase 4 menyimpan pemakaian aktual per bahan.
</p>
