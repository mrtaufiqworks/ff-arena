<?php

namespace App\Services\Normalizers;

/**
 * Email normalisation (spec §11.4). Syntax and domain checks only:
 * a valid domain never proves the mailbox exists.
 */
final class EmailNormalizer
{
    public static function normalize(?string $input): string
    {
        $email = trim((string) $input);
        $at = strrpos($email, '@');
        if ($at === false) {
            return $email;
        }
        $local = substr($email, 0, $at);
        $domain = mb_strtolower(substr($email, $at + 1), 'UTF-8');
        if (function_exists('idn_to_ascii') && preg_match('/[^\x20-\x7e]/', $domain)) {
            $ascii = idn_to_ascii($domain, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46);
            if ($ascii !== false) {
                $domain = $ascii;
            }
        }

        return $local.'@'.$domain;
    }

    /** Lookup key: case-insensitive for the whole address (practical mailbox semantics). */
    public static function lookupKey(string $normalized): string
    {
        return mb_strtolower($normalized, 'UTF-8');
    }

    public static function isValidSyntax(string $normalized): bool
    {
        return strlen($normalized) <= 254 && filter_var($normalized, FILTER_VALIDATE_EMAIL) !== false;
    }

    /**
     * @return string 'ok' | 'no_records' | 'unknown' (DNS unavailable: never blocks the user)
     */
    public static function domainStatus(string $normalized): string
    {
        if (! config('ffarena.email_dns_check', true)) {
            return 'unknown';
        }
        $domain = substr($normalized, strrpos($normalized, '@') + 1);
        try {
            $mx = @checkdnsrr($domain, 'MX');
            if ($mx) {
                return 'ok';
            }
            $a = @checkdnsrr($domain, 'A') || @checkdnsrr($domain, 'AAAA');

            return $a ? 'ok' : 'no_records';
        } catch (\Throwable) {
            return 'unknown';
        }
    }

    public static function hint(string $normalized): string
    {
        [$local, $domain] = array_pad(explode('@', $normalized, 2), 2, '');
        $d = explode('.', $domain);
        $first = $d[0] ?? '';
        $tld = count($d) > 1 ? '.'.end($d) : '';

        return mb_substr($local, 0, 1).'***@'.mb_substr($first, 0, 1).'***'.$tld;
    }
}
