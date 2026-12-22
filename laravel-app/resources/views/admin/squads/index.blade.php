<x-layouts.portal :title="__('nav.squads')">
    <x-page-header :title="__('admin.squads_title')" />
    <nav class="mb-4 flex flex-wrap gap-2">
        @foreach (['SUBMITTED', 'APPROVED', 'LOCKED', 'CORRECTION_REQUIRED', 'ALL'] as $s)
            <a class="btn btn-sm {{ $status === $s ? 'btn-primary' : 'btn-ghost' }}" href="{{ route('admin.squads.index', ['status' => $s]) }}">{{ $s === 'ALL' ? __('app.all') : __('status.'.$s) }}</a>
        @endforeach
    </nav>
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>{{ __('nav.teams') }}</th><th>{{ __('fields.school') }}</th><th>{{ __('fields.status') }}</th><th>{{ __('admin.submitted') }}</th><th></th></tr></thead>
            <tbody>
            @forelse ($squads as $s)
                <tr><td>{{ $s->team->name }}</td><td class="text-xs">{{ $s->team->school?->name }}</td><td><x-status :value="$s->status" /></td>
                    <td class="text-xs">{{ $s->submitted_at?->timezone(config('ffarena.display_timezone'))->format('d M Y H:i') ?? '—' }}</td>
                    <td><a class="btn btn-ghost btn-sm" href="{{ route('admin.teams.show', $s->team) }}">{{ __('admin.review') }}</a></td></tr>
            @empty
                <tr><td colspan="5" class="muted">{{ __('app.no_results') }}</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $squads->links() }}</div>
</x-layouts.portal>
