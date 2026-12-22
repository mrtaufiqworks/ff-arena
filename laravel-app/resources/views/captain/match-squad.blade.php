<x-layouts.portal :title="__('competition.match_squad')">
    <x-page-header :title="__('competition.match_squad')" :subtitle="$match->code.' · '.($match->home?->name).' vs '.($match->away?->name)" />
    <form method="POST" action="{{ route('captain.matches.squad.save', $match) }}" class="card card-pad space-y-4 max-w-3xl">@csrf
        <p class="hint">{{ __('competition.squad_rules', ['max' => $team->tournament->setting('match_squad_max'), 'min' => $team->tournament->min_matchday_attendance]) }}</p>
        @if ($team->tournament->setting('enforce_max_imports_on_court'))
            <div class="alert alert-warn">{{ __('competition.imports_on_court_rule', ['n' => $team->tournament->setting('max_imports_on_court')]) }}</div>
        @endif
        <fieldset class="flex gap-4"><legend class="label mb-1">{{ __('competition.kit') }}</legend>
            @foreach (['HOME', 'AWAY'] as $k)<label class="flex items-center gap-2"><input type="radio" name="kit" value="{{ $k }}" class="h-5 w-5" @checked($kit === $k)> {{ $k }}</label>@endforeach
        </fieldset>
        <ul class="divide-y divide-[var(--line)]">
            @foreach ($candidates as $c)
                @php $p = $c['player']; @endphp
                <li class="py-2"><label class="flex items-center gap-3 {{ $c['eligible'] ? '' : 'opacity-60' }}">
                    <input type="checkbox" name="players[]" value="{{ $p->id }}" class="h-5 w-5" @checked(in_array($p->id, $selected)) @disabled(! $c['eligible'])>
                    <span class="w-10 font-bold">#{{ $kit === 'AWAY' ? $p->away_effective : $p->home_jersey }}</span>
                    <span class="flex-1 min-w-0">{{ $names[$p->id] ?? $p->code }} <span class="subtle text-xs">· {{ __('status.'.$p->category->value) }}</span>
                        @if ($c['reason'])<span class="block text-xs text-[var(--bad)]">{{ $c['reason'] }}</span>@endif</span>
                </label></li>
            @endforeach
        </ul>
        <x-error for="general" />
        <button class="btn btn-primary">{{ __('app.save') }}</button>
    </form>
</x-layouts.portal>
