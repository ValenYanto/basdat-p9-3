<?php

declare(strict_types=1);
// This entry is CLI only and is outside public/. It is never a web reset endpoint.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit();
}
require dirname(__DIR__) . '/config/bootstrap.php';

use App\Repositories\Repository;
use App\Support\Db;
use App\Support\HttpException;
use App\Support\Runtime;

$command = $argv[1] ?? '';
if (!in_array($command, ['db:check', 'demo:reset', 'demo:reinitialize'], true)) {
    echo "php app/console.php db:check\nphp app/console.php demo:reset\n";
    echo "php app/console.php demo:reinitialize --confirm\n";
    exit($command === '' ? 0 : 1);
}

$file = null;
try {
    if ($command === 'demo:reinitialize') {
        if (!in_array('--confirm', $argv, true)) {
            throw new HttpException(400, 'Tambahkan --confirm untuk menerapkan ulang dua akun default dari .env.');
        }
        (new App\Services\DefaultAccountsService())->reinitialize();
        echo "Dua akun default diterapkan ulang dari konfigurasi lokal. Password tidak ditampilkan.\n";
        exit();
    }
    $repository = new Repository();
    if ($command === 'db:check') {
        $schema = env('DB_SCHEMA', 'teh_sari');
        $tables = (int) $repository->value('SELECT COUNT(*) FROM pg_tables WHERE schemaname=?', [$schema]);
        echo 'PostgreSQL terhubung. Database: ' .
            $repository->value('SELECT current_database()') .
            '; schema: ' .
            $schema .
            '; tabel: ' .
            $tables .
            ".\n";
        if ($tables !== 15) {
            throw new \RuntimeException(
                'Diperlukan 15 tabel. Import teh_sari.sql hanya ke database kosong yang terpisah.',
            );
        }
        $ready = (bool) $repository->value(
            <<<'SQL'
                SELECT
                    EXISTS (
                        SELECT
                            1
                        FROM
                            information_schema.columns
                        WHERE
                            table_schema = ?
                            AND table_name = 'pesanan'
                            AND column_name = 'status_pesanan'
                    )
                SQL,
            [$schema],
        );
        if (!$ready) {
            throw new \RuntimeException(
                'Ekstensi operasional belum tersedia. Gunakan SQL lengkap paket untuk database baru.',
            );
        }
        $demo = (int) $repository->value(
            <<<'SQL'
                SELECT
                    COUNT(*)
                FROM
                    pengguna
                WHERE
                    username IN ('owner_sim_01', 'kasir_sim_01', 'kasir_sim_02', 'kasir_sim_03')
                SQL,
        );
        echo 'Ekstensi operasional tersedia. Akun demo utama: ' . $demo . "/4. Password tidak ditampilkan.\n";
        exit();
    }

    // Explicit one-time operation only. Existing accounts are never reset at startup/import.
    $file = tempnam(Runtime::directory(), 'demo-credentials-');
    if ($file === false || !chmod($file, 0600)) {
        throw new \RuntimeException('File kredensial privat tidak dapat dibuat.');
    }
    $count = Db::transaction(function () use ($repository, $file): int {
        $users = $repository->all(
            <<<'SQL'
                SELECT
                    id_pengguna,
                    username
                FROM
                    pengguna
                WHERE
                    username ~ '^(owner|kasir)_sim_[0-9]{2}$'
                ORDER BY
                    id_pengguna
                FOR UPDATE
                SQL,
        );
        if (!$users) {
            throw new \RuntimeException('Tidak ada akun simulasi yang cocok; tidak ada password diubah.');
        }
        $lines = ['TEH SARI — KREDENSIAL SIMULASI PRIVAT — ' . date('c')];
        foreach ($users as $user) {
            $password = bin2hex(random_bytes(12));
            $hash = password_hash(
                $password,
                defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT,
            );
            $repository->query('UPDATE pengguna SET password_hash=? WHERE id_pengguna=?', [
                $hash,
                $user['id_pengguna'],
            ]);
            $lines[] = $user['username'] . ' : ' . $password;
        }
        $contents = implode("\n", $lines) . "\n";
        if (file_put_contents($file, $contents, LOCK_EX) !== strlen($contents)) {
            throw new \RuntimeException('Kredensial tidak dapat disimpan; perubahan password dibatalkan.');
        }
        return count($users);
    });
    echo $count .
        " akun simulasi direset secara eksplisit. Password hanya di file privat (0600):\n" .
        $file .
        "\nSimpan dengan aman lalu hapus file tersebut. Database existing tidak perlu direset jika login sudah diketahui.\n";
} catch (\Throwable $error) {
    if (is_string($file) && is_file($file)) {
        unlink($file);
    }
    $message =
        $error instanceof HttpException ||
        ($error instanceof \RuntimeException && !($error instanceof \PDOException))
            ? $error->getMessage()
            : 'Operasi gagal. Periksa konfigurasi dan izin schema/tabel/sequence; tidak ada password ditampilkan.';
    fwrite(STDERR, $message . "\n");
    exit(1);
}
