<x-layouts.portal :title="__('nav.players')">
    <x-page-header :title="__('admin.players_title')" />
    <form method="GET" class="card card-pad mb-4 grid gap-3 sm:grid-cols-4" role="search">
        <div class="field sm:col-span-2"><label class="label" for="q">{{ __('app.search') }}</label><input class="input" id="q" name="q" value="{{ request('q') }}" placeholder="{{ __('admin.search_player') }}"></div>
        <div class="field"><label class="label" for="status">{{ __('fields.status') }}</label>
            <select class="select" id="status" name="status"><option value="">{{ __('admin.awaiting_review') }}</option>@foreach (\App\Enums\PlayerStatus::cases() as $s)<option value="{{ $s->value }}" @selected($status === $s->value)>{{ $s->label() }}</option>@endforeach</select></div>
        <div class="field"><label class="label" for="category">{{ __('fields.category') }}</label>
            <select class="select" id="category" name="category"><option value="">{{ __('app.all') }}</option><option value="ALUMNI" @selected(request('category') === 'ALUMNI')>{{ __('status.ALUMNI') }}</option><option value="IMPORT" @selected(request('category') === 'IMPORT')>{{ __('status.IMPORT') }}</option></select></div>
        <div class="sm:col-span-4"><button class="btn btn-primary btn-sm">{{ __('app.filter') }}</button></div>
    </form>
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>{{ __('player.id') }}</th><th>{{ __('nav.teams') }}</th><th>{{ __('fields.category') }}</th><th>{{ __('admin.birth_year') }}</th><th>{{ __('fields.original_school') }}</th><th>{{ __('admin.sync') }}</th><th>{{ __('fields.status') }}</th></tr></thead>
            <tbody>
            @forelse ($players as $p)
                <tr>
                    <td><a class="underline font-semibold" href="{{ route('admin.players.show', $p) }}">{{ $p->code }}</a></td>
                    <td>{{ $p->team->name }}</td><td>{{ __('status.'.$p->category->value) }}</td>
                    <td>{{ $p->birth_year }}@if ($p->century_ambiguous)<span class="badge badge-warn ml-1">{{ __('admin.century_check') }}</span>@endif</td>
                    <td class="text-xs">{{ $p->originalSchoolLabel() ?? '—' }}</td>
                    <td><x-status :value="$p->sync_status" /></td><td><x-status :value="$p->status" /></td>
                </tr>
            @empty
                <tr><td colspan="7" class="muted">{{ __('app.no_results') }}</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $players->links() }}</div>
</x-layouts.portal>
