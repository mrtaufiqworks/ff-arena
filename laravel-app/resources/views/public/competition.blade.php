@php $tz = $t?->timezone ?? config('ffarena.display_timezone'); @endphp
<x-layouts.public :title="__('nav.'.$section)">
    <section class="container-ff py-10">
        <h1 class="text-5xl font-extrabold mb-6">{{ __('nav.'.$section) }}</h1>

        @if ($section === 'groups')
            @if ($groups->isEmpty())
                <p class="card card-pad muted">{{ __('public.not_published', ['what' => mb_strtolower(__('nav.groups'))]) }}</p>
            @else
                <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    @foreach ($groups as $g)
                        <div class="card overflow-hidden"><x-band /><div class="card-pad"><h2 class="text-2xl font-bold mb-2">{{ $g->name }}</h2>
                            <ul class="space-y-2">@foreach ($g->teams as $team)<li class="flex items-center gap-2">@if ($team->logoUrl())<img src="{{ $team->logoUrl() }}" alt="" class="h-8 w-8 rounded bg-white object-contain" loading="lazy">@endif<span class="font-semibold">{{ $team->name }}</span></li>@endforeach</ul></div></div>
                    @endforeach
                </div>
            @endif

        @elseif ($section === 'standings')
            @if ($groups->isEmpty() || $groups->every(fn ($g) => $g->standings->isEmpty()))
                <p class="card card-pad muted">{{ __('public.not_published', ['what' => mb_strtolower(__('nav.standings'))]) }}</p>
            @else
                <div class="grid gap-6 lg:grid-cols-2">
                    @foreach ($groups as $g)
                        <div class="min-w-0"><h2 class="text-2xl font-bold mb-2">{{ $g->name }}</h2>
                            <div class="table-wrap"><table class="table">
                                <caption class="sr-only">{{ __('nav.standings') }} {{ $g->name }}</caption>
                                <thead><tr><th scope="col">#</th><th scope="col">{{ __('nav.teams') }}</th><th scope="col" title="{{ __('public.played') }}">P</th><th scope="col">W</th><th scope="col">D</th><th scope="col">L</th><th scope="col">GF</th><th scope="col">GA</th><th scope="col">GD</th><th scope="col">Pts</th></tr></thead>
                                <tbody>@foreach ($g->standings as $s)
                                    <tr class="{{ $s->position <= $g->qualifiers ? 'font-semibold' : '' }}"><td>{{ $s->position }}@if ($s->position <= $g->qualifiers)<span class="sr-only"> ({{ __('public.qualifies') }})</span>@endif</td><td>{{ $s->team->name }}</td>
                                        <td>{{ $s->played }}</td><td>{{ $s->won }}</td><td>{{ $s->drawn }}</td><td>{{ $s->lost }}</td><td>{{ $s->goals_for }}</td><td>{{ $s->goals_against }}</td><td>{{ $s->goal_difference }}</td><td class="font-bold">{{ $s->points }}</td></tr>
                                @endforeach</tbody></table></div>
                            <p class="hint mt-1">{{ __('public.top_qualify', ['n' => $g->qualifiers]) }}</p></div>
                    @endforeach
                </div>
            @endif

        @else
            @if ($matches->isEmpty())
                <p class="card card-pad muted">{{ __('public.not_published', ['what' => mb_strtolower(__('nav.'.$section))]) }}</p>
            @else
                <ul class="grid gap-3">
                    @foreach ($matches as $m)
                        <li class="card card-pad grid gap-2 sm:grid-cols-[150px_1fr_auto] sm:items-center">
                            <span class="text-sm subtle">{{ $m->scheduled_at?->timezone($tz)->format('d M, H:i') ?? __('public.tbd') }}<br>{{ $m->court?->name }} · {{ $m->group?->name ?? __('competition.stage_'.$m->stage) }}</span>
                            <span class="display text-xl font-bold break-words">{{ $m->home?->name ?? __('public.tbd') }}
                                <span class="mx-2 inline-block min-w-16 text-center">{{ $m->isDone() ? $m->home_score.' – '.$m->away_score : 'vs' }}</span>{{ $m->away?->name ?? __('public.tbd') }}</span>
                            <span class="text-sm">@if ($m->home_penalties !== null && $m->isDone())({{ __('competition.penalties') }} {{ $m->home_penalties }}–{{ $m->away_penalties }})@endif @if ($m->status === 'WALKOVER')<span class="badge badge-warn">{{ __('competition.walkover') }}</span>@endif</span>
                        </li>
                    @endforeach
                </ul>
            @endif
        @endif
    </section>
</x-layouts.public>
