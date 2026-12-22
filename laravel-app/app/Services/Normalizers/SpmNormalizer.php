<?php

namespace App\Services\Normalizers;

/** SPM candidate numbers (spec §11.5): uppercase, separators removed, leading zeros kept. */
final class SpmNormalizer
{
    public static function normalize(?string $input): string
    {
        return mb_strtoupper(preg_replace('/[\s\-\/]+/', '', trim((string) $input)) ?? '', 'UTF-8');
    }

    public static function isValid(string $normalized): bool
    {
        return preg_match('/^[A-Z0-9]{4,20}$/', $normalized) === 1;
    }
}
