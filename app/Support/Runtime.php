<?php

declare(strict_types=1);

namespace App\Support;

/** Private per-project, per-OS-user state; never inside the distributed project. */
final class Runtime
{
    public static function directory(): string
    {
        $user = function_exists('posix_geteuid') ? (string) posix_geteuid() : get_current_user();
        $path =
            rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR) .
            '/teh-sari-' .
            substr(hash('sha256', ROOT . '|' . $user), 0, 24);
        return self::privateDirectory($path);
    }

    public static function sessions(): string
    {
        return self::privateDirectory(self::directory() . '/sessions');
    }

    private static function privateDirectory(string $path): string
    {
        if (!is_dir($path) && !@mkdir($path, 0700) && !is_dir($path)) {
            throw new \RuntimeException(
                'Direktori runtime privat tidak dapat dibuat. Periksa izin direktori temporary PHP.',
            );
        }
        clearstatcache(true, $path);
        $stat = lstat($path);
        if (
            is_link($path) ||
            !$stat ||
            !is_dir($path) ||
            (function_exists('posix_geteuid') && $stat['uid'] !== posix_geteuid()) ||
            ($stat['mode'] & 0077) !== 0 ||
            !is_writable($path)
        ) {
            throw new \RuntimeException(
                'Direktori runtime harus privat, dimiliki akun PHP, dan dapat ditulis.',
            );
        }
        return $path;
    }
}
