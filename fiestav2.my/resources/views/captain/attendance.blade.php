<x-layouts.portal :title="__('checkin.attendance')">
    <x-page-header :title="__('checkin.attendance')" :subtitle="$team->name" />
    <p class="muted mb-4">{{ __('checkin.captain_note') }}</p>
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>{{ __('player.id') }}</th><th>{{ __('fields.full_name') }}</th><th>{{ __('player.home') }}</th><th>{{ __('fields.status') }}</th><th>{{ __('checkin.time') }}</th></tr></thead>
            <tbody>
            @forelse ($players as $p)
                @php $a = $attendance->get($p->id); @endphp
                <tr><td>{{ $p->code }}</td><td>{{ $names[$p->id] ?? '—' }}</td><td>{{ $p->home_jersey }}</td>
                    <td><x-status :value="$a ? 'CHECKED_IN' : 'NOT_CHECKED_IN'" /></td>
                    <td>{{ $a?->checked_in_at->timezone(config('ffarena.display_timezone'))->format('d M H:i') ?? '—' }}</td></tr>
            @empty
                <tr><td colspan="5" class="muted">{{ __('player.none') }}</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</x-layouts.portal>
