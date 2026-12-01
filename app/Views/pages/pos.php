<?php

declare(strict_types=1);
require_once ROOT . '/app/Views/components/helpers.php';
$old = $_SESSION['old'] ?? [];
$initial = [];
foreach ($order['items'] ?? [] as $item) {
    $initial[$item['id_menu']] = $item['jumlah'];
}
if (isset($old['quantity'])) {
    $initial = $old['quantity'];
}
$createKey = $old['create_key'] ?? ($order['create_key'] ?? bin2hex(random_bytes(24)));
$config = [
    'userId' => $user['id_pengguna'],
    'canManage' => $user['is_owner'],
    'order' => $order,
    'menus' => $menus,
    'createKey' => $createKey,
];
pagehead(
    'POINT OF SALE / TAKEAWAY',
    $order ? 'Lanjutkan draft #' . $order['id_pesanan'] : 'Siap melayani hari ini.',
    'Pilih minuman. Periksa pesanan. Sajikan dengan tenang.',
    '<a class="button secondary" href="/pesanan?status=DRAFT">' . icon('orders') . ' Daftar draft</a>',
);
?>
<div id="pos-config" data-config="<?= e(json_encode($config, JSON_THROW_ON_ERROR)) ?>"></div>
<form
    id="pos-form"
    method="post"
    action="<?= $order ? '/pesanan/' . $order['id_pesanan'] . '/update' : '/pesanan' ?>"
