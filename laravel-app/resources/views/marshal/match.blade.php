@php $tz = config('ffarena.display_timezone'); $canApprove = auth()->user()->hasPermission('results.approve'); $ko = $match->stage !== 'GROUP'; @endphp
<x-layouts.portal :title="$match->code">
    <x-page-header :title="($match->home?->name ?? __('public.tbd')).' vs '.($match->away?->name ?? __('public.tbd'))"
                   :subtitle="$match->code.' · '.__('competition.stage_'.$match->stage).' · '.($match->court?->name ?? '—').' · '.($match->scheduled_at?->timezone($tz)->format('d M H:i') ?? '')">
        <x-slot:actions><x-status :value="$match->status" /></x-slot:actions>
    </x-page-header>
    @if ($tournament->setting('enforce_max_imports_on_court'))
        <div class="alert alert-warn mb-4">{{ __('competition.imports_on_court_rule', ['n' => $tournament->setting('max_imports_on_court')]) }}</div>
    @endif

    <div class="grid gap-6 lg:grid-cols-2">
        <section class="card card-pad space-y-3">
            <h2 class="text-2xl font-bold">{{ __('competition.score') }}</h2>
            <p class="display text-5xl font-extrabold text-center">{{ $match->home_score ?? '–' }} : {{ $match->away_score ?? '–' }}
                @if ($match->home_penalties !== null)<span class="block text-lg">({{ __('competition.penalties') }} {{ $match->home_penalties }}–{{ $match->away_penalties }})</span>@endif</p>
            <p class="text-center subtle text-sm">{{ __('competition.events_score', ['h' => $eventScore[0], 'a' => $eventScore[1]]) }}</p>

            @if (in_array($match->status, ['SCHEDULED', 'LIVE', 'SUBMITTED']) && $match->home_team_id && $match->away_team_id)
                <form method="POST" action="{{ route('marshal.match.result', $match) }}" class="grid grid-cols-2 gap-3">@csrf
                    <div class="field"><label class="label" for="hs">{{ $match->home->name }}</label><input class="input text-center text-2xl" id="hs" name="home_score" type="number" min="0" max="99" required value="{{ old('home_score', $match->home_score ?? $eventScore[0]) }}"></div>
                    <div class="field"><label class="label" for="as">{{ $match->away->name }}</label><input class="input text-center text-2xl" id="as" name="away_score" type="number" min="0" max="99" required value="{{ old('away_score', $match->away_score ?? $eventScore[1]) }}"></div>
                    @if ($ko)
                        <div class="field"><label class="label" for="hp">{{ __('competition.penalties') }}</label><input class="input" id="hp" name="home_penalties" type="number" min="0" max="99" value="{{ $match->home_penalties }}"></div>
                        <div class="field"><label class="label" for="ap">{{ __('competition.penalties') }}</label><input class="input" id="ap" name="away_penalties" type="number" min="0" max="99" value="{{ $match->away_penalties }}"></div>
                    @endif
                    <button class="btn btn-primary col-span-2">{{ __('competition.submit_result') }}</button>
                </form>
            @endif
            @if ($canApprove && $match->status === 'SUBMITTED')
                <form method="POST" action="{{ route('admin.matches.approve', $match) }}" data-confirm="{{ __('competition.confirm_approve') }}">@csrf<button class="btn btn-ok w-full">{{ __('competition.approve_publish') }}</button></form>
            @endif
            @if ($canApprove && ! $match->isDone() && $match->home_team_id && $match->away_team_id)
                <details><summary class="cursor-pointer text-sm font-semibold">{{ __('competition.walkover') }}</summary>
                    <form method="POST" action="{{ route('admin.matches.walkover', $match) }}" class="mt-2 grid gap-2" data-confirm="{{ __('competition.confirm_walkover') }}">@csrf
                        <select class="select" name="winner_id" aria-label="{{ __('competition.winner') }}"><option value="{{ $match->home_team_id }}">{{ $match->home->name }}</option><option value="{{ $match->away_team_id }}">{{ $match->away->name }}</option></select>
                        <input class="input" name="reason" required minlength="5" placeholder="{{ __('admin.reason') }}" aria-label="{{ __('admin.reason') }}">
                        <button class="btn btn-danger">{{ __('competition.record_walkover') }}</button></form></details>
            @endif
            @if ($canApprove && $match->isDone())
                <details><summary class="cursor-pointer text-sm font-semibold">{{ __('competition.correct_result') }}</summary>
                    <form method="POST" action="{{ route('admin.matches.correct', $match) }}" class="mt-2 grid grid-cols-2 gap-2" data-confirm="{{ __('competition.confirm_correct') }}">@csrf
                        <input class="input" name="home_score" type="number" min="0" max="99" value="{{ $match->home_score }}" aria-label="{{ $match->home?->name }}" required>
                        <input class="input" name="away_score" type="number" min="0" max="99" value="{{ $match->away_score }}" aria-label="{{ $match->away?->name }}" required>
                        @if ($ko)
                            <input class="input" name="home_penalties" type="number" min="0" max="99" value="{{ $match->home_penalties }}" aria-label="{{ __('competition.penalties') }}">
                            <input class="input" name="away_penalties" type="number" min="0" max="99" value="{{ $match->away_penalties }}" aria-label="{{ __('competition.penalties') }}">
                        @endif
                        <input class="input col-span-2" name="reason" required minlength="5" placeholder="{{ __('admin.reason') }}" aria-label="{{ __('admin.reason') }}">
                        <button class="btn btn-danger col-span-2">{{ __('competition.save_correction') }}</button></form></details>
            @endif
        </section>

        <section class="card card-pad space-y-3">
            <h2 class="text-2xl font-bold">{{ __('competition.events') }}</h2>
            @if (! $match->isDone() && $match->home_team_id && $match->away_team_id)
                <form method="POST" action="{{ route('marshal.match.event', $match) }}" class="grid gap-2 sm:grid-cols-2">@csrf
                    <select class="select" name="type" aria-label="{{ __('competition.event_type') }}">@foreach (\App\Models\MatchEvent::TYPES as $ty)<option value="{{ $ty }}">{{ __('competition.ev_'.$ty) }}</option>@endforeach</select>
                    <input class="input" name="minute" type="number" min="0" max="200" placeholder="{{ __('competition.minute') }}" aria-label="{{ __('competition.minute') }}">
                    <select class="select" name="team_id" data-event-team aria-label="{{ __('nav.teams') }}"><option value="{{ $match->home_team_id }}">{{ $match->home->name }}</option><option value="{{ $match->away_team_id }}">{{ $match->away->name }}</option></select>
                    <select class="select" name="player_id" aria-label="{{ __('nav.players') }}"><option value="">{{ __('competition.no_player') }}</option>
                        @foreach ($squads as $teamId => $rows)@foreach ($rows as $r)<option value="{{ $r->player_id }}" data-team="{{ $teamId }}">#{{ $r->kit === 'AWAY' ? $r->player->away_effective : $r->player->home_jersey }} {{ $names[$r->player_id] ?? $r->player->code }} ({{ $teamId === $match->home_team_id ? $match->home->name : $match->away->name }})</option>@endforeach @endforeach
                    </select>
                    <button class="btn btn-primary sm:col-span-2">{{ __('competition.add_event') }}</button>
                </form>
                @if ($squads->isEmpty())<p class="hint">{{ __('competition.no_squads_yet') }}</p>@endif
            @endif
            <ul class="divide-y divide-[var(--line)]">
                @forelse ($match->events as $e)
                    <li class="py-2 flex items-center justify-between gap-2 text-sm">
                        <span>{{ $e->minute !== null ? $e->minute."'" : '' }} <strong>{{ __('competition.ev_'.$e->type) }}</strong> · {{ $e->team_id === $match->home_team_id ? $match->home?->name : $match->away?->name }}@if ($e->player_id) · {{ $names[$e->player_id] ?? $e->player?->code }}@endif</span>
                        @unless ($match->isDone())<form method="POST" action="{{ route('marshal.match.event.void', $e) }}">@csrf<button class="btn btn-ghost btn-sm">{{ __('competition.void') }}</button></form>@endunless
                    </li>
                @empty
                    <li class="py-2 muted text-sm">{{ __('app.none_yet') }}</li>
                @endforelse
            </ul>
        </section>
    </div>

    @if ($match->history->isNotEmpty())
        <section class="card card-pad mt-6"><h2 class="text-xl font-bold mb-2">{{ __('competition.result_history') }}</h2>
            <ul class="text-sm space-y-1">@foreach ($match->history as $h)<li>{{ $h->created_at->timezone($tz)->format('d M H:i') }} — {{ $h->reason }}: {{ $h->before['home'] ?? '–' }}–{{ $h->before['away'] ?? '–' }} → {{ $h->after['home'] ?? '–' }}–{{ $h->after['away'] ?? '–' }}</li>@endforeach</ul>
        </section>
    @endif
</x-layouts.portal>
