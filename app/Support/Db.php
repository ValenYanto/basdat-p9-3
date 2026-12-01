<?php

declare(strict_types=1);

namespace App\Support;

use PDO;

final class Db
{
    private static ?PDO $pdo = null;

    public static function connection(): PDO
    {
        if (self::$pdo) {
            return self::$pdo;
        }
        if (!extension_loaded('pdo_pgsql')) {
            throw new HttpException(
                503,
                'Driver pdo_pgsql belum tersedia. Pasang php-pgsql untuk versi PHP yang dipakai.',
            );
        }
        $config = require ROOT . '/config/database.php';
        if (
            $config['database'] === '' ||
            $config['user'] === '' ||
            str_starts_with($config['user'], 'YOUR_EXISTING_') ||
            str_starts_with($config['password'], 'YOUR_EXISTING_')
        ) {
            throw new HttpException(
                503,
                'Lengkapi DB_NAME, DB_USER dan DB_PASSWORD pada .env dengan akun PostgreSQL existing. Akun ini berbeda dari login Owner/Kasir.',
            );
        }
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/D', $config['schema'])) {
            throw new HttpException(
                503,
                'DB_SCHEMA tidak valid. Gunakan nama schema PostgreSQL berupa huruf, angka, dan underscore.',
            );
        }
        if (
            !ctype_digit($config['port']) ||
            (int) $config['port'] < 1 ||
            (int) $config['port'] > 65535 ||
            preg_match('/[;\s\x00\x27\x22\\\\]/', $config['host'] . $config['database'])
        ) {
            throw new HttpException(503, 'Periksa format DB_HOST, DB_PORT dan DB_NAME pada .env.');
        }
        try {
            $pdo = new PDO(
                "pgsql:host={$config['host']};port={$config['port']};dbname={$config['database']};connect_timeout=5",
                $config['user'],
                $config['password'],
                [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false,
                ],
            );
            $statement = $pdo->prepare(
                "SELECT set_config('search_path', ?, false), set_config('TimeZone', ?, false)",
            );
            $statement->execute(['"' . $config['schema'] . '", pg_catalog', date_default_timezone_get()]);
            return self::$pdo = $pdo;
        } catch (\PDOException $error) {
            error_log(
                filter_var(env('APP_DEBUG', 'false'), FILTER_VALIDATE_BOOLEAN)
                    ? 'PostgreSQL connection unavailable (SQLSTATE ' .
                        preg_replace('/[^A-Za-z0-9]/', '', (string) $error->getCode()) .
                        ').'
                    : 'PostgreSQL connection unavailable.',
            );
            throw new HttpException(
                503,
                'Koneksi PostgreSQL belum berhasil. Periksa host, port, nama database, akun dan izin pada .env. Jalankan php app/console.php db:check.',
            );
        }
    }

    public static function transaction(callable $work): mixed
    {
        $pdo = self::connection();
        $pdo->beginTransaction();
        try {
            $result = $work();
            $pdo->commit();
            return $result;
        } catch (\Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $error;
        }
    }
}
