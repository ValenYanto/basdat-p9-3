<?php

declare(strict_types=1);
require_once ROOT . '/app/Views/components/helpers.php';
pagehead(
    'ORDER BOOK / TAKEAWAY',
    'Setiap pesanan, satu catatan.',
    $user['is_owner']
        ? 'Telusuri transaksi tim dan lanjutkan draft yang masih berjalan.'
        : 'Kelola pesanan yang Anda catat. Draft kasir lain tetap terpisah.',
    '<a href="/pos" class="button primary">' . icon('plus') . ' Buat pesanan</a>',
);
?>
<section class="panel data-panel">
    <div class="panel-heading">
        <div>
            <p class="section-label">PESANAN TERCATAT</p>
            <h2>Daftar pesanan <span class="count"><?= e($listing['total']) ?></span></h2>
        </div>
        <span class="caption muted"
            >Terurut
            <?= ($_GET['sort'] ?? '') === 'oldest' ? 'dari yang terlama' : 'dari yang terbaru' ?></span>
    </div>
    <form method="get" class="order-filter-form" data-loading>
        <div class="order-main-filters">
            <label class="search-field"
                ><?= icon('search') ?><span class="sr-only">Cari nomor pesanan atau kasir</span><input
                    type="search"
                    name="q"
                    value="<?= e($_GET['q'] ?? '') ?>"
                    placeholder="Nomor pesanan atau nama kasir…" /></label><label
                ><span class="sr-only">Status pesanan</span><select name="status">
                    <option value="">Semua status</option>
                    <?php foreach (['DRAFT' => 'Draft', 'PAID' => 'Lunas', 'CANCELED' => 'Dibatalkan'] as $status => $label): ?>
                    <option
                        value="<?= $status ?>"
                        <?= ($_GET['status'] ?? '') === $status ? 'selected' : '' ?>
                    >
                        <?= $label ?>
                    </option>
                    <?php endforeach; ?>
                </select></label><label
                ><span class="sr-only">Metode pembayaran</span><select name="method">
                    <option value="">Semua metode</option>
                    <?php foreach (['CASH', 'QRIS'] as $method): ?>
                    <option <?= ($_GET['method'] ?? '') === $method ? 'selected' : '' ?>>
                        <?= $method ?>
                    </option>
                    <?php endforeach; ?>
                </select></label><button class="button secondary">Terapkan</button>
        </div>
        <details
            class="advanced-filters"
            <?= isset($_GET['from']) || isset($_GET['cashier']) ? 'open' : '' ?>
        >
            <summary>Tanggal, kasir & urutan</summary>
            <div class="advanced-filter-fields">
                <label
                    >Dari tanggal<input
                        type="date"
                        name="from"
                        value="<?= e($_GET['from'] ?? '') ?>" /></label><label
                    >Sampai tanggal<input type="date" name="to" value="<?= e($_GET['to'] ?? '') ?>"
                /></label>
                <?php if ($user['is_owner']): ?>
                <label
                    >Kasir<select name="cashier">
                        <option value="">Semua kasir</option>
                        <?php foreach ($cashiers as $cashier): ?>
                        <option
                            value="<?= e($cashier['id_pengguna']) ?>"
                            <?= (string) ($_GET['cashier'] ?? '') === (string) $cashier['id_pengguna'] ? 'selected' : '' ?>
                        >
                            <?= e($cashier['nama']) ?>
                        </option>
                        <?php endforeach; ?>
                    </select></label>
                <?php endif; ?>
                <label
                    >Urutan<select name="sort">
                        <option value="newest">Terbaru</option>
                        <option value="oldest" <?= ($_GET['sort'] ?? '') === 'oldest' ? 'selected' : '' ?>>
                            Terlama
                        </option>
                    </select></label>
            </div>
        </details>
        <a href="/pesanan" class="text-link filter-reset">Reset filter</a>
    </form>
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Pesanan</th>
                    <th>Waktu WIB</th>
                    <th>Kasir</th>
                    <th>Status</th>
                    <th>Metode</th>
                    <th class="num">Total tagihan</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($listing['rows'] as $order): ?>
                <tr>
                    <td>
                        <a class="order-id" href="/pesanan/<?= e($order['id_pesanan']) ?>"
                            >#<?= str_pad((string) $order['id_pesanan'], 4, '0', STR_PAD_LEFT) ?></a><small class="block muted">Takeaway</small>
                    </td>
                    <td>
                        <?= e(date('d M Y', strtotime($order['tanggal_waktu']))) ?><small class="block muted"
                            ><?= e(date('H:i', strtotime($order['tanggal_waktu']))) ?></small>
                    </td>
                    <td><?= e($order['nama']) ?></td>
                    <td><?= badge($order['status_pesanan']) ?></td>
                    <td>
                        <?= $order['metode_pembayaran'] ? '<span class="method-tag">' . e($order['metode_pembayaran']) . '</span>' : '—' ?>
                    </td>
                    <td class="num strong"><?= rupiah($order['total']) ?></td>
                    <td>
                        <div class="row-actions">
                            <a class="button secondary small" href="/pesanan/<?= e($order['id_pesanan']) ?>"
                                >Detail</a>
                            <?php if ($order['status_pesanan'] === 'DRAFT'): ?>
                            <a class="text-link" href="/pos?edit=<?= e($order['id_pesanan']) ?>"
                                >Edit draft</a>
                            <form
                                method="post"
                                action="/pesanan/<?= e($order['id_pesanan']) ?>/cancel"
                                data-confirm="Batalkan draft #<?= e($order['id_pesanan']) ?>? Stok tidak berubah dan pembatalan dicatat dalam audit."
                            >
                                <?= csrf() ?><input type="hidden" name="_return" value="/pesanan" /><button
                                    class="text-button danger-text"
                                >
                                    Batalkan
                                </button>
                            </form>
                            <?php elseif ($order['status_pesanan'] === 'PAID'): ?>
                            <a class="text-link" href="/pesanan/<?= e($order['id_pesanan']) ?>/struk"
                                >Struk</a>
                            <?php endif; ?>
                        </div>
                    </td>
                </tr>

                <?php
                endforeach;
if (!$listing['rows']):
    ?>
                <tr>
                    <td colspan="7" class="empty-cell">
                        <h3>Tidak ada pesanan yang cocok</h3>
                        <p>Ubah rentang atau status. Pesanan baru akan muncul setelah draft disimpan.</p>
                        <a href="/pos" class="button primary">Buat pesanan</a>
                    </td>
                </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php pagination($listing['total'], $listing['page']); ?>
</section>
