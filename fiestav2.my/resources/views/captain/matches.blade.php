<x-layouts.portal :title="__('nav.fixtures')">
    <x-page-header :title="__('competition.my_matches')" :subtitle="$team->name" />
    @if ($matches->isEmpty())
        <p class="card card-pad muted">{{ __('competition.no_matches_yet') }}</p>
    @else
        <ul class="grid gap-3">
            @foreach ($matches as $m)
                <li class="card card-pad flex flex-wrap items-center justify-between gap-3">
                    <div class="min-w-0">
                        <p class="subtle text-xs">{{ $m->code }} · {{ __('competition.stage_'.$m->stage) }} · {{ $m->court?->name ?? '—' }} · {{ $m->scheduled_at?->timezone(config('ffarena.display_timezone'))->format('d M H:i') ?? __('public.tbd') }}</p>
                        <p class="display text-xl font-bold">{{ $m->home?->name ?? __('public.tbd') }}
                            <span class="mx-2">{{ $m->isDone() ? $m->home_score.' – '.$m->away_score : 'vs' }}</span>{{ $m->away?->name ?? __('public.tbd') }}</p>
                    </div>
                    <div class="flex items-center gap-2"><x-status :value="$m->status" />
                        @if ($m->status === 'SCHEDULED' && $m->home_team_id && $m->away_team_id)<a class="btn btn-ghost btn-sm" href="{{ route('captain.matches.squad', $m) }}">{{ __('competition.match_squad') }}</a>@endif
                    </div>
                </li>
            @endforeach
        </ul>
    @endif
</x-layouts.portal>
