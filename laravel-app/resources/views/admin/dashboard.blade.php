<x-layouts.portal :title="__('nav.dashboard')">
    <x-page-header :title="__('admin.dashboard_title')" :subtitle="$tournament?->name" />
    @if (! $tournament)
        <div class="alert alert-info">{{ __('errors.no_active_tournament') }}</div>
    @else
        @php
            $tiles = [
                ['teams_registered', route('admin.teams.index')], ['teams_approved', route('admin.teams.index', ['status' => 'APPROVED'])],
                ['teams_pending', route('admin.teams.index', ['status' => 'SUBMITTED'])], ['teams_waitlisted', route('admin.teams.index', ['status' => 'WAITLISTED'])],
                ['receipts_pending', route('admin.payments.index')], ['teams_outstanding', route('admin.teams.index', ['payment' => 'PARTIALLY_PAID'])],
                ['players_registered', route('admin.players.index', ['status' => 'APPROVED'])], ['players_verified', route('admin.players.index', ['status' => 'APPROVED'])],
                ['players_pending', route('admin.players.index')], ['alumni', route('admin.players.index', ['status' => 'APPROVED', 'category' => 'ALUMNI'])],
                ['imports', route('admin.players.index', ['status' => 'APPROVED', 'category' => 'IMPORT'])], ['squads_incomplete', route('admin.squads.index', ['status' => 'ALL'])],
                ['squads_submitted', route('admin.squads.index')], ['squads_approved', route('admin.squads.index', ['status' => 'APPROVED'])],
                ['checked_in', null], ['integration_failed', route('admin.integrations')], ['school_requests', route('admin.schools.index')],
            ];
        @endphp
        @if ($stats['integration_failed'] > 0)
            <div class="alert alert-bad mb-4">{{ __('admin.integration_alert', ['n' => $stats['integration_failed']]) }} <a class="underline" href="{{ route('admin.integrations') }}">{{ __('admin.view') }}</a></div>
        @endif
        <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4 2xl:grid-cols-6">
            <div class="card card-pad stat"><span class="stat-label">{{ __('admin.stat_payments_verified') }}</span><span class="stat-value text-2xl">{{ \App\Services\Registration\PaymentService::format($stats['payments_verified_cents'], $tournament->currency) }}</span></div>
            @foreach ($tiles as [$key, $href])
                @if ($href)
                    <a href="{{ $href }}" class="card card-pad stat no-underline hover:border-[var(--ink)]"><span class="stat-label">{{ __('admin.stat_'.$key) }}</span><span class="stat-value">{{ number_format($stats[$key]) }}</span></a>
                @else
                    <div class="card card-pad stat"><span class="stat-label">{{ __('admin.stat_'.$key) }}</span><span class="stat-value">{{ number_format($stats[$key]) }}</span></div>
                @endif
            @endforeach
        </div>
        <section class="card card-pad mt-6">
            <h2 class="text-2xl font-bold mb-3">{{ __('captain.windows') }}</h2>
            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4 text-sm">
                @foreach ($windows as $w => $info)
                    <div class="border hairline rounded p-3"><p class="font-semibold flex justify-between">{{ __('windows.'.$w) }}<span class="badge {{ $info['open'] ? 'badge-ok' : 'badge-neutral' }}">{{ $info['open'] ? __('app.open') : __('app.closed') }}</span></p>
                        <p class="subtle mt-1">@if ($info['opens_at']){{ $info['opens_at']->timezone(config('ffarena.display_timezone'))->format('d M Y H:i') }} – {{ $info['closes_at']->timezone(config('ffarena.display_timezone'))->format('d M Y H:i') }}@else{{ __('app.not_scheduled') }}@endif</p></div>
                @endforeach
            </div>
        </section>
    @endif
</x-layouts.portal>
