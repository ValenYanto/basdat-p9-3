<?php

declare(strict_types=1);
require_once ROOT . '/app/Views/components/helpers.php';
$old = $_SESSION['old'] ?? [];
?>
<div class="login-wrap">
    <section class="login-brand" aria-label="Teh Sari workspace">
        <a class="brand" href="/login"
            ><img src="/assets/images/mark.svg" alt="" width="44" height="44" /><span
                >TEH SARI<small>THE DAILY TEA WORKSPACE</small></span></a>
        <div class="login-story">
            <p class="atelier-label">MODERN TEA ATELIER / TAKEAWAY</p>
            <h1>Setiap seduhan,<br />tercatat baik.</h1>
            <p>Ruang kerja yang tenang untuk pelayanan<br />yang terus bergerak.</p>
        </div>
        <div class="atelier-art">
            <img
                src="/assets/images/atelier.svg"
                alt="Ilustrasi garis orisinal gelas teh dan daun"
                width="500"
                height="350"
            /><span class="art-caption">BREW WITH CARE. SERVE WITH CLARITY.</span>
        </div>
        <div class="login-brand-footer">
            <span>DIRACIK UNTUK LAYANAN HARIAN</span><span>CASH & QRIS</span>
        </div>
    </section>
    <section class="login-form-panel">
        <div class="login-form">
            <div class="login-leaf"><?= icon('leaf') ?></div>
            <p class="eyebrow">SELAMAT DATANG KEMBALI</p>
            <h2>Masuk ke workspace</h2>
            <p class="muted">Satu tempat untuk pesanan dan operasional Anda.</p>

            <?php if (isset($error) || isset($_SESSION['expired'])): ?>
            <div class="notice error" role="alert">
                <?= icon('info') ?><span
                    ><?= e($error ?? 'Sesi berakhir karena tidak aktif. Silakan masuk kembali.') ?></span>
            </div>
            <?php
            unset($_SESSION['expired']);
            endif;
?>
            <form method="post" action="/login" class="stack" data-loading>
                <?= csrf() ?><label for="username">Username</label><input
                    id="username"
                    name="username"
                    autocomplete="username"
                    required
                    maxlength="50"
                    value="<?= e($old['username'] ?? '') ?>"
                    placeholder="Masukkan username"
                />
                <label for="password">Password</label>
                <div class="password-input">
                    <input
                        id="password"
                        aria-label="Password"
                        type="password"
                        name="password"
                        autocomplete="current-password"
                        required
                        maxlength="255"
                        placeholder="Masukkan password"
                    /><button type="button" data-password="password" aria-label="Tampilkan password">
                        Lihat
                    </button>
                </div>
                <button class="button primary full" type="submit">
                    Masuk ke workspace <?= icon('pos') ?>
                </button>
            </form>
            <div class="login-help">
                <?= icon('users') ?>
                <p>
                    <strong>Akses yang sesuai dengan peran Anda</strong><span>Owner memantau usaha. Kasir melayani dan mencatat setiap pesanan.</span>
                </p>
            </div>
            <p class="login-note">
                Gunakan akun yang disiapkan pengelola.<br />Lingkungan simulasi akademik Teh Sari.
            </p>
        </div>
        <p class="login-copyright">TEH SARI <span>Point of Sale & Operations · <?= date('Y') ?></span></p>
    </section>
</div>
