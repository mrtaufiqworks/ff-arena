<x-layouts.portal :title="$team->name">
    <x-page-header :title="$team->name" :subtitle="$team->code.' · '.($team->school?->name ?? '—')">
        <x-slot:actions><x-status :value="$team->status" /><x-status :value="$team->payment_status" /></x-slot:actions>
    </x-page-header>

    <div class="grid gap-6 xl:grid-cols-[1fr_360px]">
        <div class="space-y-6 min-w-0">
            <section class="card card-pad flex flex-wrap gap-4 items-center">
                @if ($team->logoUrl())<img src="{{ $team->logoUrl() }}" alt="{{ __('team.logo_of', ['team' => $team->name]) }}" class="h-24 w-24 rounded border hairline bg-white object-contain">@endif
                <dl class="grid grid-cols-2 gap-3 text-sm flex-1 sm:grid-cols-3">
                    <div><dt class="stat-label">{{ __('payment.verified_total') }}</dt><dd class="font-semibold">{{ \App\Services\Registration\PaymentService::format($team->verified_amount_cents) }} / {{ $team->tournament->feeFormatted() }}</dd></div>
                    <div><dt class="stat-label">{{ __('admin.submitted') }}</dt><dd>{{ $team->submitted_at?->timezone(config('ffarena.display_timezone'))->format('d M Y H:i') ?? '—' }}</dd></div>
                    <div><dt class="stat-label">{{ __('nav.squad') }}</dt><dd>@if ($team->squad)<x-status :value="$team->squad->status" />@endif</dd></div>
                </dl>
            </section>

            <section class="card card-pad">
                <h2 class="text-2xl font-bold mb-3">{{ __('payment.receipts') }}</h2>
                <div class="table-wrap">
                    <table class="table">
                        <thead><tr><th>{{ __('payment.receipt') }}</th><th>{{ __('payment.declared') }}</th><th>{{ __('payment.verified') }}</th><th>{{ __('fields.status') }}</th><th>{{ __('admin.flags') }}</th></tr></thead>
                        <tbody>
                        @forelse ($team->receipts as $r)
                            <tr><td><a class="underline" href="{{ route('documents.show', $r->document_id) }}?download=1">{{ $r->code }}</a></td>
                                <td>{{ $r->declared_amount_cents !== null ? \App\Services\Registration\PaymentService::format($r->declared_amount_cents) : '—' }}</td>
                                <td>{{ $r->verified_amount_cents !== null ? \App\Services\Registration\PaymentService::format($r->verified_amount_cents) : '—' }}</td>
                                <td><x-status :value="$r->status" /></td>
                                <td>@if ($r->duplicate_ref_flag)<span class="badge badge-warn">{{ __('admin.duplicate_ref') }}</span>@endif @if ($r->document?->sync_status !== 'SYNCED')<span class="badge badge-warn">{{ __('admin.not_synced') }}</span>@endif</td></tr>
                        @empty
                            <tr><td colspan="5" class="muted">{{ __('payment.none') }}</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
                <a class="btn btn-ghost btn-sm mt-3" href="{{ route('admin.payments.index') }}">{{ __('admin.go_payments') }}</a>
            </section>

            <section class="card card-pad">
                <h2 class="text-2xl font-bold mb-3">{{ __('nav.players') }}</h2>
                @if ($summary)<div class="mb-4">@include('captain.partials.squad-stats', ['summary' => $summary])</div>@endif
                <div class="table-wrap">
                    <table class="table">
                        <thead><tr><th>{{ __('player.id') }}</th><th>{{ __('fields.category') }}</th><th>{{ __('admin.birth_year') }}</th><th>{{ __('player.home') }}/{{ __('player.away') }}</th><th>{{ __('fields.status') }}</th></tr></thead>
                        <tbody>
                        @forelse ($team->players as $p)
                            <tr><td><a class="underline" href="{{ route('admin.players.show', $p) }}">{{ $p->code }}</a></td><td>{{ __('status.'.$p->category->value) }}</td><td>{{ $p->birth_year }}</td>
                                <td>{{ $p->home_jersey }}/{{ $p->away_effective }}</td><td><x-status :value="$p->status" /></td></tr>
                        @empty
                            <tr><td colspan="5" class="muted">{{ __('player.none') }}</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </section>
        </div>

        <aside class="space-y-4">
            @if ($team->status->canTransitionTo(\App\Enums\TeamStatus::APPROVED))
                <form method="POST" action="{{ route('admin.teams.approve', $team) }}" class="card card-pad" data-confirm="{{ __('admin.confirm_approve_team') }}">@csrf
                    <h2 class="text-xl font-bold mb-2">{{ __('admin.approve_team') }}</h2>
                    <p class="hint mb-3">{{ __('admin.approve_team_hint') }}</p>
                    <button class="btn btn-ok w-full" @disabled(! in_array($team->payment_status->value, ['VERIFIED', 'OVERPAID']))>{{ __('admin.approve') }}</button>
                </form>
            @endif
            @if ($team->status->canTransitionTo(\App\Enums\TeamStatus::CORRECTION_REQUIRED))
                <form method="POST" action="{{ route('admin.teams.correction', $team) }}" class="card card-pad space-y-2">@csrf
                    <label class="label" for="note">{{ __('admin.request_correction') }}</label>
                    <textarea class="textarea" id="note" name="note" rows="3" required minlength="5" maxlength="1000"></textarea>
                    <button class="btn btn-ghost w-full">{{ __('admin.send_correction') }}</button>
                </form>
            @endif
            @if ($team->status->canTransitionTo(\App\Enums\TeamStatus::REJECTED))
                <form method="POST" action="{{ route('admin.teams.reject', $team) }}" class="card card-pad space-y-2" data-confirm="{{ __('admin.confirm_reject') }}">@csrf
                    <label class="label" for="reason">{{ __('admin.reject_reason') }}</label>
                    <textarea class="textarea" id="reason" name="reason" rows="3" required minlength="5" maxlength="1000"></textarea>
                    <button class="btn btn-danger w-full">{{ __('admin.reject') }}</button>
                </form>
            @endif
            @if ($team->squad)
                <div class="card card-pad space-y-2">
                    <h2 class="text-xl font-bold">{{ __('nav.squad') }}</h2>
                    @if ($team->squad->status->canTransitionTo(\App\Enums\SquadStatus::APPROVED))
                        <form method="POST" action="{{ route('admin.squads.approve', $team) }}">@csrf<button class="btn btn-ok w-full">{{ __('admin.approve_squad') }}</button></form>
                    @endif
                    @if ($team->squad->status->canTransitionTo(\App\Enums\SquadStatus::LOCKED))
                        <form method="POST" action="{{ route('admin.squads.lock', $team) }}" data-confirm="{{ __('admin.confirm_lock') }}">@csrf<button class="btn btn-primary w-full">{{ __('admin.lock_squad') }}</button></form>
                    @endif
                    @if (in_array($team->squad->status->value, ['SUBMITTED', 'UNDER_REVIEW', 'APPROVED']))
                        <form method="POST" action="{{ route('admin.squads.correction', $team) }}" class="space-y-2">@csrf
                            <label class="label" for="squad_note">{{ __('admin.request_correction') }}</label>
                            <textarea class="textarea" id="squad_note" name="note" rows="2" required minlength="5"></textarea>
                            <button class="btn btn-ghost w-full">{{ __('admin.send_correction') }}</button></form>
                    @endif
                </div>
            @endif
            @if ($team->status->canTransitionTo(\App\Enums\TeamStatus::WITHDRAWN))
                <details class="card card-pad">
                    <summary class="cursor-pointer font-semibold">{{ __('admin.withdraw_team') }}</summary>
                    <form method="POST" action="{{ route('admin.teams.withdraw', $team) }}" class="mt-3 space-y-2" data-confirm="{{ __('admin.confirm_withdraw') }}">@csrf
                        <textarea class="textarea" name="reason" rows="2" required minlength="5" placeholder="{{ __('admin.reason') }}" aria-label="{{ __('admin.reason') }}"></textarea>
                        <button class="btn btn-danger w-full">{{ __('admin.withdraw_team') }}</button></form>
                </details>
            @endif
            @if ($team->status->value === 'APPROVED')
                <details class="card card-pad">
                    <summary class="cursor-pointer font-semibold">{{ __('admin.change_school') }}</summary>
                    <form method="POST" action="{{ route('admin.teams.school', $team) }}" class="mt-3 space-y-2" data-confirm="{{ __('admin.confirm_change_school') }}">@csrf
                        <select class="select" name="school_id" required aria-label="{{ __('fields.school') }}">@foreach ($schools as $s)<option value="{{ $s->id }}" @selected($team->school_id === $s->id)>{{ $s->name }}</option>@endforeach</select>
                        <textarea class="textarea" name="reason" rows="2" required minlength="5" placeholder="{{ __('admin.reason') }}" aria-label="{{ __('admin.reason') }}"></textarea>
                        <p class="hint">{{ __('admin.change_school_hint') }}</p>
                        <button class="btn btn-danger w-full">{{ __('admin.change_school') }}</button>
                    </form>
                </details>
            @endif
        </aside>
    </div>
</x-layouts.portal>
