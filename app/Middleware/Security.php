<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Support\HttpException;

final class Security
{
    public static function start(): void
    {
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        session_save_path(\App\Support\Runtime::sessions());
        session_name('tehsari');
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'secure' => str_starts_with(env('APP_URL'), 'https://'),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
        if (
            isset($_SESSION['last_seen']) &&
            time() - $_SESSION['last_seen'] > (int) env('SESSION_TIMEOUT', '1800')
        ) {
            $_SESSION = [];
            session_regenerate_id(true);
            $_SESSION['expired'] = true;
        }
        $_SESSION['last_seen'] = time();
        $_SESSION['_csrf'] ??= bin2hex(random_bytes(32));
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: DENY');
        header('Referrer-Policy: same-origin');
        header(
            "Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; connect-src 'self'; base-uri 'none'; frame-ancestors 'none'; form-action 'self'",
        );
        header('Cache-Control: no-store');
    }

    public static function csrf(array $data): void
    {
        $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($data['_csrf'] ?? '');
        if (!is_string($token) || !hash_equals($_SESSION['_csrf'], $token)) {
            throw new HttpException(
                403,
                'Sesi formulir kedaluwarsa. Muat ulang halaman; keranjang lokal tetap tersedia.',
            );
        }
    }

    public static function owner(array $user): void
    {
        if (!$user['is_owner']) {
            throw new HttpException(403, 'Halaman ini hanya dapat diakses owner.');
        }
    }

    public static function order(array $user, array $order): void
    {
        if (!$user['is_owner'] && (int) $user['id_pengguna'] !== (int) $order['id_pengguna']) {
            throw new HttpException(403, 'Pesanan ini dicatat kasir lain.');
        }
    }
}
