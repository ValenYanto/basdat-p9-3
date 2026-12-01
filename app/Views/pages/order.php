<?php

declare(strict_types=1);
require_once ROOT . '/app/Views/components/helpers.php';
$orderDetails = $order;
pagehead(
    'ORDER BOOK / DETAIL',
    'Pesanan #' . str_pad((string) $orderDetails['id_pesanan'], 4, '0', STR_PAD_LEFT),
    date('d M Y, H:i', strtotime($orderDetails['tanggal_waktu'])) . ' WIB · Takeaway',
    '<a class="button secondary" href="/pesanan">' . icon('orders') . ' Daftar pesanan</a>',
);
?>

<?php if ($orderDetails['status_pesanan'] === 'PAID'): ?>
<section class="success-banner">
    <?= icon('check') ?>
    <div>
        <p class="section-label">PESANAN SELESAI</p>
        <h2>Pembayaran tercatat.</h2>
        <p>
            <strong><?= rupiah($orderDetails['payment']['nominal']) ?></strong>
            <span class="muted">/</span> <?= e($orderDetails['payment']['metode_pembayaran']) ?>
            <span class="muted">/</span> <?= e($orderDetails['nama']) ?>
        </p>
        <small>Pesanan lunas bersifat tetap. QRIS merupakan konfirmasi manual kasir.</small>
    </div>
    <div class="success-actions">
        <a class="button secondary" href="/pesanan/<?= e($orderDetails['id_pesanan']) ?>/struk"
            ><?= icon('print') ?> Cetak struk</a><a class="button primary" href="/pos"><?= icon('plus') ?> Pesanan baru</a>
    </div>
</section>

<?php endif; ?>
<div class="detail-grid">
    <section class="panel">
        <div class="panel-heading">
            <div>
                <p class="section-label">TICKET MINUMAN</p>
                <h2>Rincian pesanan</h2>
            </div>
            <?= badge($orderDetails['status_pesanan']) ?>
        </div>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Minuman</th>
                        <th class="num">Gelas</th>
                        <th class="num">Harga snapshot</th>
                        <th class="num">Subtotal</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($orderDetails['items'] as $item): ?>
                    <tr>
                        <td class="strong"><?= e($item['nama_menu']) ?></td>
                        <td class="num"><?= e($item['jumlah']) ?></td>
                        <td class="num"><?= rupiah($item['harga_satuan']) ?></td>
                        <td class="num"><?= rupiah($item['subtotal']) ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot>
                    <tr>
                        <th colspan="3">Total tagihan</th>
                        <th class="num"><?= rupiah($orderDetails['total']) ?></th>
                    </tr>
                </tfoot>
            </table>
        </div>
        <div class="detail-actions">
            <?php if ($orderDetails['status_pesanan'] === 'DRAFT'): ?>
            <a class="button primary" href="/pos?edit=<?= e($orderDetails['id_pesanan']) ?>"
                >Edit / bayar di POS</a>
            <form
                method="post"
                action="/pesanan/<?= e($orderDetails['id_pesanan']) ?>/cancel"
                data-confirm="Batalkan draft ini? Perubahan status dicatat dalam audit dan stok tidak dipotong."
            >
                <?= csrf() ?><input
                    type="hidden"
                    name="_return"
                    value="/pesanan/<?= e($orderDetails['id_pesanan']) ?>"
                /><button class="button danger-outline">Batalkan draft</button>
            </form>
            <?php elseif ($orderDetails['status_pesanan'] === 'PAID'): ?>
            <a class="text-link" href="/pesanan/<?= e($orderDetails['id_pesanan']) ?>/struk"
                ><?= icon('print') ?> Lihat & cetak struk</a>
            <?php else: ?>
            <p class="muted caption">Draft dibatalkan. Buat pesanan baru bila pelanggan kembali memesan.</p>
            <?php endif; ?>
        </div>
    </section>
    <aside class="panel">
        <p class="section-label">PENCATATAN</p>
        <h2>Informasi pesanan</h2>
        <dl class="info-list">
            <div>
                <dt>Kasir pencatat</dt>
                <dd><?= e($orderDetails['nama']) ?></dd>
            </div>
            <div>
                <dt>Layanan</dt>
                <dd>Takeaway</dd>
            </div>
            <div>
                <dt>Versi draft</dt>
                <dd><?= e($orderDetails['version_no']) ?></dd>
            </div>
            <div>
                <dt>Pembayaran</dt>
                <dd><?= e($orderDetails['payment']['metode_pembayaran'] ?? 'Belum dibayar') ?></dd>
            </div>
        </dl>
        <h3>Jejak aktivitas</h3>
        <ol class="timeline">
            <li>
                <strong>Pesanan dicatat</strong><small><?= e($orderDetails['tanggal_waktu']) ?> WIB</small>
            </li>
            <?php foreach ($orderDetails['history'] as $history): ?>
            <li>
                <strong
                    ><?= e([ 'CREATE' => 'Draft dibuat', 'UPDATE' => 'Draft diperbarui', 'CANCEL' => 'Draft dibatalkan', 'CHECKOUT' => 'Pembayaran dicatat'][$history['action']] ?? $history['action']) ?></strong><small><?= e($history['nama'] . ' · ' . $history['waktu']) ?> WIB</small>
            </li>
            <?php
            endforeach;
if (!$orderDetails['history']):
    ?>
            <li><small>Data baseline Fase 3. Audit dimulai pada operasional Fase 4.</small></li>
            <?php endif; ?>
        </ol>
    </aside>
</div>

<?php if ($orderDetails['status_pesanan'] === 'DRAFT'): ?>
<section class="panel payment-fallback" id="payment">
    <div class="panel-heading">
        <div>
            <p class="section-label">PEMBAYARAN LANGSUNG</p>
            <h2>Catat pembayaran</h2>
            <p class="muted">Alternatif pembayaran dari detail pesanan. Stok tetap diperiksa server.</p>
        </div>
    </div>
    <form
        method="post"
        action="/pesanan/<?= e($orderDetails['id_pesanan']) ?>/checkout"
        class="form-grid"
        data-confirm="Catat pembayaran #<?= e($orderDetails['id_pesanan']) ?> senilai <?= e(rupiah($orderDetails['total'])) ?>? Pastikan dana sudah diterima."
        data-loading
    >
        <?= csrf() ?><input
            type="hidden"
            name="version_no"
            value="<?= e($orderDetails['version_no']) ?>"
        /><input type="hidden" name="_return" value="/pesanan/<?= e($orderDetails['id_pesanan']) ?>" /><label
            >Metode pembayaran<select name="method">
                <option>CASH</option>
                <option>QRIS</option>
            </select></label><label
            >Uang diterima CASH (Rp)<input
                name="received"
                type="number"
                step="0.01"
                min="0"
                placeholder="Minimal <?= e($orderDetails['total']) ?>" /></label><label class="checkbox-label"
            ><input type="checkbox" name="confirmed" value="1" /><span
                >Dana QRIS telah diterima (untuk QRIS).</span></label><button class="button primary">Konfirmasi pembayaran</button>
    </form>
</section>

<?php endif; ?>
