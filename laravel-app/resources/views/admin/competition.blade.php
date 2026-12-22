@php $tz = $t->timezone; $hasGroupFixtures = $matches->where('stage', 'GROUP')->isNotEmpty(); @endphp
<x-layouts.portal :title="__('competition.title')">
    <x-page-header :title="__('competition.title')" :subtitle="__('competition.intro')" />

    <div class="grid gap-6 xl:grid-cols-3 mb-6">
        <section class="card card-pad space-y-3" aria-labelledby="c-courts">
            <h2 id="c-courts" class="text-xl font-bold">{{ __('competition.courts') }}</h2>
            <ul class="flex flex-wrap gap-2">
                @forelse ($courts as $c)
                    <li><form method="POST" action="{{ route('admin.competition.courts.toggle', $c) }}">@csrf<button class="badge {{ $c->is_active ? 'badge-ok' : 'badge-neutral' }} cursor-pointer" title="{{ $c->is_active ? __('app.deactivate') : __('app.activate') }}">{{ $c->name }}</button></form></li>
                @empty
                    <li class="muted text-sm">{{ __('competition.no_courts') }}</li>
                @endforelse
            </ul>
            <form method="POST" action="{{ route('admin.competition.courts.store') }}" class="flex gap-2">@csrf
                <input class="input" name="name" required maxlength="40" placeholder="{{ __('competition.court_name') }}" aria-label="{{ __('competition.court_name') }}"><button class="btn btn-primary">{{ __('app.save') }}</button></form>
        </section>

        <section class="card card-pad space-y-3" aria-labelledby="c-groups">
            <h2 id="c-groups" class="text-xl font-bold">{{ __('competition.groups') }}</h2>
            <p class="text-sm muted">{{ __('competition.eligible_teams', ['n' => $eligible->count()]) }}</p>
            @unless ($hasGroupFixtures)
                <form method="POST" action="{{ route('admin.competition.groups.create') }}" class="grid grid-cols-[1fr_1fr_auto] gap-2 items-end" data-confirm="{{ __('competition.confirm_recreate_groups') }}">@csrf
                    <div class="field"><label class="label" for="gcount">{{ __('competition.group_count') }}</label><input class="input" id="gcount" type="number" name="count" min="1" max="26" value="{{ max(1, $groups->count() ?: 8) }}" required></div>
                    <div class="field"><label class="label" for="gq">{{ __('competition.qualifiers') }}</label><input class="input" id="gq" type="number" name="qualifiers" min="1" max="8" value="{{ $groups->first()->qualifiers ?? 2 }}" required></div>
                    <button class="btn btn-ghost">{{ __('competition.create_groups') }}</button></form>
                @if ($groups->isNotEmpty())
                    <form method="POST" action="{{ route('admin.competition.draw.random') }}" data-confirm="{{ __('competition.confirm_random_draw') }}">@csrf<button class="btn btn-primary w-full">{{ __('competition.random_draw') }}</button></form>
                @endif
            @else
                <p class="hint">{{ __('competition.groups_locked_by_fixtures') }}</p>
            @endunless
            <form method="POST" action="{{ route('admin.competition.groups.publish') }}">@csrf<input type="hidden" name="publish" value="{{ $groups->first()?->is_published ? 0 : 1 }}">
                <button class="btn btn-ghost w-full" @disabled($groups->isEmpty())>{{ $groups->first()?->is_published ? __('competition.unpublish_groups') : __('competition.publish_groups') }}</button></form>
        </section>

        <section class="card card-pad space-y-3" aria-labelledby="c-fx">
            <h2 id="c-fx" class="text-xl font-bold">{{ __('competition.fixtures') }}</h2>
            <p class="hint">{{ __('competition.fixtures_hint', ['d' => $t->setting('match_duration_minutes'), 'i' => $t->setting('match_interval_minutes'), 'r' => $t->setting('min_rest_minutes'), 'k' => $t->setting('matchday_first_kickoff')]) }}</p>
            @unless ($hasGroupFixtures)
                <form method="POST" action="{{ route('admin.competition.fixtures.generate') }}">@csrf<button class="btn btn-primary w-full" @disabled($groups->isEmpty() || $courts->isEmpty())>{{ __('competition.generate_fixtures') }}</button></form>
            @else
                <form method="POST" action="{{ route('admin.competition.fixtures.clear') }}" data-confirm="{{ __('competition.confirm_clear') }}">@csrf<input type="hidden" name="stage" value="GROUP"><button class="btn btn-danger w-full">{{ __('competition.clear_group_fixtures') }}</button></form>
            @endunless
            <form method="POST" action="{{ route('admin.competition.fixtures.publish') }}">@csrf<input type="hidden" name="publish" value="{{ $matches->first()?->is_published ? 0 : 1 }}">
                <button class="btn btn-ghost w-full" @disabled($matches->isEmpty())>{{ $matches->first()?->is_published ? __('competition.unpublish_fixtures') : __('competition.publish_fixtures') }}</button></form>
            <form method="POST" action="{{ route('admin.competition.knockout') }}" class="grid grid-cols-[1fr_auto] gap-2 items-end">@csrf
                <div class="field"><label class="label" for="ko">{{ __('competition.knockout_from_groups') }}</label>
                    <select class="select" id="ko" name="stage">@foreach (['R32', 'R16', 'QF', 'SF', 'FINAL'] as $s)<option value="{{ $s }}" @selected($s === 'R16')>{{ __('competition.stage_'.$s) }}</option>@endforeach</select></div>
                <button class="btn btn-ghost">{{ __('competition.generate') }}</button>
                <label class="flex items-center gap-2 text-sm col-span-2"><input type="checkbox" name="third_place" value="1" class="h-5 w-5"> {{ __('competition.third_place') }}</label>
            </form>
            <form method="POST" action="{{ route('admin.competition.knockout.next') }}" class="grid grid-cols-[1fr_auto] gap-2 items-end">@csrf
                <div class="field"><label class="label" for="from">{{ __('competition.next_round_from') }}</label>
                    <select class="select" id="from" name="from">@foreach (['R32', 'R16', 'QF', 'SF'] as $s)<option value="{{ $s }}">{{ __('competition.stage_'.$s) }}</option>@endforeach</select></div>
                <button class="btn btn-ghost">{{ __('competition.generate') }}</button></form>
            <form method="POST" action="{{ route('admin.competition.recalc') }}">@csrf<button class="btn btn-ghost w-full">{{ __('competition.recalculate') }}</button></form>
        </section>
    </div>

    @if ($groups->isNotEmpty())
        <section class="mb-6">
            <h2 class="text-2xl font-bold mb-3">{{ __('competition.draw') }}</h2>
            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4 mb-4">
                @foreach ($groups as $g)
                    <div class="card card-pad">
                        <h3 class="text-lg font-bold mb-2">{{ $g->name }} <span class="subtle text-xs">({{ __('competition.top_n', ['n' => $g->qualifiers]) }})</span></h3>
                        @if ($g->standings->isNotEmpty())
                            <table class="w-full text-sm"><thead><tr class="subtle text-xs"><th class="text-left">#</th><th class="text-left">{{ __('nav.teams') }}</th><th>P</th><th>GD</th><th>Pts</th></tr></thead><tbody>
                                @foreach ($g->standings as $s)<tr><td>{{ $s->position }}</td><td>{{ $s->team->name }}</td><td class="text-center">{{ $s->played }}</td><td class="text-center">{{ $s->goal_difference }}</td><td class="text-center font-bold">{{ $s->points }}</td></tr>@endforeach
                            </tbody></table>
                        @else
                            <ol class="text-sm list-decimal pl-5">@forelse ($g->teams as $tm)<li>{{ $tm->name }}</li>@empty<li class="muted list-none -ml-5">{{ __('competition.empty_group') }}</li>@endforelse</ol>
                        @endif
                    </div>
                @endforeach
            </div>
            @unless ($hasGroupFixtures)
                <details class="card card-pad"><summary class="cursor-pointer font-semibold">{{ __('competition.manual_draw') }}</summary>
                    <form method="POST" action="{{ route('admin.competition.draw.manual') }}" class="mt-3 grid gap-2 sm:grid-cols-2 lg:grid-cols-3">@csrf
                        @foreach ($eligible as $tm)
                            <label class="flex items-center gap-2 text-sm"><span class="flex-1 min-w-0 truncate">{{ $tm->name }}</span>
                                <select class="select !w-36" name="assign[{{ $tm->id }}]" aria-label="{{ $tm->name }}"><option value="">—</option>@foreach ($groups as $g)<option value="{{ $g->id }}" @selected(($assigned[$tm->id] ?? null) == $g->id)>{{ $g->name }}</option>@endforeach</select></label>
                        @endforeach
                        <div class="sm:col-span-2 lg:col-span-3"><button class="btn btn-primary">{{ __('competition.save_draw') }}</button></div>
                    </form></details>
            @endunless
        </section>
    @endif

    <section>
        <h2 class="text-2xl font-bold mb-3">{{ __('competition.matches') }}</h2>
        @if (session('conflicts'))
            <div class="alert alert-warn mb-3"><strong>{{ __('competition.conflicts_found') }}</strong><ul class="list-disc pl-5 text-sm">@foreach (session('conflicts') as $c)<li>{{ $c }}</li>@endforeach</ul><p class="text-sm mt-1">{{ __('competition.force_hint') }}</p></div>
        @endif
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>{{ __('admin.code') }}</th><th>{{ __('competition.stage') }}</th><th>{{ __('competition.fixture') }}</th><th>{{ __('competition.score') }}</th><th>{{ __('fields.status') }}</th><th>{{ __('competition.schedule') }}</th></tr></thead>
                <tbody>
                @forelse ($matches as $m)
                    <tr>
                        <td><a class="underline font-semibold" href="{{ route('marshal.match', $m) }}">{{ $m->code }}</a></td>
                        <td class="text-xs">{{ __('competition.stage_'.$m->stage) }}{{ $m->group ? ' · '.$m->group->name : '' }}</td>
                        <td>{{ $m->home?->name ?? __('public.tbd') }} vs {{ $m->away?->name ?? __('public.tbd') }}</td>
                        <td class="whitespace-nowrap">{{ $m->home_score !== null ? $m->home_score.'–'.$m->away_score : '—' }}</td>
                        <td><x-status :value="$m->status" />@if ($m->is_published)<span class="badge badge-info ml-1">{{ __('competition.published') }}</span>@endif</td>
                        <td>
                            @unless ($m->isDone())
                                <form method="POST" action="{{ route('admin.competition.reschedule', $m) }}" class="flex flex-wrap gap-1 items-center">@csrf
                                    <input class="input !w-48" type="datetime-local" name="scheduled_at" value="{{ $m->scheduled_at?->timezone($tz)->format('Y-m-d\TH:i') }}" required aria-label="{{ __('competition.kickoff') }}">
                                    <select class="select !w-28" name="court_id" aria-label="{{ __('competition.court') }}"><option value="">—</option>@foreach ($courts as $c)<option value="{{ $c->id }}" @selected($m->court_id === $c->id)>{{ $c->name }}</option>@endforeach</select>
                                    @if (session('conflict_match') === $m->id)<label class="text-xs flex items-center gap-1"><input type="checkbox" name="force" value="1"> {{ __('competition.force') }}</label>@endif
                                    <button class="btn btn-ghost btn-sm">{{ __('app.save') }}</button></form>
                            @else
                                <span class="text-sm">{{ $m->scheduled_at?->timezone($tz)->format('d M H:i') }} · {{ $m->court?->name }}</span>
                            @endunless
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="muted">{{ __('competition.no_matches_yet') }}</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </section>
</x-layouts.portal>
