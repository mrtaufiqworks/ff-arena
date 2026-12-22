<?php

namespace App\Services\Normalizers;

/**
 * Prevents spreadsheet / CSV formula injection (spec §5.1, §33).
 * Values starting with = + - @ tab or CR are prefixed with an apostrophe.
 */
final class FormulaGuard
{
    public static function cell(mixed $value): mixed
    {
        if (! is_string($value) || $value === '') {
            return $value;
        }

        return preg_match('/^[=+\-@\t\r]/', $value) ? "'".$value : $value;
    }

    public static function row(array $values): array
    {
        return array_map([self::class, 'cell'], $values);
    }
}
