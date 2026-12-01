<?php

declare(strict_types=1);
$orderDetails = $order;
?>
<div class="receipt-toolbar">
    <a href="/pesanan/<?= e($orderDetails['id_pesanan']) ?>" class="button secondary">Kembali</a><button type="button" class="button primary" data-print>Cetak struk 80 mm</button>
</div>
<article class="receipt">
    <img src="/assets/images/mark.svg" alt="" width="40" height="40" />
    <h1>TEH SARI</h1>
    <p>Takeaway Tea Bar<br />DATA SIMULASI AKADEMIK</p>
    <hr />
    <p>
        #<?= str_pad((string) $orderDetails['id_pesanan'], 4, '0', STR_PAD_LEFT) ?> ·
        <?= e($orderDetails['status_pesanan']) ?><br /><?= e($orderDetails['tanggal_waktu']) ?> WIB<br />Kasir:
        <?= e($orderDetails['nama']) ?>
    </p>
    <hr />
    <?php foreach ($orderDetails['items'] as $item): ?>
    <div class="receipt-item">
        <strong><?= e($item['nama_menu']) ?></strong>
        <div>
            <span><?= e($item['jumlah']) ?> × <?= rupiah($item['harga_satuan']) ?></span><span><?= rupiah($item['subtotal']) ?></span>
        </div>
    </div>
    <?php endforeach; ?>
    <hr />
    <div class="receipt-line">
        <strong>TOTAL</strong><strong><?= rupiah($orderDetails['total']) ?></strong>
    </div>
    <div class="receipt-line">
        <span>Metode</span><span><?= e($orderDetails['payment']['metode_pembayaran'] ?? 'Belum dibayar') ?></span>
    </div>
    <hr />
    <p>Terima kasih. Sampai seduhan berikutnya!<br />QRIS merupakan konfirmasi manual kasir.</p>
</article>
