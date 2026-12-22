<?php

namespace App\Support;

/**
 * Defaults for edition-level policies stored in `tournament_settings`.
 * Every value is editable in Admin Portal → Tournament Settings; these
 * defaults apply only until the organiser saves a value.
 */
final class PolicyDefaults
{
    public const VALUES = [
        // Eligibility (organiser decisions 2026-12-08)
        'min_import_age' => null,                      // no lower age limit: younger than 2005 cohort is allowed
        'guardian_consent_required' => true,
        'guardian_consent_age' => 17,                  // players UNDER this age need guardian consent
        'max_imports_on_court' => 2,
        'enforce_max_imports_on_court' => false,
        'public_player_names' => false,
        'block_inspect' => true,              // deterrent only: blocks right-click and DevTools shortcuts

        // Contact details shown on the public website
        'organiser_name' => 'FUTSAL FIESTA Organising Committee',
        'contact_email' => null,
        'contact_phone' => null,
        'contact_whatsapp' => null,
        'contact_address' => null,
        'bank_details' => null,                        // payment instructions text shown to Captains

        // Competition
        'points_win' => 3,
        'points_draw' => 1,
        'points_loss' => 0,
        'tie_breakers' => ['points', 'goal_difference', 'goals_for', 'head_to_head', 'fair_play', 'drawing_of_lots'],
        'match_duration_minutes' => 20,
        'match_interval_minutes' => 5,
        'min_rest_minutes' => 15,
        'matchday_first_kickoff' => '08:00',
        'knockout_penalties' => true,
        'walkover_goals' => 3,
        'match_squad_max' => 10,

        // Discipline
        'red_card_suspension_matches' => 1,
        'yellow_card_threshold' => 2,
        'yellow_accumulation_suspension_matches' => 1,

        // Accreditation and privacy
        'card_expiry_hours_after_event' => 24,
        'retention_days_after_event' => 180,
    ];

    public const TIE_BREAKERS = ['points', 'goal_difference', 'goals_for', 'head_to_head', 'fair_play', 'drawing_of_lots'];
}
