<?php

namespace App\Services\Normalizers;

/** Jersey numbers 0–99, integers only; "01" and "1" are the same number (spec §11.9). */
final class JerseyNumber
{
    /** @return int|null|false  int = valid, null = empty, false = invalid */
    public static function parse(mixed $input): int|null|false
    {
        if ($input === null) {
            return null;
        }
        $s = trim((string) $input);
        if ($s === '') {
            return null;
        }
        if (! preg_match('/^\d{1,3}$/', $s)) {
            return false;
        }
        $n = (int) $s;

        return $n <= 99 ? $n : false;
    }
}
