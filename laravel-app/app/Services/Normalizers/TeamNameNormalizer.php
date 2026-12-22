<?php

namespace App\Services\Normalizers;

final class TeamNameNormalizer
{
    public const PATTERN = "/^[\p{L}\p{M}\p{N}][\p{L}\p{M}\p{N}\s'’\-\/\.&!(),:#+]*$/u";

    /** Display value: trimmed, collapsed whitespace, uppercase. */
    public static function display(?string $value): string
    {
        $value = trim(preg_replace('/\s+/u', ' ', (string) $value) ?? '');

        return mb_strtoupper($value, 'UTF-8');
    }

    /** Comparison key for duplicate detection: letters and digits only. */
    public static function key(string $display): string
    {
        return preg_replace('/[^\p{L}\p{N}]+/u', '', mb_strtoupper($display, 'UTF-8')) ?? '';
    }

    public static function isValid(string $display, int $max): bool
    {
        return $display !== '' && mb_strlen($display) <= $max && preg_match(self::PATTERN, $display) === 1
            && self::key($display) !== '';
    }
}
