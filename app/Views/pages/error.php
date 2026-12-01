<?php

declare(strict_types=1);

$returnUrl = '/login';
if (isset($user)) {
    $returnUrl = $user['is_owner'] ? '/dashboard' : '/pos';
}
?>
<section class="panel error-panel">
    <p class="eyebrow">PERMINTAAN <?= e($status) ?></p>
    <h1><?= e($title) ?></h1>
    <p><?= e($message) ?></p>
    <a class="button primary" href="<?= $returnUrl ?>">Kembali ke halaman utama</a>
</section>
