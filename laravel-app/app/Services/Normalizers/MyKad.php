<?php

namespace App\Services\Normalizers;

use Carbon\CarbonImmutable;

/**
 * Parses and validates a Malaysian MyKad number (spec §11.2).
 * A valid format does NOT prove identity; physical and Admin verification remain required.
 */
final class MyKad
{
    /** Years of age above which a 19xx interpretation is treated as implausible. */
    public const PLAUSIBLE_MAX_AGE = 115;

    private function __construct(
        public readonly string $digits,
        public readonly CarbonImmutable $birthDate,
        public readonly bool $centuryAmbiguous,
    ) {}

    /**
     * @return array{ok:bool, error?:string, value?:self}
     *         error is a translation key under validation.mykad.*
     */
    public static function parse(?string $input, CarbonImmutable $referenceDate): array
    {
        $raw = trim((string) $input);
        if ($raw === '') {
            return ['ok' => false, 'error' => 'required'];
        }
        if (preg_match('/[^0-9\s\-]/', $raw)) {
            return ['ok' => false, 'error' => 'digits_only'];
        }
        $digits = preg_replace('/[\s\-]/', '', $raw);
        if (strlen($digits) !== 12) {
            return ['ok' => false, 'error' => 'length'];
        }

        $yy = (int) substr($digits, 0, 2);
        $mm = (int) substr($digits, 2, 2);
        $dd = (int) substr($digits, 4, 2);

        $today = CarbonImmutable::now($referenceDate->getTimezone())->startOfDay();
        $c20 = 2000 + $yy;
        $c19 = 1900 + $yy;

        $candidates = [];
        foreach ([$c20, $c19] as $year) {
            if (checkdate($mm, $dd, $year)) {
                $d = CarbonImmutable::create($year, $mm, $dd, 0, 0, 0, $referenceDate->getTimezone());
                if ($d->lessThanOrEqualTo($today)) {
                    $candidates[$year] = $d;
                }
            }
        }

        if ($candidates === []) {
            // Either an impossible calendar date or a date in the future under every interpretation.
            return ['ok' => false, 'error' => checkdate($mm, $dd, $c20) || checkdate($mm, $dd, $c19) ? 'future_date' : 'invalid_date'];
        }

        if (isset($candidates[$c20])) {
            $birth = $candidates[$c20];
            $alt = $candidates[$c19] ?? null;
            $ambiguous = $alt !== null && $alt->diffInYears($referenceDate) <= self::PLAUSIBLE_MAX_AGE;
        } else {
            $birth = $candidates[$c19];
            $ambiguous = false;
        }

        return ['ok' => true, 'value' => new self($digits, $birth, $ambiguous)];
    }

    public function formatted(): string
    {
        return substr($this->digits, 0, 6).'-'.substr($this->digits, 6, 2).'-'.substr($this->digits, 8, 4);
    }

    public function masked(): string
    {
        return self::maskFromLast4(substr($this->digits, -4));
    }

    public static function maskFromLast4(string $last4): string
    {
        return '******-**-'.$last4;
    }

    public function last4(): string
    {
        return substr($this->digits, -4);
    }

    public function birthYear(): int
    {
        return (int) $this->birthDate->format('Y');
    }

    public function ageOn(CarbonImmutable $date): int
    {
        return (int) $this->birthDate->diffInYears($date);
    }
}
