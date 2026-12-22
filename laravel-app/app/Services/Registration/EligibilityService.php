<?php

namespace App\Services\Registration;

use App\Enums\PlayerCategory;
use App\Enums\PlayerStatus;
use App\Models\Player;
use App\Models\Team;
use App\Models\Tournament;
use App\Services\Crypto\Fingerprinter;
use App\Services\Normalizers\MyKad;

/**
 * Server-authoritative eligibility engine (spec §8, §12).
 *
 * Classification (organiser decision 2026-12-08):
 *  - born before earliest_import_birth_year           → NOT ELIGIBLE
 *  - born in alumni_birth_year                        → Captain chooses ALUMNI or IMPORT
 *                                                       (ALUMNI = from the represented school, SPM proof required)
 *  - born after alumni_birth_year (younger)           → IMPORT automatically (subject to quota)
 *
 * The result contains only the minimum information needed: it never reveals
 * the identity or team of a duplicate registration.
 */
class EligibilityService
{
    public const BASIC_PASSED = 'BASIC_PASSED';
    public const NOT_ELIGIBLE = 'NOT_ELIGIBLE';

    public function __construct(private readonly Fingerprinter $fp) {}

    /**
     * @return array{
     *   status:string, messages:list<string>, birth_year:?int, age:?int, category:?string,
     *   allowed_categories:list<string>, century_ambiguous:bool, requires_guardian_consent:bool,
     *   import_slots_left:int, squad_slots_left:int
     * }
     */
    public function evaluate(Tournament $t, Team $team, ?string $mykadInput, ?string $requestedCategory = null, ?string $excludePlayerId = null, ?string $legacySchoolId = null): array
    {
        $result = [
            'status' => self::NOT_ELIGIBLE, 'messages' => [], 'birth_year' => null, 'age' => null, 'category' => null,
            'allowed_categories' => [], 'century_ambiguous' => false, 'requires_guardian_consent' => false,
            'import_slots_left' => 0, 'squad_slots_left' => 0,
        ];

        $parsed = MyKad::parse($mykadInput, $t->dateInZone());
        if (! $parsed['ok']) {
            $result['messages'][] = __('validation.mykad.'.$parsed['error']);

            return $result;
        }
        /** @var MyKad $mykad */
        $mykad = $parsed['value'];
        $birthYear = $mykad->birthYear();
        $age = $mykad->ageOn($t->dateInZone());
        $result['birth_year'] = $birthYear;
        $result['age'] = $age;
        $result['century_ambiguous'] = $mykad->centuryAmbiguous;

        // Age rule.
        if ($birthYear < $t->earliest_import_birth_year) {
            $result['messages'][] = __('eligibility.too_old', ['year' => $t->earliest_import_birth_year]);

            return $result;
        }
        $minImportAge = $t->setting('min_import_age');
        if ($minImportAge !== null && $age < (int) $minImportAge) {
            $result['messages'][] = __('eligibility.too_young', ['age' => (int) $minImportAge]);

            return $result;
        }

        // Duplicate active registration within this edition (any team).
        $activeKey = $t->id.':'.$this->fp->mykad($mykad->digits);
        $dupe = Player::where('active_identity_key', $activeKey)
            ->when($excludePlayerId, fn ($q) => $q->where('id', '!=', $excludePlayerId))->exists();
        if ($dupe) {
            $result['messages'][] = __('eligibility.duplicate');

            return $result;
        }

        // Capacity and quota.
        $active = $team->players()->whereIn('status', PlayerStatus::activeValues())
            ->when($excludePlayerId, fn ($q) => $q->where('id', '!=', $excludePlayerId));
        $count = (clone $active)->count();
        $imports = (clone $active)->where('category', PlayerCategory::IMPORT->value)->count();
        $result['squad_slots_left'] = max(0, $t->max_players - $count);
        $result['import_slots_left'] = max(0, $t->max_imports - $imports);
        if ($count >= $t->max_players) {
            $result['messages'][] = __('eligibility.squad_full', ['max' => $t->max_players]);

            return $result;
        }

        // Category determination.
        $alumniYear = $birthYear === (int) $t->alumni_birth_year;
        $importOk = $result['import_slots_left'] > 0;
        $requested = in_array($requestedCategory, [PlayerCategory::ALUMNI->value, PlayerCategory::IMPORT->value], true) ? $requestedCategory : null;
        if ($requested === null && $legacySchoolId !== null && $alumniYear) {
            // Programmatic callers that still pass an original school instead of a category.
            $requested = $legacySchoolId === $team->school_id ? PlayerCategory::ALUMNI->value : PlayerCategory::IMPORT->value;
        }

        if ($alumniYear) {
            $result['allowed_categories'] = array_values(array_filter([
                PlayerCategory::ALUMNI->value,
                $importOk ? PlayerCategory::IMPORT->value : null,
            ]));
            if ($requested === PlayerCategory::IMPORT->value && ! $importOk) {
                $result['messages'][] = __('eligibility.import_full', ['max' => $t->max_imports]);

                return $result;
            }
            $result['status'] = self::BASIC_PASSED;
            if ($requested === null) {
                $result['messages'][] = __('eligibility.choose_category', ['year' => $t->alumni_birth_year]);
            } else {
                $result['category'] = $requested;
                $result['messages'][] = $requested === PlayerCategory::ALUMNI->value ? __('eligibility.alumni') : __('eligibility.import_chosen');
            }
        } else {
            if (! $importOk) {
                $result['messages'][] = __('eligibility.import_full', ['max' => $t->max_imports]);

                return $result;
            }
            $result['category'] = PlayerCategory::IMPORT->value;
            $result['allowed_categories'] = [PlayerCategory::IMPORT->value];
            $result['status'] = self::BASIC_PASSED;
            $result['messages'][] = __('eligibility.import_younger', ['year' => $t->alumni_birth_year]);
        }

        if ((bool) $t->setting('guardian_consent_required') && $age < (int) $t->setting('guardian_consent_age')) {
            $result['requires_guardian_consent'] = true;
            $result['messages'][] = __('eligibility.guardian_required', ['age' => (int) $t->setting('guardian_consent_age')]);
        }
        if ($mykad->centuryAmbiguous) {
            $result['messages'][] = __('eligibility.century_ambiguous');
        }
        $result['messages'][] = __('eligibility.documents_pending');

        return $result;
    }
}
