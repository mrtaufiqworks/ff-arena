<?php

namespace App\Http\Controllers\Admin;

use App\Enums\WindowType;
use App\Http\Controllers\Controller;
use App\Models\RegistrationWindow;
use App\Models\TournamentSetting;
use App\Services\AuditLogger;
use App\Services\CurrentTournament;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Tournament configuration: nothing about the edition is hardcoded (spec §1). */
class SettingsController extends Controller
{
    /** Validation rules for every editable policy key (see App\Support\PolicyDefaults). */
    public const POLICY_RULES = [
        'min_import_age' => 'nullable|integer|min:5|max:40',
        'guardian_consent_age' => 'required|integer|min:10|max:21',
        'max_imports_on_court' => 'nullable|integer|min:0|max:5',
        'organiser_name' => 'nullable|string|max:120',
        'contact_email' => 'nullable|email|max:120',
        'contact_phone' => 'nullable|string|max:30',
        'contact_whatsapp' => 'nullable|string|max:30',
        'contact_address' => 'nullable|string|max:300',
        'bank_details' => 'nullable|string|max:600',
        'points_win' => 'required|integer|min:0|max:10',
        'points_draw' => 'required|integer|min:0|max:10',
        'points_loss' => 'required|integer|min:0|max:10',
        'tie_breakers' => 'required|array|min:1',
        'tie_breakers.*' => 'in:points,goal_difference,goals_for,head_to_head,fair_play,drawing_of_lots',
        'match_duration_minutes' => 'required|integer|min:5|max:120',
        'match_interval_minutes' => 'required|integer|min:0|max:60',
        'min_rest_minutes' => 'required|integer|min:0|max:180',
        'matchday_first_kickoff' => 'required|date_format:H:i',
        'walkover_goals' => 'required|integer|min:0|max:10',
        'match_squad_max' => 'required|integer|min:5|max:20',
        'red_card_suspension_matches' => 'required|integer|min:0|max:10',
        'yellow_card_threshold' => 'required|integer|min:0|max:10',
        'yellow_accumulation_suspension_matches' => 'required|integer|min:0|max:10',
        'card_expiry_hours_after_event' => 'required|integer|min:1|max:720',
        'retention_days_after_event' => 'required|integer|min:7|max:3650',
    ];

    public const POLICY_BOOLEANS = ['guardian_consent_required', 'enforce_max_imports_on_court', 'public_player_names', 'knockout_penalties', 'block_inspect'];

    public function edit(CurrentTournament $current)
    {
        $t = $current->require();

        return view('admin.settings', ['t' => $t, 'windows' => $t->windows()->get()->keyBy('window')]);
    }

    public function update(Request $request, CurrentTournament $current, AuditLogger $audit)
    {
        $t = $current->require();
        $data = $request->validate(self::POLICY_RULES + [
            'name' => 'required|string|max:120',
            'venue' => 'required|string|max:160',
            'tournament_date' => 'required|date_format:Y-m-d',
            'start_time' => 'required|date_format:H:i',
            'end_time' => 'required|date_format:H:i|after:start_time',
            'fee' => 'required|regex:/^\d{1,6}(\.\d{1,2})?$/',
            'min_players' => 'required|integer|min:1|max:30',
            'max_players' => 'required|integer|gte:min_players|max:30',
            'max_imports' => 'required|integer|min:0|lte:max_players',
            'min_matchday_attendance' => 'required|integer|min:1|lte:max_players',
            'alumni_birth_year' => 'required|integer|min:1950|max:2100',
            'earliest_import_birth_year' => 'required|integer|min:1950|max:2100',
            'max_teams' => 'nullable|integer|min:2|max:512',
            'team_name_max_length' => 'required|integer|min:10|max:80',
            'waitlist_enabled' => 'boolean',
            'allow_multiple_teams_per_school' => 'boolean',
            'player_email_verification' => 'boolean',
            'windows' => 'required|array',
            'windows.*.opens_at' => 'required|date_format:Y-m-d\TH:i',
            'windows.*.closes_at' => 'required|date_format:Y-m-d\TH:i',
        ]);
        $before = $t->only(['fee_cents', 'min_players', 'max_players', 'max_imports', 'alumni_birth_year', 'earliest_import_birth_year', 'max_teams']);

        DB::transaction(function () use ($t, $data, $request) {
            $t->fill([
                'name' => mb_strtoupper(trim($data['name'])),
                'venue' => trim($data['venue']),
                'tournament_date' => $data['tournament_date'],
                'start_time' => $data['start_time'],
                'end_time' => $data['end_time'],
                'fee_cents' => \App\Services\Registration\PaymentService::toCents($data['fee']),
                'min_players' => $data['min_players'],
                'max_players' => $data['max_players'],
                'max_imports' => $data['max_imports'],
                'min_matchday_attendance' => $data['min_matchday_attendance'],
                'alumni_birth_year' => $data['alumni_birth_year'],
                'earliest_import_birth_year' => $data['earliest_import_birth_year'],
                'max_teams' => $data['max_teams'] ?? null,
                'team_name_max_length' => $data['team_name_max_length'],
                'waitlist_enabled' => $request->boolean('waitlist_enabled'),
                'allow_multiple_teams_per_school' => $request->boolean('allow_multiple_teams_per_school'),
                'player_email_verification' => $request->boolean('player_email_verification'),
            ])->save();

            foreach (self::POLICY_RULES as $key => $rule) {
                if (! str_contains($key, '.')) {
                    $value = $data[$key] ?? null;
                    if (is_string($value)) {
                        $value = trim($value) === '' ? null : trim($value);
                    }
                    if (is_numeric($value) && str_contains($rule, 'integer')) {
                        $value = (int) $value;
                    }
                    if ($key === 'tie_breakers') {
                        $value = array_values(array_unique($value));
                    }
                    $t->putSetting($key, $value);
                }
            }
            foreach (self::POLICY_BOOLEANS as $key) {
                $t->putSetting($key, $request->boolean($key));
            }

            foreach (WindowType::cases() as $type) {
                $w = $data['windows'][$type->value] ?? null;
                if (! $w) {
                    continue;
                }
                $open = CarbonImmutable::createFromFormat('Y-m-d\TH:i', $w['opens_at'], $t->timezone)->utc();
                $close = CarbonImmutable::createFromFormat('Y-m-d\TH:i', $w['closes_at'], $t->timezone)->utc();
                if ($close <= $open) {
                    throw new \App\Exceptions\BusinessRuleException(__('admin.window_order', ['window' => $type->label()]));
                }
                RegistrationWindow::updateOrCreate(['tournament_id' => $t->id, 'window' => $type->value], ['opens_at' => $open, 'closes_at' => $close]);
            }
        });
        $current->forget();
        $audit->log('settings.updated', 'tournament', $t->id, $before, $t->fresh()->only(array_keys($before)));

        return back()->with('status', __('admin.settings_saved'));
    }
}
