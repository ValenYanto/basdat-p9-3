<?php

declare(strict_types=1);

namespace App\Services;

use App\Middleware\Security;
use App\Support\Db;
use App\Validation\Input;
use App\Repositories\Repository;
use App\Support\HttpException;

final class AuthService
{
    private Repository $repository;

    public function __construct()
    {
        $this->repository = new Repository();
    }

    public function user(?int $id = null): ?array
    {
        $id ??= $_SESSION['user_id'] ?? null;
        if (!$id) {
            return null;
        }
        return $this->repository->one(
            <<<'SQL'
                SELECT
                    u.id_pengguna,
                    u.nama,
                    u.username,
                    EXISTS (
                        SELECT
                            1
                        FROM
                            owner o
                        WHERE
                            o.id_pengguna = u.id_pengguna
                    ) AS is_owner,
                    EXISTS (
                        SELECT
                            1
                        FROM
                            kasir k
                        WHERE
                            k.id_pengguna = u.id_pengguna
                    ) AS is_kasir
                FROM
                    pengguna u
                WHERE
                    u.id_pengguna = ?
                    AND status_aktif
                SQL,
            [$id],
        );
    }

    public function login(string $name, string $password, string $ip): array
    {
        $attemptKey = hash('sha256', $ip . '|' . mb_strtolower($name));
        $attempt = $this->repository->one('SELECT * FROM login_attempts WHERE attempt_key=?', [$attemptKey]);
        if ($attempt && $attempt['failures'] >= 5 && strtotime($attempt['last_attempt']) > time() - 300) {
            throw new HttpException(429, 'Terlalu banyak percobaan. Coba kembali dalam 5 menit.');
        }
        $user = $this->repository->one(
            'SELECT id_pengguna,password_hash,status_aktif FROM pengguna WHERE username=?',
            [$name],
        );
        $dummyHash = '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi';
        $valid = password_verify($password, $user['password_hash'] ?? $dummyHash);
        if (
            !$user ||
            !$valid ||
            !$user['status_aktif'] ||
            !($account = $this->user((int) $user['id_pengguna'])) ||
            (!$account['is_owner'] && !$account['is_kasir'])
        ) {
            $this->repository->query(
                <<<'SQL'
                    INSERT INTO
                        login_attempts (attempt_key, failures, last_attempt)
                    VALUES
                        (?, 1, CURRENT_TIMESTAMP)
                    ON CONFLICT (attempt_key) DO UPDATE
                    SET
                        failures = CASE
                            WHEN login_attempts.last_attempt < CURRENT_TIMESTAMP - INTERVAL '5 minutes' THEN 1
                            ELSE login_attempts.failures + 1
                        END,
                        last_attempt = CURRENT_TIMESTAMP
                    SQL,
                [$attemptKey],
            );
            throw new HttpException(422, 'Username atau password salah, atau akun tidak aktif.');
        }
        $this->repository->query('DELETE FROM login_attempts WHERE attempt_key=?', [$attemptKey]);
        session_regenerate_id(true);
        $_SESSION['user_id'] = (int) $user['id_pengguna'];
        $_SESSION['_csrf'] = bin2hex(random_bytes(32));
        return $account;
    }

    public function logout(): void
    {
        $_SESSION = [];
        setcookie(
            session_name(),
            '',
            time() - 3600,
            '/',
            '',
            str_starts_with(env('APP_URL'), 'https://'),
            true,
        );
        session_destroy();
    }

    public function resetPassword(array $user, int $id, array $data): void
    {
        Security::owner($user);
        $password = Input::text($data['password'] ?? '', 'Password baru', 128);
        if (mb_strlen($password) < 12) {
            throw new HttpException(422, 'Password minimal 12 karakter.');
        }

        Db::transaction(function () use ($user, $id, $password) {
            if (
                !$this->repository->one('SELECT id_pengguna FROM pengguna WHERE id_pengguna=? FOR UPDATE', [
                    $id,
                ])
            ) {
                throw new HttpException(404, 'Pengguna tidak ditemukan.');
            }
            $this->repository->query('UPDATE pengguna SET password_hash=? WHERE id_pengguna=?', [
                password_hash($password, defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT),
                $id,
            ]);
            $this->repository->audit((int) $user['id_pengguna'], 'pengguna', $id, 'RESET_PASSWORD');
        });
    }
}
