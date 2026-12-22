<x-layouts.portal :title="__('nav.integrations')">
    <x-page-header :title="__('admin.integrations_title')">
        <x-slot:actions>
            <a class="btn btn-ghost" href="{{ route('admin.integrations', ['check' => 1]) }}">{{ __('admin.run_health') }}</a>
            <form method="POST" action="{{ route('admin.integrations.run') }}">@csrf<button class="btn btn-primary">{{ __('admin.sync_now') }}</button></form>
        </x-slot:actions>
    </x-page-header>
    <div class="grid gap-4 md:grid-cols-3 mb-6">
        <div class="card card-pad stat"><span class="stat-label">{{ __('admin.sync_pending') }}</span><span class="stat-value">{{ $outbox['pending'] }}</span></div>
        <div class="card card-pad stat"><span class="stat-label">{{ __('admin.sync_failed') }}</span><span class="stat-value {{ $outbox['failed'] ? 'text-[var(--bad)]' : '' }}">{{ $outbox['failed'] }}</span></div>
        <div class="card card-pad stat"><span class="stat-label">{{ __('admin.sync_done_24h') }}</span><span class="stat-value">{{ $outbox['done_24h'] }}</span></div>
    </div>
    <p class="text-sm mb-4">{{ __('admin.turnstile_status') }}: <strong>{{ \App\Services\Security\Turnstile::enabled() ? __('admin.turnstile_on') : __('admin.turnstile_off') }}</strong></p>
    <div class="grid gap-4 md:grid-cols-2 mb-6">
        <section class="card card-pad space-y-2">
            <h2 class="text-xl font-bold">{{ __('admin.data_vault') }}</h2>
            <p class="text-sm">{{ __('admin.driver') }}: <code>{{ $sheetsDriver }}</code></p>
            @if ($health)<div class="alert {{ $health['sheets']['ok'] ? 'alert-ok' : 'alert-bad' }} text-sm">{{ $health['sheets']['detail'] }}</div>@endif
        </section>
        <section class="card card-pad space-y-2">
            <h2 class="text-xl font-bold">{{ __('admin.document_vault') }}</h2>
            <p class="text-sm">{{ __('admin.driver') }}: <code>{{ $docsDriver }}</code></p>
            @if ($docsDriver === 'google_drive')
                <p class="text-sm">{{ $driveConnected ? __('admin.drive_connected_as', ['account' => $driveAccount]) : __('admin.drive_not_connected') }}</p>
                @if (auth()->user()->hasPermission('security.manage'))
                    <div class="flex gap-2">
                        <a class="btn btn-ghost btn-sm" href="{{ route('admin.integrations.drive.connect') }}">{{ $driveConnected ? __('admin.drive_reconnect') : __('admin.drive_connect') }}</a>
                        @if ($driveConnected)<form method="POST" action="{{ route('admin.integrations.drive.disconnect') }}" data-confirm="{{ __('admin.confirm_disconnect') }}">@csrf<button class="btn btn-danger btn-sm">{{ __('admin.drive_disconnect') }}</button></form>@endif
                    </div>
                @endif
            @endif
            @if ($health)<div class="alert {{ $health['docs']['ok'] ? 'alert-ok' : 'alert-bad' }} text-sm">{{ $health['docs']['detail'] }}</div>@endif
        </section>
    </div>
    <h2 class="text-2xl font-bold mb-3">{{ __('admin.outstanding_jobs') }}</h2>
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>{{ __('admin.job') }}</th><th>{{ __('admin.entity') }}</th><th>{{ __('fields.status') }}</th><th>{{ __('admin.attempts') }}</th><th>{{ __('admin.next_attempt') }}</th><th>{{ __('admin.last_error') }}</th><th></th></tr></thead>
            <tbody>
            @forelse ($jobs as $j)
                <tr><td class="text-xs">{{ $j->type }} {{ $j->target }}</td><td class="text-xs">{{ $j->entity_type }} {{ substr($j->entity_id, 0, 8) }}</td><td><x-status :value="$j->status" /></td>
                    <td>{{ $j->attempts }}</td><td class="text-xs">{{ $j->available_at?->timezone(config('ffarena.display_timezone'))->format('d M H:i') }}</td>
                    <td class="text-xs max-w-xs break-words">{{ $j->last_error }}</td>
                    <td>@if (in_array($j->status, ['FAILED', 'PENDING']))<form method="POST" action="{{ route('admin.integrations.retry', $j) }}">@csrf<button class="btn btn-ghost btn-sm">{{ __('admin.retry') }}</button></form>@endif</td></tr>
            @empty
                <tr><td colspan="7" class="muted">{{ __('admin.no_outstanding') }}</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $jobs->links() }}</div>
</x-layouts.portal>
