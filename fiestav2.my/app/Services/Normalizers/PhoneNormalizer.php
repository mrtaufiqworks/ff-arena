<?php

namespace App\Services\Normalizers;

/**
 * Malaysian mobile numbers (spec §11.3). Canonical form is E.164 (+60...),
 * display form is 0XX-XXXXXXX. Excess digits are rejected, never truncated.
 */
final class PhoneNormalizer
{
    /** prefix => subscriber digits after the 3-digit prefix */
    private const PREFIXES = ['010' => 7, '011' => 8, '012' => 7, '013' => 7, '014' => 7, '016' => 7, '017' => 7, '018' => 7, '019' => 7];

    /** @return array{ok:bool, error?:string, canonical?:string, display?:string} */
    public static function parse(?string $input): array
    {
        $raw = trim((string) $input);
        if ($raw === '') {
            return ['ok' => false, 'error' => 'required'];
        }
        if (preg_match('/[^0-9+\s\-()]/', $raw) || substr_count($raw, '+') > 1 || (str_contains($raw, '+') && ! str_starts_with($raw, '+'))) {
            return ['ok' => false, 'error' => 'invalid'];
        }
        $digits = preg_replace('/\D/', '', $raw);
        if (str_starts_with($raw, '+')) {
            if (! str_starts_with($digits, '60')) {
                return ['ok' => false, 'error' => 'malaysian_only'];
            }
            $digits = '0'.substr($digits, 2);
        } elseif (str_starts_with($digits, '60') && strlen($digits) >= 11) {
            $digits = '0'.substr($digits, 2);
        }

        $prefix = substr($digits, 0, 3);
        if (! isset(self::PREFIXES[$prefix])) {
            return ['ok' => false, 'error' => 'invalid'];
        }
        if (strlen($digits) !== 3 + self::PREFIXES[$prefix]) {
            return ['ok' => false, 'error' => 'length'];
        }

        return [
            'ok' => true,
            'canonical' => '+6'.$digits,
            'display' => $prefix.'-'.substr($digits, 3),
        ];
    }

    public static function displayFromCanonical(string $canonical): string
    {
        $r = self::parse($canonical);

        return $r['ok'] ? $r['display'] : $canonical;
    }
}
