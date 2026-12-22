@php $tz = $tournament->timezone; @endphp
<x-layouts.portal :title="__('checkin.admin_title')">
    <x-page-header :title="__('checkin.admin_title')">
        <x-slot:actions><a class="btn btn-ghost" href="{{ route('admin.checkin.emergency') }}">{{ __('checkin.emergency_list') }}</a><a class="btn btn-primary" href="{{ route('marshal.scanner') }}">{{ __('checkin.open_scanner') }}</a></x-slot:actions>
    </x-page-header>
    <div class="grid gap-6 lg:grid-cols-2 mb-6">
        <section class="card card-pad space-y-3">
            <h2 class="text-xl font-bold">{{ __('checkin.sessions') }}</h2>
            <ul class="divide-y divide-[var(--line)] text-sm">
                @forelse ($sessions as $s)
                    <li class="py-2 flex justify-between items-center gap-2"><span><strong>{{ $s->name }}</strong> · {{ $s->opens_at->timezone($tz)->format('d M H:i') }}–{{ $s->closes_at->timezone($tz)->format('H:i') }}
                        <span class="badge {{ $s->isOpen() ? 'badge-ok' : 'badge-neutral' }}">{{ $s->isOpen() ? __('app.open') : ($s->is_active ? __('app.closed') : __('app.inactive')) }}</span></span>
                        <form method="POST" action="{{ route('admin.checkin.sessions.toggle', $s) }}">@csrf<button class="btn btn-ghost btn-sm">{{ $s->is_active ? __('app.deactivate') : __('app.activate') }}</button></form></li>
                @empty
                    <li class="py-2 muted">{{ __('checkin.no_sessions') }}</li>
                @endforelse
            </ul>
            <form method="POST" action="{{ route('admin.checkin.sessions.store') }}" class="grid gap-2 sm:grid-cols-3">@csrf
                <input class="input sm:col-span-3" name="name" required maxlength="80" placeholder="{{ __('checkin.session_name') }}" aria-label="{{ __('checkin.session_name') }}">
                <input class="input" type="datetime-local" name="opens_at" required aria-label="{{ __('admin.opens') }}" value="{{ $tournament->tournament_date->format('Y-m-d') }}T06:30">
                <input class="input" type="datetime-local" name="closes_at" required aria-label="{{ __('admin.closes') }}" value="{{ $tournament->tournament_date->format('Y-m-d') }}T18:00">
                <button class="btn btn-primary">{{ __('checkin.add_session') }}</button>
            </form>
        </section>
        <section class="card card-pad space-y-3">
            <h2 class="text-xl font-bold">{{ __('checkin.manual_title') }}</h2>
            <p class="hint">{{ __('checkin.manual_intro') }}</p>
            <form method="POST" action="{{ route('admin.checkin.manual') }}" class="grid gap-2">@csrf
                <select class="select" name="player_id" required aria-label="{{ __('nav.players') }}"><option value="">{{ __('app.select') }}</option>@foreach ($eligible as $p)<option value="{{ $p->id }}">{{ $p->code }} · {{ $p->team->name }} · #{{ $p->home_jersey }}</option>@endforeach</select>
                <select class="select" name="method" aria-label="{{ __('checkin.method') }}"><option value="MANUAL">{{ __('checkin.method_MANUAL') }}</option><option value="EMERGENCY">{{ __('checkin.method_EMERGENCY') }}</option></select>
                <textarea class="textarea" name="justification" rows="2" required minlength="10" placeholder="{{ __('checkin.justification') }}" aria-label="{{ __('checkin.justification') }}"></textarea>
                <button class="btn btn-primary">{{ __('checkin.record_manual') }}</button>
            </form>
        </section>
    </div>
    <form method="GET" class="mb-3 flex flex-wrap gap-2" role="search">
        <select class="select max-w-xs" name="team" aria-label="{{ __('nav.teams') }}"><option value="">{{ __('app.all') }}</option>@foreach ($teams as $tm)<option value="{{ $tm->id }}" @selected(request('team') === $tm->id)>{{ $tm->name }}</option>@endforeach</select>
        <select class="select max-w-xs" name="status" aria-label="{{ __('fields.status') }}"><option value="">{{ __('app.all') }}</option><option value="CHECKED_IN" @selected(request('status') === 'CHECKED_IN')>{{ __('status.CHECKED_IN') }}</option><option value="REVERSED" @selected(request('status') === 'REVERSED')>{{ __('status.REVERSED') }}</option></select>
        <button class="btn btn-ghost">{{ __('app.filter') }}</button>
    </form>
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>{{ __('player.id') }}</th><th>{{ __('nav.teams') }}</th><th>{{ __('checkin.time') }}</th><th>{{ __('checkin.method') }}</th><th>{{ __('checkin.verified_by') }}</th><th>{{ __('fields.status') }}</th><th></th></tr></thead>
            <tbody>
            @forelse ($rows as $a)
                <tr><td>{{ $a->player->code }}</td><td>{{ $a->player->team->name }}</td><td class="whitespace-nowrap">{{ $a->checked_in_at->timezone($tz)->format('d M H:i') }}</td>
                    <td>{{ __('checkin.method_'.$a->method) }}@if ($a->justification)<span class="block subtle text-xs">{{ $a->justification }}</span>@endif</td><td>{{ $a->verifier?->code }}</td>
                    <td><x-status :value="$a->status" />@if ($a->reversal_reason)<span class="block subtle text-xs">{{ $a->reversal_reason }}</span>@endif</td>
                    <td>@if ($a->status === 'CHECKED_IN')<form method="POST" action="{{ route('admin.checkin.reverse', $a) }}" class="flex gap-1">@csrf<input class="input" name="reason" required minlength="5" placeholder="{{ __('admin.reason') }}" aria-label="{{ __('admin.reason') }}"><button class="btn btn-danger btn-sm">{{ __('checkin.reverse') }}</button></form>@endif</td></tr>
            @empty
                <tr><td colspan="7" class="muted">{{ __('app.none_yet') }}</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $rows->links() }}</div>
</x-layouts.portal>
