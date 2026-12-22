<x-layouts.portal :title="__('competition.matches')">
    <x-page-header :title="__('competition.matches')" />
    <ul class="grid gap-2">
        @forelse ($matches as $m)
            <li><a href="{{ route('marshal.match', $m) }}" class="card card-pad flex flex-wrap items-center justify-between gap-2 no-underline hover:border-[var(--ink)]">
                <span class="min-w-0"><span class="subtle text-xs block">{{ $m->code }} · {{ __('competition.stage_'.$m->stage) }} · {{ $m->court?->name }} · {{ $m->scheduled_at?->timezone(config('ffarena.display_timezone'))->format('d M H:i') }}</span>
                    <span class="font-semibold">{{ $m->home?->name ?? __('public.tbd') }} {{ $m->home_score !== null ? $m->home_score.' – '.$m->away_score : 'vs' }} {{ $m->away?->name ?? __('public.tbd') }}</span></span>
                <x-status :value="$m->status" /></a></li>
        @empty
            <li class="card card-pad muted">{{ __('competition.no_matches_yet') }}</li>
        @endforelse
    </ul>
</x-layouts.portal>
