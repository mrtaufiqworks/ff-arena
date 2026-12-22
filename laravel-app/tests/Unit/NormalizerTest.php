<?php

namespace Tests\Unit;

use App\Services\Normalizers\EmailNormalizer;
use App\Services\Normalizers\FormulaGuard;
use App\Services\Normalizers\JerseyNumber;
use App\Services\Normalizers\MyKad;
use App\Services\Normalizers\NameNormalizer;
use App\Services\Normalizers\PhoneNormalizer;
use App\Services\Normalizers\SpmNormalizer;
use App\Services\Normalizers\TeamNameNormalizer;
use App\Services\Registration\PaymentService;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class NormalizerTest extends TestCase
{
    private function ref(): CarbonImmutable
    {
        return CarbonImmutable::parse('2027-06-05', 'Asia/Kuala_Lumpur');
    }

    #[Test] public function t014_rejects_invalid_mykad_date(): void
    {
        $this->assertSame('invalid_date', MyKad::parse('051332-14-1234', $this->ref())['error']);
        $this->assertSame('invalid_date', MyKad::parse('050230-14-1234', $this->ref())['error']);
    }

    #[Test] public function t015_rejects_invalid_length_without_truncation(): void
    {
        $this->assertSame('length', MyKad::parse('05031514123', $this->ref())['error']);
        $this->assertSame('length', MyKad::parse('0503151412345', $this->ref())['error']); // 13 digits: never truncated
        $this->assertSame('digits_only', MyKad::parse('05031A141234', $this->ref())['error']);
    }

    #[Test] public function t016_preserves_leading_zeros_and_formats(): void
    {
        $r = MyKad::parse('050315141234', $this->ref());
        $this->assertTrue($r['ok']);
        $this->assertSame('050315141234', $r['value']->digits);
        $this->assertSame('050315-14-1234', $r['value']->formatted());
        $this->assertSame('******-**-1234', $r['value']->masked());
        $this->assertSame(2005, $r['value']->birthYear());
        $this->assertSame(22, $r['value']->ageOn($this->ref()));
    }

    #[Test] public function accepts_pasted_numbers_with_separators(): void
    {
        $this->assertTrue(MyKad::parse(' 050315 14 1234 ', $this->ref())['ok']);
        $this->assertTrue(MyKad::parse('050315-14-1234', $this->ref())['ok']);
    }

    #[Test] public function century_is_not_silently_assumed(): void
    {
        // 1905 is implausible (age > 115) → 2005, not ambiguous.
        $this->assertFalse(MyKad::parse('050315141234', $this->ref())['value']->centuryAmbiguous);
        // 1915 vs 2015: 1915 would be 112 years old (plausible) → flagged for Admin verification.
        $r = MyKad::parse('150315141234', $this->ref());
        $this->assertTrue($r['value']->centuryAmbiguous);
        // A year in the future under 20xx resolves to 19xx unambiguously.
        $r = MyKad::parse('990101141234', $this->ref());
        $this->assertSame(1999, $r['value']->birthYear());
        $this->assertFalse($r['value']->centuryAmbiguous);
    }

    #[Test] public function rejects_future_birth_dates(): void
    {
        $nextYear = (int) date('y') + 1;
        $code = sprintf('%02d0101141234', $nextYear);
        $r = MyKad::parse($code, $this->ref());
        // 20xx is future; 19xx interpretation exists, so it must resolve to 19xx rather than a future date.
        $this->assertTrue($r['ok']);
        $this->assertSame(1900 + $nextYear, $r['value']->birthYear());
    }

    #[Test] public function t017_t018_names_keep_legitimate_symbols_and_uppercase(): void
    {
        foreach (["muhammad sa'id", 'ahmad @ ali', 'muhammad al-fatih', 'kumar a/l rajan', 'Siti Nur’aini', 'Zoë  O.  Brien'] as $raw) {
            $n = NameNormalizer::normalize($raw);
            $this->assertTrue(NameNormalizer::isValid($n), $raw);
            $this->assertSame(mb_strtoupper(preg_replace('/\s+/u', ' ', trim($raw))), $n);
        }
        $this->assertSame('KUMAR A/L RAJAN', NameNormalizer::normalize('  kumar   a/l  rajan '));
        $this->assertFalse(NameNormalizer::isValid(NameNormalizer::normalize('   ')));
        $this->assertFalse(NameNormalizer::isValid(NameNormalizer::normalize('<script>alert(1)</script>')));
    }

    #[DataProvider('phones')]
    #[Test] public function t019_phone_formatting(string $in, ?string $display): void
    {
        $r = PhoneNormalizer::parse($in);
        $this->assertSame($display !== null, $r['ok'], $in);
        if ($display) {
            $this->assertSame($display, $r['display']);
        }
    }

    public static function phones(): array
    {
        return [
            ['0123456789', '012-3456789'], ['01123456789', '011-23456789'], ['+60123456789', '012-3456789'],
            ['012-345 6789', '012-3456789'], ['60123456789', '012-3456789'], ['012345678', null], ['01234567890', null],
            ['0312345678', null], ['+6512345678', null], ['abc', null], ['', null],
        ];
    }

    #[Test] public function t020_email_syntax(): void
    {
        $this->assertTrue(EmailNormalizer::isValidSyntax(EmailNormalizer::normalize('  Ali@Example.COM ')));
        $this->assertSame('Ali@example.com', EmailNormalizer::normalize('  Ali@Example.COM '));
        $this->assertFalse(EmailNormalizer::isValidSyntax('ali@'));
        $this->assertFalse(EmailNormalizer::isValidSyntax('ali example.com'));
        $this->assertSame('a***@e***.com', EmailNormalizer::hint('ali@example.com'));
    }

    #[Test] public function t026_to_t030_jersey_numbers(): void
    {
        $this->assertSame(0, JerseyNumber::parse('0'));
        $this->assertSame(99, JerseyNumber::parse('99'));
        $this->assertSame(1, JerseyNumber::parse('01'));
        $this->assertFalse(JerseyNumber::parse('100'));
        $this->assertFalse(JerseyNumber::parse('-1'));
        $this->assertFalse(JerseyNumber::parse('7.5'));
        $this->assertFalse(JerseyNumber::parse('A'));
        $this->assertNull(JerseyNumber::parse(''));
    }

    #[Test] public function spm_and_team_names(): void
    {
        $this->assertSame('WA045A012', SpmNormalizer::normalize(' wa045 a-012 '));
        $this->assertSame('00123', SpmNormalizer::normalize('00123'));
        $this->assertSame('TEAMFC', TeamNameNormalizer::key('Team  F.C.'));
        $this->assertSame(TeamNameNormalizer::key('TEAM F.C'), TeamNameNormalizer::key('team fc'));
    }

    #[Test] public function t074_formula_injection_is_neutralised(): void
    {
        $this->assertSame("'=HYPERLINK(\"x\")", FormulaGuard::cell('=HYPERLINK("x")'));
        $this->assertSame("'+1", FormulaGuard::cell('+1'));
        $this->assertSame("'@SUM(A1)", FormulaGuard::cell('@SUM(A1)'));
        $this->assertSame('ALI', FormulaGuard::cell('ALI'));
    }

    #[Test] public function money_uses_integer_cents(): void
    {
        $this->assertSame(30000, PaymentService::toCents('300'));
        $this->assertSame(15050, PaymentService::toCents('150.50'));
        $this->assertSame(10, PaymentService::toCents('0.1'));
        $this->assertSame('MYR 300.00', PaymentService::format(30000));
        $this->assertSame(30000, PaymentService::toCents('100') + PaymentService::toCents('150') + PaymentService::toCents('50'));
    }
}
