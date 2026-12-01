<?php

declare(strict_types=1);
define('ROOT', dirname(__DIR__));
spl_autoload_register(static function (string $class): void {
    if (!str_starts_with($class, 'App\\')) {
        return;
    }
    $path = ROOT . '/app/' . str_replace('\\', '/', substr($class, 4)) . '.php';
    if (is_file($path)) {
        require $path;
    }
});
$environmentFile = ROOT . '/.env';
if (is_file($environmentFile)) {
    foreach (file($environmentFile, FILE_IGNORE_NEW_LINES) as $line) {
        if (trim($line) === '' || str_starts_with(trim($line), '#') || !str_contains($line, '=')) {
            continue;
        }
        [$key, $value] = explode('=', $line, 2);
        $key = trim($key);
        $value = trim($value);
        if (
            strlen($value) >= 2 &&
            in_array($value[0], ["'", '"'], true) &&
            substr($value, -1) === $value[0]
        ) {
            $value = substr($value, 1, -1);
        }
        if (preg_match('/^[A-Z_][A-Z0-9_]*$/D', $key) && getenv($key) === false) {
            putenv($key . '=' . $value);
        }
    }
}
date_default_timezone_set(
    in_array(env('APP_TIMEZONE', 'Asia/Jakarta'), timezone_identifiers_list(), true)
        ? env('APP_TIMEZONE', 'Asia/Jakarta')
        : 'Asia/Jakarta',
);
umask(0077);
ini_set('display_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);
ini_set('error_log', App\Support\Runtime::directory() . '/php-error.log');
function env(string $key, string $default = ''): string
{
    $value = getenv($key);
    return $value === false ? $default : $value;
}

/** Web entry calls this inside its exception handler; CLI checks stay read-only. */
function initializeDefaultAccounts(): void
{
    (new App\Services\DefaultAccountsService())->initializeIfEnabled();
}

function e(mixed $value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function rupiah(mixed $value): string
{
    return 'Rp ' . number_format((float) $value, 0, ',', '.');
}

function csrf(): string
{
    return '<input type="hidden" name="_csrf" value="' . e($_SESSION['_csrf']) . '">';
}

function url(string $path): string
{
    return $path;
}

function redirect(string $path): never
{
    header('Location: ' . $path, true, 303);
    exit();
}

function render(string $template, array $vars = []): void
{
    extract($vars, EXTR_SKIP);
    ob_start();
    try {
        require ROOT . '/app/Views/pages/' . $template . '.php';
        $content = ob_get_clean();
    } catch (Throwable $error) {
        ob_end_clean();
        throw $error;
    }
    require ROOT . '/app/Views/layouts/main.php';
    unset($_SESSION['old'], $_SESSION['errors']);
}
