<?php

namespace App\Services\Normalizers;

/**
 * Personal names (spec §11.1): Unicode-aware, uppercase, whitespace-collapsed.
 * Legitimate punctuation such as ' ’ - / . @ , ( ) is preserved.
 */
final class NameNormalizer
{
    public const PATTERN = "/^[\p{L}\p{M}][\p{L}\p{M}\s'’`\-\/\.@,()]*$/u";

    public static function normalize(?string $value): string
    {
        $value = (string) $value;
        $value = preg_replace('/[\x{00A0}\x{2000}-\x{200B}\x{3000}]/u', ' ', $value) ?? '';
        $value = trim(preg_replace('/\s+/u', ' ', $value) ?? '');

        return mb_strtoupper($value, 'UTF-8');
    }

    public static function isValid(string $normalized, int $max = 150): bool
    {
        return $normalized !== ''
            && mb_strlen($normalized) <= $max
            && preg_match(self::PATTERN, $normalized) === 1;
    }
}
