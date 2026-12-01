<?php

declare(strict_types=1);
require_once ROOT . '/app/Views/components/helpers.php';
pagehead(
    'AKSES / OWNER',
    'Tim dan akses workspace.',
    'Lihat peran akun dan atur ulang password dengan aman.',
);
?>
<section class="panel">
    <div class="panel-heading">
        <div>
            <p class="section-label">PENGGUNA WORKSPACE</p>
            <h2>Akun simulasi <span class="count"><?= count($users) ?></span></h2>
        </div>
        <span class="caption muted">Satu akun dapat berperan Owner dan Kasir.</span>
    </div>
    <div class="user-grid">
        <?php foreach ($users as $account): ?>
        <article class="user-card">
            <div class="user-card-heading">
                <span class="avatar"><?= e(mb_substr($account['nama'], 0, 1)) ?></span>
                <div>
                    <h3><?= e($account['nama']) ?></h3>
                    <p><?= e($account['username']) ?></p>
                </div>
                <?= badge($account['status_aktif'] ? 'AKTIF' : 'NONAKTIF') ?>
            </div>
            <div class="user-roles">
                <?php if ($account['is_owner']): ?>
                <span class="badge paid">Owner</span>
                <?php
                endif;
            if ($account['is_kasir']):
                ?>
                <span class="badge draft">Kasir</span>
                <?php endif; ?>
            </div>
            <details class="user-reset">
                <summary>Atur ulang password</summary>
                <form
                    method="post"
                    action="/pengguna/<?= e($account['id_pengguna']) ?>/reset"
                    class="stack"
                    data-confirm="Reset password <?= e($account['username']) ?>? Sampaikan password baru melalui saluran privat. Password lama tidak dapat digunakan lagi."
                >
                    <?= csrf() ?><input type="hidden" name="_return" value="/pengguna" /><label
                        for="new-password-<?= e($account['id_pengguna']) ?>"
                        >Password baru<input
                            id="new-password-<?= e($account['id_pengguna']) ?>"
                            type="password"
                            name="password"
                            minlength="12"
                            maxlength="128"
                            required
                            autocomplete="new-password"
                            placeholder="Minimal 12 karakter" /></label><button class="button secondary">Reset password</button>
                </form>
            </details>
        </article>

        <?php endforeach; ?>
    </div>
</section>
<p class="page-footnote">
    <?= icon('info') ?> Penambahan akun dan perubahan peran dilakukan oleh pengelola. Password maupun hash
    tidak ditampilkan di halaman ini.
</p>