>
    <?= csrf() ?><input type="hidden" name="create_key" value="<?= e($createKey) ?>" /><input
        type="hidden"
        name="version_no"
        value="<?= e($order['version_no'] ?? 1) ?>"
    /><input type="hidden" name="_return" value="/pos<?= $order ? '?edit=' . $order['id_pesanan'] : '' ?>" />
    <div class="pos-grid">
        <section class="catalogue" aria-label="Katalog minuman">
            <div class="catalogue-tools">
                <label class="search-field"
                    ><?= icon('search') ?><span class="sr-only">Cari menu</span><input
                        type="search"
                        id="menu-search"
                        placeholder="Cari nama minuman…"
                        autocomplete="off"
                    /><kbd>/</kbd></label>
                <label
                    ><span class="sr-only">Urutkan menu</span><select id="menu-sort">
                        <option value="name">Nama A–Z</option>
                        <option value="price">Harga terendah</option>
                    </select></label>
            </div>
            <div class="catalogue-caption">
                <div class="availability-tabs" aria-label="Filter ketersediaan">
                    <button type="button" class="selected" data-availability="all" aria-pressed="true">
                        Semua menu <span><?= count($menus) ?></span></button><button type="button" data-availability="ready" aria-pressed="false">Tersedia</button><button type="button" data-availability="attention" aria-pressed="false">
                        Perlu disiapkan
                    </button>
                </div>
                <span id="visible-menu-count" class="caption muted" aria-live="polite"
                    ><?= count($menus) ?> menu</span>
            </div>
            <div class="menu-grid" id="menu-grid">
                <?php
                foreach ($menus as $menu):
                    $available = $menu['status_menu'] === 'AKTIF';
                    $ready = $available && (int) $menu['recipe_count'] > 0 && (float) $menu['available'] > 0;
                    $price = $menu['harga'];
                    $availabilityLabel = match (true) {
                        !$available => 'Nonaktif',
                        $ready => 'Siap diracik',
                        default => 'Perlu disiapkan',
                    };
                    $recipeLabel = match (true) {
                        !$available => 'Tidak tersedia untuk penjualan',
                        (int) $menu['recipe_count'] === 0 => 'Resep belum tersedia',
                        default => 'Est. ' . e($menu['available']) . ' gelas tersedia',
                    };
                    foreach ($order['items'] ?? [] as $oldItem) {
                        if ($oldItem['id_menu'] === $menu['id_menu']) {
                            $price = $oldItem['harga_satuan'];
                        }
                    }
                    ?>
                <article
                    class="menu-card <?= !$available ? 'unavailable' : '' ?>"
                    data-menu="<?= e($menu['id_menu']) ?>"
                    data-name="<?= e(mb_strtolower($menu['nama_menu'])) ?>"
                    data-price="<?= e($menu['harga']) ?>"
                    data-ready="<?= $ready ? '1' : '0' ?>"
                >
                    <div class="menu-card-top">
                        <span class="menu-emblem"><?= icon('leaf') ?></span><span class="menu-availability <?= $ready ? 'ready' : 'attention' ?>"
                            ><?= $availabilityLabel ?></span>
                    </div>
                    <div class="menu-info">
                        <h2><?= e($menu['nama_menu']) ?></h2>
                        <p class="recipe-indicator"><?= $recipeLabel ?></p>
                        <div class="menu-bottom">
                            <strong><?= rupiah($price) ?></strong><button
                                type="button"
                                class="add-menu"
                                data-add="<?= e($menu['id_menu']) ?>"
                                aria-label="Tambah <?= e($menu['nama_menu']) ?>"
                                <?= !$available ? 'disabled' : '' ?>
                            >
                                <?= icon('plus') ?>
                            </button>
                        </div>
                        <label class="native-qty"
                            >Jumlah<input
                                type="number"
                                min="0"
                                max="9999"
                                name="quantity[<?= e($menu['id_menu']) ?>]"
                                data-qty="<?= e($menu['id_menu']) ?>"
                                value="<?= e($initial[$menu['id_menu']] ?? 0) ?>"
                                <?= !$available ? 'disabled' : '' ?>
                        /></label>
                        <input
                            type="hidden"
                            name="price[<?= e($menu['id_menu']) ?>]"
                            value="<?= e($price) ?>"
                        />
                    </div>
                    <span class="menu-quantity-badge" data-card-count="<?= e($menu['id_menu']) ?>" hidden
                        >0</span>
                </article>

                <?php endforeach; ?>
            </div>
            <div class="empty" id="menu-empty" hidden>
                <?= icon('search') ?>
                <h3>Tidak ada minuman yang cocok</h3>
                <p>Coba kata lain atau ubah filter ketersediaan.</p>
                <button type="button" class="button secondary" id="reset-menu-search">Reset pencarian</button>
            </div>
            <p class="catalogue-note">
                <?= icon('info') ?><span
                    >Estimasi stok mengikuti resep saat ini. Ketersediaan diperiksa kembali saat
                    pembayaran.</span>
            </p>
        </section>
        <aside class="cart" id="cart" aria-label="Keranjang pesanan">
            <div class="cart-heading">
                <div>
                    <p class="eyebrow">TICKET PESANAN</p>
                    <h2>Keranjang <span id="cart-count" class="count">0</span></h2>
                </div>
                <button type="button" class="text-button" id="clear-cart">Kosongkan</button><button
                    type="button"
                    class="icon-button close-mobile-cart"
                    id="close-mobile-cart"
                    aria-label="Tutup keranjang"
                >
                    <?= icon('close') ?>
                </button>
            </div>
            <div class="cart-meta">
                <span><?= icon('users') ?> <?= e($user['nama']) ?></span><span id="draft-label"
                    ><?= $order ? 'Draft #' . e($order['id_pesanan']) : 'Belum disimpan' ?></span>
            </div>
            <div id="cart-items" class="cart-items">
                <div class="empty cart-empty">
                    <?= icon('pos') ?>
                    <h3>Satu gelas untuk memulai.</h3>
                    <p>Pilih minuman di katalog.<br />Pesanan Anda akan tampil di sini.</p>
                </div>
            </div>
            <div class="cart-summary">
                <div class="subtotal-line">
                    <span>Subtotal minuman</span><span id="cart-subtotal">Rp 0</span>
                </div>
                <div class="cart-total"><span>Total tagihan</span><strong id="cart-total">Rp 0</strong></div>
                <div id="pos-error" class="notice error" role="alert" hidden></div>
                <button type="button" class="button secondary full" id="refresh-catalogue" hidden>
                    Perbarui katalog & tinjau harga</button><button type="button" class="button primary full" id="continue-payment">
                    Lanjut pembayaran <?= icon('check') ?></button><button type="submit" class="button secondary full" id="save-draft">
                    <?= icon('orders') ?> Simpan draft</button><noscript
                    ><p>Isi jumlah pada kartu, simpan draft, lalu bayar dari detail pesanan.</p></noscript><span class="cart-safe"><?= icon('leaf') ?> Stok dicatat setelah pembayaran.</span>
            </div>
        </aside>
    </div>
