<x-layouts.portal :title="__('nav.audit')">
    <x-page-header :title="__('admin.audit_title')" />
    <form method="GET" class="mb-4 flex flex-wrap gap-2" role="search">
        <input class="input max-w-xs" name="action" value="{{ request('action') }}" placeholder="player., team., payment." aria-label="{{ __('admin.action') }}">
        <input class="input max-w-xs" name="entity_id" value="{{ request('entity_id') }}" placeholder="{{ __('admin.entity_id') }}" aria-label="{{ __('admin.entity_id') }}">
        <button class="btn btn-ghost">{{ __('app.filter') }}</button>
    </form>
    <div class="table-wrap mb-8">
        <table class="table text-xs">
            <thead><tr><th>{{ __('admin.time') }}</th><th>{{ __('admin.user') }}</th><th>{{ __('admin.action') }}</th><th>{{ __('admin.entity') }}</th><th>{{ __('admin.change') }}</th><th>{{ __('admin.reason') }}</th></tr></thead>
            <tbody>
            @foreach ($logs as $l)
                <tr><td class="whitespace-nowrap">{{ $l->created_at?->timezone(config('ffarena.display_timezone'))->format('d M Y H:i:s') }}</td>
                    <td>{{ $l->user_role }} {{ substr((string) $l->user_id, 0, 8) }}</td><td>{{ $l->action }}</td><td>{{ $l->entity_type }} {{ substr((string) $l->entity_id, 0, 8) }}</td>
                    <td class="max-w-sm break-words font-mono">{{ $l->before ? json_encode($l->before) : '' }} → {{ $l->after ? json_encode($l->after) : '' }}</td><td>{{ $l->reason }}</td></tr>
            @endforeach
            </tbody>
        </table>
    </div>
    <div class="mb-8">{{ $logs->links() }}</div>
    <h2 class="text-2xl font-bold mb-3">{{ __('admin.security_events') }}</h2>
    <div class="table-wrap"><table class="table text-xs"><thead><tr><th>{{ __('admin.time') }}</th><th>{{ __('admin.type') }}</th><th>{{ __('admin.user') }}</th><th>IP</th></tr></thead><tbody>
        @foreach ($security as $s)<tr><td>{{ $s->created_at?->timezone(config('ffarena.display_timezone'))->format('d M H:i:s') }}</td><td>{{ $s->type }}</td><td>{{ substr((string) $s->user_id, 0, 8) }}</td><td>{{ $s->ip_address }}</td></tr>@endforeach
    </tbody></table></div>
</x-layouts.portal>
