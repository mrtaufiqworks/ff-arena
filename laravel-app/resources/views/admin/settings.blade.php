@php
    $tz = $t->timezone;
    $policy = fn ($k) => old($k, $t->setting($k));
    $fmt = fn ($dt) => $dt ? $dt->timezone($tz)->format('Y-m-d\TH:i') : '';
@endphp
<x-layouts.portal :title="__('nav.settings')">
    <x-page-header :title="__('admin.settings_title')" :subtitle="__('admin.settings_intro')" />
    <form method="POST" action="{{ route('admin.settings.update') }}" class="space-y-6 max-w-5xl" novalidate>
        @csrf @method('PUT')

        <section class="card card-pad grid gap-4 md:grid-cols-2" aria-labelledby="s-event">
            <h2 id="s-event" class="text-2xl font-bold md:col-span-2">{{ __('admin.section_event') }}</h2>
            <div class="field"><label class="label" for="name">{{ __('admin.tournament_name') }}</label><input class="input" id="name" name="name" value="{{ old('name', $t->name) }}" required><x-error for="name" /></div>
            <div class="field"><label class="label" for="venue">{{ __('admin.venue') }}</label><input class="input" id="venue" name="venue" value="{{ old('venue', $t->venue) }}" required></div>
            <div class="field"><label class="label" for="tournament_date">{{ __('admin.date') }}</label><input class="input" type="date" id="tournament_date" name="tournament_date" value="{{ old('tournament_date', $t->tournament_date->format('Y-m-d')) }}" required></div>
            <div class="grid grid-cols-2 gap-3">
                <div class="field"><label class="label" for="start_time">{{ __('admin.start') }}</label><input class="input" type="time" id="start_time" name="start_time" value="{{ old('start_time', substr($t->start_time, 0, 5)) }}" required></div>
                <div class="field"><label class="label" for="end_time">{{ __('admin.end') }}</label><input class="input" type="time" id="end_time" name="end_time" value="{{ old('end_time', substr($t->end_time, 0, 5)) }}" required><x-error for="end_time" /></div>
            </div>
            <div class="field"><label class="label" for="fee">{{ __('admin.fee') }} ({{ $t->currency }})</label><input class="input" id="fee" name="fee" inputmode="decimal" value="{{ old('fee', number_format($t->fee_cents / 100, 2, '.', '')) }}" required><x-error for="fee" /></div>
            <div class="field"><label class="label" for="max_teams">{{ __('admin.max_teams') }}</label><input class="input" type="number" id="max_teams" name="max_teams" min="2" value="{{ old('max_teams', $t->max_teams) }}"><p class="hint">{{ __('admin.max_teams_hint') }}</p></div>
            <label class="flex items-center gap-2"><input type="hidden" name="waitlist_enabled" value="0"><input type="checkbox" name="waitlist_enabled" value="1" class="h-5 w-5" @checked($t->waitlist_enabled)> {{ __('admin.waitlist') }}</label>
            <label class="flex items-center gap-2"><input type="hidden" name="allow_multiple_teams_per_school" value="0"><input type="checkbox" name="allow_multiple_teams_per_school" value="1" class="h-5 w-5" @checked($t->allow_multiple_teams_per_school)> {{ __('admin.multi_school') }}</label>
            <div class="field"><label class="label" for="team_name_max_length">{{ __('admin.team_name_max') }}</label><input class="input" type="number" id="team_name_max_length" name="team_name_max_length" value="{{ $t->team_name_max_length }}" required></div>
        </section>

        <section class="card card-pad" aria-labelledby="s-win">
            <h2 id="s-win" class="text-2xl font-bold mb-1">{{ __('admin.section_windows') }}</h2>
            <p class="hint mb-4">{{ __('admin.windows_tz', ['tz' => $tz]) }}</p>
            <div class="grid gap-4 xl:grid-cols-2">
                @foreach (\App\Enums\WindowType::cases() as $w)
                    <fieldset class="border hairline rounded p-3 grid grid-cols-1 gap-2 sm:grid-cols-2 min-w-0"><legend class="px-1 font-semibold">{{ $w->label() }}</legend>
                        <div class="field min-w-0"><label class="label" for="w-{{ $w->value }}-o">{{ __('admin.opens') }}</label><input class="input min-w-0" type="datetime-local" id="w-{{ $w->value }}-o" name="windows[{{ $w->value }}][opens_at]" value="{{ old('windows.'.$w->value.'.opens_at', $fmt($windows[$w->value]->opens_at ?? null)) }}" required></div>
                        <div class="field min-w-0"><label class="label" for="w-{{ $w->value }}-c">{{ __('admin.closes') }}</label><input class="input min-w-0" type="datetime-local" id="w-{{ $w->value }}-c" name="windows[{{ $w->value }}][closes_at]" value="{{ old('windows.'.$w->value.'.closes_at', $fmt($windows[$w->value]->closes_at ?? null)) }}" required></div>
                    </fieldset>
                @endforeach
            </div>
        </section>

        <section class="card card-pad grid gap-4 md:grid-cols-3" aria-labelledby="s-squad">
            <h2 id="s-squad" class="text-2xl font-bold md:col-span-3">{{ __('admin.section_squad') }}</h2>
            @foreach (['min_players', 'max_players', 'max_imports', 'min_matchday_attendance', 'alumni_birth_year', 'earliest_import_birth_year'] as $f)
                <div class="field"><label class="label" for="{{ $f }}">{{ __('admin.f_'.$f) }}</label><input class="input" type="number" id="{{ $f }}" name="{{ $f }}" value="{{ old($f, $t->$f) }}" required><x-error :for="$f" /></div>
            @endforeach
            <div class="field"><label class="label" for="min_import_age">{{ __('admin.min_import_age') }}</label><input class="input" type="number" id="min_import_age" name="min_import_age" value="{{ $policy('min_import_age') }}"><p class="hint">{{ __('admin.blank_not_enforced') }}</p></div>
            <div class="field"><label class="label" for="guardian_consent_age">{{ __('admin.guardian_consent_age') }}</label><input class="input" type="number" id="guardian_consent_age" name="guardian_consent_age" value="{{ $policy('guardian_consent_age') }}" required><p class="hint">{{ __('admin.guardian_consent_age_hint') }}</p></div>
            <label class="flex items-center gap-2 self-end pb-3"><input type="hidden" name="guardian_consent_required" value="0"><input type="checkbox" name="guardian_consent_required" value="1" class="h-5 w-5" @checked($policy('guardian_consent_required'))> {{ __('admin.guardian_consent') }}</label>
            <div class="grid grid-cols-[1fr_auto] items-end gap-3">
                <div class="field"><label class="label" for="max_imports_on_court">{{ __('admin.max_imports_on_court') }}</label><input class="input" type="number" id="max_imports_on_court" name="max_imports_on_court" value="{{ $policy('max_imports_on_court') }}"></div>
                <label class="flex items-center gap-2 pb-3"><input type="hidden" name="enforce_max_imports_on_court" value="0"><input type="checkbox" name="enforce_max_imports_on_court" value="1" class="h-5 w-5" @checked($policy('enforce_max_imports_on_court'))> {{ __('admin.enforce') }}</label>
            </div>
            <label class="flex items-center gap-2 md:col-span-3"><input type="hidden" name="player_email_verification" value="0"><input type="checkbox" name="player_email_verification" value="1" class="h-5 w-5" @checked($t->player_email_verification)> {{ __('admin.player_email_verification') }}</label>
        </section>

        <section class="card card-pad grid gap-4 md:grid-cols-2" aria-labelledby="s-contact">
            <h2 id="s-contact" class="text-2xl font-bold md:col-span-2">{{ __('admin.section_contact') }}</h2>
            <p class="hint md:col-span-2">{{ __('admin.contact_intro') }}</p>
            @foreach (['organiser_name' => 'text', 'contact_email' => 'email', 'contact_phone' => 'tel', 'contact_whatsapp' => 'tel'] as $k => $type)
                <div class="field"><label class="label" for="{{ $k }}">{{ __('admin.f_'.$k) }}</label><input class="input" type="{{ $type }}" id="{{ $k }}" name="{{ $k }}" value="{{ $policy($k) }}"><x-error :for="$k" /></div>
            @endforeach
            <div class="field md:col-span-2"><label class="label" for="contact_address">{{ __('admin.f_contact_address') }}</label><textarea class="textarea" id="contact_address" name="contact_address" rows="2">{{ $policy('contact_address') }}</textarea></div>
            <div class="field md:col-span-2"><label class="label" for="bank_details">{{ __('admin.f_bank_details') }}</label><textarea class="textarea" id="bank_details" name="bank_details" rows="3">{{ $policy('bank_details') }}</textarea><p class="hint">{{ __('admin.bank_details_hint') }}</p></div>
        </section>

        <section class="card card-pad grid gap-4 md:grid-cols-3" aria-labelledby="s-comp">
            <h2 id="s-comp" class="text-2xl font-bold md:col-span-3">{{ __('admin.section_competition') }}</h2>
            @foreach (['points_win', 'points_draw', 'points_loss', 'match_duration_minutes', 'match_interval_minutes', 'min_rest_minutes', 'walkover_goals', 'match_squad_max'] as $k)
                <div class="field"><label class="label" for="{{ $k }}">{{ __('admin.f_'.$k) }}</label><input class="input" type="number" id="{{ $k }}" name="{{ $k }}" value="{{ $policy($k) }}" required><x-error :for="$k" /></div>
            @endforeach
            <div class="field"><label class="label" for="matchday_first_kickoff">{{ __('admin.f_matchday_first_kickoff') }}</label><input class="input" type="time" id="matchday_first_kickoff" name="matchday_first_kickoff" value="{{ $policy('matchday_first_kickoff') }}" required></div>
            <label class="flex items-center gap-2 md:col-span-3"><input type="hidden" name="knockout_penalties" value="0"><input type="checkbox" name="knockout_penalties" value="1" class="h-5 w-5" @checked($policy('knockout_penalties'))> {{ __('admin.f_knockout_penalties') }}</label>
            <fieldset class="md:col-span-3"><legend class="label mb-2">{{ __('admin.tie_breakers') }}</legend>
                <div class="grid gap-2 sm:grid-cols-3">
                    @php $tb = $policy('tie_breakers') ?? []; @endphp
                    @for ($i = 0; $i < count(\App\Support\PolicyDefaults::TIE_BREAKERS); $i++)
                        <label class="flex items-center gap-2 text-sm"><span class="w-6 font-bold">{{ $i + 1 }}.</span>
                            <select class="select" name="tie_breakers[]" aria-label="{{ __('admin.tie_breaker_n', ['n' => $i + 1]) }}">
                                @foreach (\App\Support\PolicyDefaults::TIE_BREAKERS as $opt)<option value="{{ $opt }}" @selected(($tb[$i] ?? null) === $opt)>{{ __('admin.tb_'.$opt) }}</option>@endforeach
                            </select></label>
                    @endfor
                </div>
                <p class="hint mt-1">{{ __('admin.tie_breakers_hint') }}</p>
            </fieldset>
        </section>

        <section class="card card-pad grid gap-4 md:grid-cols-3" aria-labelledby="s-disc">
            <h2 id="s-disc" class="text-2xl font-bold md:col-span-3">{{ __('admin.section_discipline') }}</h2>
            @foreach (['red_card_suspension_matches', 'yellow_card_threshold', 'yellow_accumulation_suspension_matches'] as $k)
                <div class="field"><label class="label" for="{{ $k }}">{{ __('admin.f_'.$k) }}</label><input class="input" type="number" id="{{ $k }}" name="{{ $k }}" value="{{ $policy($k) }}" required></div>
            @endforeach
        </section>

        <section class="card card-pad grid gap-4 md:grid-cols-2" aria-labelledby="s-priv">
            <h2 id="s-priv" class="text-2xl font-bold md:col-span-2">{{ __('admin.section_privacy') }}</h2>
            <div class="field"><label class="label" for="card_expiry_hours_after_event">{{ __('admin.f_card_expiry_hours_after_event') }}</label><input class="input" type="number" id="card_expiry_hours_after_event" name="card_expiry_hours_after_event" value="{{ $policy('card_expiry_hours_after_event') }}" required></div>
            <div class="field"><label class="label" for="retention_days_after_event">{{ __('admin.f_retention_days_after_event') }}</label><input class="input" type="number" id="retention_days_after_event" name="retention_days_after_event" value="{{ $policy('retention_days_after_event') }}" required></div>
            <label class="flex items-center gap-2 md:col-span-2"><input type="hidden" name="public_player_names" value="0"><input type="checkbox" name="public_player_names" value="1" class="h-5 w-5" @checked($policy('public_player_names'))> {{ __('admin.f_public_player_names') }}</label>
            <div class="md:col-span-2"><label class="flex items-center gap-2"><input type="hidden" name="block_inspect" value="0"><input type="checkbox" name="block_inspect" value="1" class="h-5 w-5" @checked($policy('block_inspect'))> {{ __('admin.f_block_inspect') }}</label>
                <p class="hint">{{ __('admin.f_block_inspect_hint') }}</p></div>
        </section>

        <button class="btn btn-primary">{{ __('app.save_changes') }}</button>
    </form>
</x-layouts.portal>