</form>
<div id="pos-announcement" class="sr-only" role="status" aria-live="polite"></div>
<button
    type="button"
    class="button primary mobile-cart-toggle"
    id="mobile-cart-toggle"
    aria-controls="cart"
    aria-expanded="false"
>
    <span>Lihat keranjang <span id="mobile-cart-count">0</span></span><strong id="mobile-cart-total">Rp 0</strong>
</button>
<button type="button" class="cart-backdrop" id="cart-backdrop" aria-label="Tutup keranjang" hidden></button>
<dialog id="payment-dialog" class="payment-dialog" aria-labelledby="payment-title">
    <div class="dialog-heading">
        <span class="eyebrow">CHECKOUT / TAKEAWAY</span><button type="button" class="icon-button" data-close-dialog aria-label="Tutup pembayaran">
            <?= icon('close') ?>
        </button>
    </div>
    <h2 id="payment-title">Periksa. Konfirmasi. Selesai.</h2>
    <p class="muted" id="payment-order-label"></p>
    <div class="payment-grid">
        <section class="payment-review" aria-label="Ringkasan tagihan">
            <p class="section-label">RINCIAN PESANAN</p>
            <div id="payment-items" class="payment-items"></div>
            <div class="payment-total">
                <span>Total tagihan</span><strong id="payment-total">Rp 0</strong>
            </div>
            <p class="caption muted">
                Harga mengikuti snapshot draft.<br />Stok divalidasi saat pembayaran dicatat.
            </p>
        </section>
        <section class="payment-entry" aria-label="Input pembayaran">
            <p class="section-label">METODE PEMBAYARAN</p>
            <div class="segmented payment-tabs" role="tablist" aria-label="Metode pembayaran">
                <button
                    type="button"
                    role="tab"
                    id="tab-cash"
                    aria-controls="cash-fields"
                    aria-selected="true"
                    data-method="CASH"
                    class="selected"
                >
                    CASH</button><button
                    type="button"
                    role="tab"
                    id="tab-qris"
                    aria-controls="qris-fields"
                    tabindex="-1"
                    aria-selected="false"
                    data-method="QRIS"
                >
                    QRIS
                </button>
            </div>
            <div id="cash-fields" role="tabpanel" aria-labelledby="tab-cash">
                <label for="cash-received">Uang diterima (Rp)</label><input
                    id="cash-received"
                    type="number"
                    min="0"
                    step="0.01"
                    inputmode="decimal"
                    placeholder="0"
                />
                <div class="cash-shortcuts">
                    <button type="button" data-cash="exact">Uang pas</button><button type="button" data-cash="20000">20.000</button><button type="button" data-cash="50000">50.000</button>
                </div>
                <div class="change-line"><span>Kembalian</span><strong id="cash-change">Rp 0</strong></div>
            </div>
            <div id="qris-fields" role="tabpanel" aria-labelledby="tab-qris" hidden>
                <p class="notice">
                    <?= icon('info') ?><span
                        >Periksa dana masuk pada aplikasi penerima QRIS. Verifikasi dilakukan oleh
                        kasir.</span>
                </p>
                <label class="checkbox-label"
                    ><input id="qris-confirmed" type="checkbox" /><span
                        >Dana QRIS telah diterima.</span></label>
            </div>
        </section>
    </div>
    <p id="payment-error" role="alert" class="notice error" hidden></p>
    <div class="dialog-actions">
        <button type="button" class="button secondary" data-close-dialog>Kembali ke pesanan</button><button type="button" class="button primary" id="confirm-payment">
            Catat pembayaran <?= icon('check') ?>
        </button>
    </div>
</dialog>
<script type="module" src="/assets/js/pos.js"></script>
