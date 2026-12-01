<?php

declare(strict_types=1);

namespace App\Validation;

use App\Support\HttpException;

final class Input
{
    public static function text(mixed $value, string $label, int $max = 100): string
    {
        if (!is_scalar($value)) {
            throw new HttpException(422, "$label tidak valid.");
        }
        $value = trim((string) $value);
        if ($value === '' || mb_strlen($value) > $max) {
            throw new HttpException(422, "$label wajib diisi, maksimal $max karakter.", [
                $label => "Periksa $label.",
            ]);
        }
        return $value;
    }

    public static function enum(mixed $value, array $choices, string $label): string
    {
        if (!in_array($value, $choices, true)) {
            throw new HttpException(422, "$label tidak valid.");
        }
        return $value;
    }

    public static function integer(mixed $value, string $label, int $min = 1, int $max = 9999): int
    {
        if (filter_var($value, FILTER_VALIDATE_INT) === false || (int) $value < $min || (int) $value > $max) {
            throw new HttpException(422, "$label harus {$min}–{$max}.");
        }
        return (int) $value;
    }

    public static function units(mixed $value, int $scale = 2, bool $positive = true): int
    {
        if (!is_scalar($value) || !preg_match('/^\d{1,10}(?:\.\d{1,' . $scale . '})?$/D', (string) $value)) {
            throw new HttpException(422, 'Angka tidak valid. Gunakan titik untuk desimal.');
        }
        $parts = explode('.', (string) $value);
        $scaledValue = (int) $parts[0] * 10 ** $scale + (int) str_pad($parts[1] ?? '', $scale, '0');
        if (($positive && $scaledValue <= 0) || $scaledValue > 999999999999) {
            throw new HttpException(422, 'Nilai harus positif dan dalam batas penyimpanan.');
        }
        return $scaledValue;
    }

    public static function decimal(int $scaledValue, int $scale = 2): string
    {
        return ($scaledValue < 0 ? '-' : '') .
            intdiv(abs($scaledValue), 10 ** $scale) .
            '.' .
            str_pad((string) (abs($scaledValue) % 10 ** $scale), $scale, '0', STR_PAD_LEFT);
    }

    public static function money(mixed $value): string
    {
        return self::decimal(self::units($value));
    }

    public static function date(mixed $value): string
    {
        $dateString = (string) $value;
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $dateString);
        if (!$date || $date->format('Y-m-d') !== $dateString) {
            throw new HttpException(422, 'Tanggal tidak valid.');
        }
        return $dateString;
    }
}
