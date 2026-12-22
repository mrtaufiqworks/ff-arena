<x-layouts.portal :title="__('discipline.title')">
    <x-page-header :title="__('discipline.title')" />
    <div class="grid gap-6 lg:grid-cols-2 mb-6">
        <section class="card card-pad space-y-3">
            <h2 class="text-xl font-bold">{{ __('discipline.record') }}</h2>
            <form method="POST" action="{{ route('admin.discipline.store') }}" class="grid gap-2 sm:grid-cols-2">@csrf
                <select class="select sm:col-span-2" name="player_id" required aria-label="{{ __('nav.players') }}"><option value="">{{ __('app.select') }}</option>@foreach ($players as $p)<option value="{{ $p->id }}">{{ $p->code }} · {{ $p->team->name }} · #{{ $p->home_jersey }}</option>@endforeach</select>
                <select class="select" name="type" aria-label="{{ __('admin.type') }}">@foreach (['WARNING', 'YELLOW', 'RED', 'SUSPENSION', 'DISQUALIFICATION'] as $ty)<option value="{{ $ty }}">{{ __('discipline.type_'.$ty) }}</option>@endforeach</select>
                <input class="input" type="number" name="matches" min="0" max="20" value="0" aria-label="{{ __('discipline.matches') }}" placeholder="{{ __('discipline.matches') }}">
                <select class="select sm:col-span-2" name="match_id" aria-label="{{ __('competition.matches') }}"><option value="">{{ __('discipline.no_match') }}</option>@foreach ($matches as $m)<option value="{{ $m->id }}">{{ $m->code }} · {{ $m->home?->name }} vs {{ $m->away?->name }}</option>@endforeach</select>
                <textarea class="textarea sm:col-span-2" name="notes" rows="2" required minlength="5" placeholder="{{ __('discipline.notes') }}" aria-label="{{ __('discipline.notes') }}"></textarea>
                <button class="btn btn-primary sm:col-span-2">{{ __('app.save') }}</button>
            </form>
        </section>
        <section class="card card-pad">
            <h2 class="text-xl font-bold mb-2">{{ __('discipline.currently_suspended') }}</h2>
            <ul class="divide-y divide-[var(--line)] text-sm">
                @forelse ($suspended as $s)
                    <li class="py-2 flex flex-wrap justify-between gap-2"><span>{{ $s['player']->code }} · {{ $s['player']->team->name }} — {{ $s['player']->status->value === 'SUSPENDED' ? __('status.SUSPENDED') : __('discipline.remaining', ['n' => $s['remaining']]) }}</span>
                        @if ($s['player']->status->value === 'SUSPENDED')
                            <form method="POST" action="{{ route('admin.discipline.reinstate', $s['player']) }}" class="flex gap-1">@csrf<input class="input !min-h-9" name="reason" required minlength="5" placeholder="{{ __('admin.reason') }}" aria-label="{{ __('admin.reason') }}"><button class="btn btn-ghost btn-sm">{{ __('discipline.reinstate') }}</button></form>
                        @endif</li>
                @empty
                    <li class="py-2 muted">{{ __('app.none_yet') }}</li>
                @endforelse
            </ul>
            <details class="mt-3"><summary class="cursor-pointer text-sm font-semibold">{{ __('discipline.suspend_player') }}</summary>
                <p class="hint mt-2">{{ __('discipline.suspend_hint') }}</p>
                <ul class="mt-2 grid gap-2 text-sm">
                    @foreach ($players->where('status', \App\Enums\PlayerStatus::APPROVED) as $p)
                        <li><form method="POST" action="{{ route('admin.discipline.suspend', $p) }}" class="flex gap-1 items-center">@csrf<span class="flex-1">{{ $p->code }} · {{ $p->team->name }}</span>
                            <input class="input !min-h-9 !w-40" name="reason" required minlength="5" placeholder="{{ __('admin.reason') }}" aria-label="{{ __('admin.reason') }}"><button class="btn btn-danger btn-sm">{{ __('discipline.suspend') }}</button></form></li>
                    @endforeach
                </ul></details>
        </section>
    </div>
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>{{ __('admin.time') }}</th><th>{{ __('player.id') }}</th><th>{{ __('nav.teams') }}</th><th>{{ __('admin.type') }}</th><th>{{ __('discipline.matches') }}</th><th>{{ __('discipline.source') }}</th><th>{{ __('discipline.notes') }}</th><th></th></tr></thead>
            <tbody>
            @forelse ($records as $r)
                <tr class="{{ $r->is_active ? '' : 'opacity-60' }}"><td class="text-xs whitespace-nowrap">{{ $r->created_at->timezone(config('ffarena.display_timezone'))->format('d M H:i') }}</td>
                    <td>{{ $r->player->code }}</td><td>{{ $r->player->team->name }}</td><td>{{ __('discipline.type_'.$r->type) }}</td><td>{{ $r->matches_suspended }}</td>
                    <td>{{ $r->source }}{{ $r->match ? ' · '.$r->match->code : '' }}</td><td class="text-xs">{{ $r->notes }}</td>
                    <td>@if ($r->is_active)<form method="POST" action="{{ route('admin.discipline.lift', $r) }}" class="flex gap-1">@csrf<input class="input !min-h-9" name="reason" required minlength="5" placeholder="{{ __('admin.reason') }}" aria-label="{{ __('admin.reason') }}"><button class="btn btn-ghost btn-sm">{{ __('discipline.lift') }}</button></form>@endif</td></tr>
            @empty
                <tr><td colspan="8" class="muted">{{ __('app.none_yet') }}</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $records->links() }}</div>
</x-layouts.portal>
