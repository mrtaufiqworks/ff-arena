<?php

namespace App\Models;

use App\Enums\WindowType;
use App\Models\Concerns\UsesRandomUuid;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Tournament extends Model
{
    use UsesRandomUuid;

    protected $fillable = [
        'edition', 'name', 'code_prefix', 'venue', 'tournament_date', 'start_time', 'end_time', 'timezone',
        'currency', 'fee_cents', 'min_players', 'max_players', 'max_imports', 'min_matchday_attendance',
        'alumni_birth_year', 'earliest_import_birth_year', 'max_teams', 'waitlist_enabled',
        'allow_multiple_teams_per_school', 'team_name_max_length', 'player_email_verification',
    ];

    protected function casts(): array
    {
        return [
            'tournament_date' => 'immutable_date',
            'waitlist_enabled' => 'bool',
            'allow_multiple_teams_per_school' => 'bool',
            'player_email_verification' => 'bool',
            'is_active' => 'bool',
        ];
    }

    public static function active(): ?self
    {
        return static::query()->where('is_active', true)->first();
    }

    public function windows(): HasMany
    {
        return $this->hasMany(RegistrationWindow::class);
    }

    public function teams(): HasMany
    {
        return $this->hasMany(Team::class);
    }

    public function settings(): HasMany
    {
        return $this->hasMany(TournamentSetting::class);
    }

    public function window(WindowType $type): ?RegistrationWindow
    {
        return $this->windows->firstWhere('window', $type->value);
    }

    /** Tournament date at 00:00 in the tournament timezone (used for age calculations). */
    public function dateInZone(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->tournament_date->format('Y-m-d'), $this->timezone);
    }

    public function setting(string $key, mixed $default = null): mixed
    {
        $row = $this->settings->firstWhere('key', $key);
        if ($row) {
            return json_decode($row->value, true);
        }

        return func_num_args() > 1 ? $default : (\App\Support\PolicyDefaults::VALUES[$key] ?? null);
    }

    public function putSetting(string $key, mixed $value): void
    {
        TournamentSetting::updateOrCreate(['tournament_id' => $this->id, 'key' => $key], ['value' => json_encode($value)]);
        $this->unsetRelation('settings');
    }

    /** Tournament end as a UTC instant (date + end time in the tournament timezone). */
    public function endsAt(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->tournament_date->format('Y-m-d').' '.substr((string) $this->end_time, 0, 5), $this->timezone)->utc();
    }

    public function startsAt(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->tournament_date->format('Y-m-d').' '.substr((string) $this->start_time, 0, 5), $this->timezone)->utc();
    }

    public function feeFormatted(): string
    {
        return $this->currency.' '.number_format($this->fee_cents / 100, 2);
    }
}
