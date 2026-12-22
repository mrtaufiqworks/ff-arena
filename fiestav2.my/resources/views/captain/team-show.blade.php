<x-layouts.portal :title="__('nav.my_team')">
    <x-page-header :title="$team->name" :subtitle="$team->code.' · '.($team->school?->name ?? '—')">
        <x-slot:actions>
            @if ($teamWindowOpen && $team->status->isEditableByCaptain())
                <a href="{{ route('captain.team.edit') }}" class="btn btn-ghost">{{ __('team.edit_details') }}</a>
            @endif
        </x-slot:actions>
    </x-page-header>

    <div class="grid gap-6 xl:grid-cols-[1fr_360px]">
        <div class="space-y-6 min-w-0">
            <section class="card card-pad">
                <div class="flex flex-wrap items-center gap-4">
                    @if ($team->logoUrl())<img src="{{ $team->logoUrl() }}" alt="{{ __('team.logo_of', ['team' => $team->name]) }}" class="h-24 w-24 rounded border hairline bg-white object-contain">@endif
                    <dl class="grid flex-1 grid-cols-1 gap-3 text-sm sm:grid-cols-3">
                        <div><dt class="stat-label">{{ __('team.registration_status') }}</dt><dd class="mt-1"><x-status :value="$team->status" /></dd></div>
                        <div><dt class="stat-label">{{ __('captain.payment_status') }}</dt><dd class="mt-1"><x-status :value="$team->payment_status" /></dd></div>
                        <div><dt class="stat-label">{{ __('payment.verified_total') }}</dt>
                            <dd class="mt-1 font-semibold">{{ \App\Services\Registration\PaymentService::format($team->verified_amount_cents, $tournament->currency) }} / {{ $tournament->feeFormatted() }}</dd></div>
                    </dl>
                </div>
                @if ($team->status->value === 'CORRECTION_REQUIRED')
                    <div class="alert alert-warn mt-4"><strong>{{ __('captain.correction_required') }}</strong><p class="mt-1 whitespace-pre-line">{{ $team->correction_note }}</p></div>
                @elseif ($team->status->value === 'REJECTED')
                    <div class="alert alert-bad mt-4"><strong>{{ __('status.REJECTED') }}</strong><p class="mt-1 whitespace-pre-line">{{ $team->rejection_reason }}</p></div>
                @elseif ($team->status->value === 'WAITLISTED')
                    <div class="alert alert-info mt-4">{{ __('team.waitlist_position', ['n' => $team->waitlist_position]) }}</div>
                @endif
                @if ($team->payment_status->value === 'OVERPAID')
                    <div class="alert alert-info mt-4">{{ __('payment.overpaid_note') }}</div>
                @endif
            </section>

            <section class="card card-pad" aria-labelledby="receipts-title">
                <h2 id="receipts-title" class="text-2xl font-bold mb-3">{{ __('payment.receipts') }}</h2>
                @if ($team->receipts->isEmpty())
                    <p class="muted text-sm">{{ __('payment.none') }}</p>
                @else
                    <div class="table-wrap">
                        <table class="table">
                            <thead><tr><th scope="col">{{ __('payment.receipt') }}</th><th scope="col">{{ __('payment.uploaded') }}</th><th scope="col">{{ __('payment.declared') }}</th><th scope="col">{{ __('payment.verified') }}</th><th scope="col">{{ __('fields.status') }}</th><th scope="col"><span class="sr-only">{{ __('app.actions') }}</span></th></tr></thead>
                            <tbody>
                            @foreach ($team->receipts as $r)
                                <tr>
                                    <td><a class="underline" href="{{ route('documents.show', $r->document_id) }}?download=1">{{ $r->code }}</a></td>
                                    <td class="whitespace-nowrap">{{ $r->uploaded_at->timezone(config('ffarena.display_timezone'))->format('d M Y H:i') }}</td>
                                    <td>{{ $r->declared_amount_cents !== null ? \App\Services\Registration\PaymentService::format($r->declared_amount_cents) : '—' }}</td>
                                    <td>{{ $r->verified_amount_cents !== null ? \App\Services\Registration\PaymentService::format($r->verified_amount_cents) : '—' }}</td>
                                    <td><x-status :value="$r->status" />@if ($r->rejection_reason)<p class="subtle text-xs mt-1">{{ $r->rejection_reason }}</p>@endif</td>
                                    <td>
                                        @if ($r->status->value === 'DRAFT')
                                            <form method="POST" action="{{ route('captain.receipts.destroy', $r) }}" data-confirm="{{ __('payment.confirm_remove') }}">@csrf @method('DELETE')
                                                <button class="btn btn-danger btn-sm" type="submit">{{ __('app.remove') }}</button></form>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif

                @if (! in_array($team->status->value, ['REJECTED', 'WITHDRAWN', 'DISQUALIFIED']) && ! in_array($team->payment_status->value, ['VERIFIED', 'OVERPAID']))
                    @if ($bank = $tournament->setting('bank_details'))
                        <div class="alert alert-info mt-4"><strong>{{ __('payment.how_to_pay', ['fee' => $tournament->feeFormatted()]) }}</strong><p class="mt-1 whitespace-pre-line">{{ $bank }}</p></div>
                    @endif
                    <form method="POST" action="{{ route('captain.receipts.store') }}" enctype="multipart/form-data" class="mt-5 grid gap-4 sm:grid-cols-2" novalidate>
                        @csrf
                        <div class="field sm:col-span-2">
                            <label class="label" for="receipts">{{ __('payment.add_receipts') }}<span class="req">*</span></label>
                            <input class="input" id="receipts" name="receipts[]" type="file" accept="application/pdf,image/png,image/jpeg" multiple required data-preview="receipt-preview">
                            <p class="hint">{{ __('payment.receipt_hint') }}</p>
                            <div id="receipt-preview" class="space-y-2"></div>
                            <x-error for="receipts" /><x-error for="receipt" /><x-error for="file" />
                        </div>
                        <div class="field"><label class="label" for="declared_amount">{{ __('payment.declared_amount') }}</label>
                            <input class="input" id="declared_amount" name="declared_amount" inputmode="decimal" placeholder="300.00" pattern="\d{1,6}(\.\d{1,2})?"><x-error for="amount" /></div>
                        <div class="field"><label class="label" for="transaction_ref">{{ __('payment.transaction_ref') }}</label>
                            <input class="input input-upper" id="transaction_ref" name="transaction_ref" data-format="upper" maxlength="60"><x-error for="transaction_ref" /></div>
                        <div class="field sm:col-span-2"><label class="label" for="payer_name">{{ __('payment.payer_name') }}</label>
                            <input class="input input-upper" id="payer_name" name="payer_name" data-format="upper" maxlength="120"></div>
                        <div><button class="btn btn-primary" type="submit">{{ __('payment.upload') }}</button></div>
                    </form>
                @endif
            </section>
        </div>

        <aside class="space-y-6">
            <section class="card card-pad">
                <h2 class="text-2xl font-bold mb-3">{{ __('team.submission') }}</h2>
                @php $hasReceipt = $team->receipts->where('status', '!=', \App\Enums\ReceiptStatus::REJECTED)->count() > 0; @endphp
                <ul class="space-y-2 text-sm mb-4">
                    <li>{{ $team->school_id ? '✓' : '✗' }} {{ __('fields.school') }}</li>
                    <li>{{ $team->logo_path ? '✓' : '✗' }} {{ __('fields.team_logo') }}</li>
                    <li>{{ $hasReceipt ? '✓' : '✗' }} {{ __('payment.at_least_one') }}</li>
                </ul>
                @if (in_array($team->status->value, ['DRAFT', 'CORRECTION_REQUIRED', 'WAITLISTED']))
                    @if ($teamWindowOpen)
                        <form method="POST" action="{{ route('captain.team.submit') }}" data-confirm="{{ __('team.confirm_submit') }}">@csrf
                            <button class="btn btn-accent w-full" type="submit" @disabled(! $hasReceipt)>{{ __('team.submit') }}</button></form>
                        @unless ($hasReceipt)<p class="hint mt-2">{{ __('errors.receipt_required') }}</p>@endunless
                    @else
                        <p class="muted text-sm">{{ __('errors.window_closed', ['window' => __('windows.TEAM')]) }}</p>
                    @endif
                @else
                    <p class="muted text-sm">{{ __('team.submitted_on', ['date' => $team->submitted_at?->timezone(config('ffarena.display_timezone'))->format('d M Y H:i')]) }}</p>
                @endif
            </section>
            @if ($team->isApprovedAndPaid())
                <a href="{{ route('captain.players.index') }}" class="btn btn-primary w-full">{{ __('captain.manage_players') }}</a>
            @else
                <div class="alert alert-info text-sm">{{ __('errors.player_registration_locked') }}</div>
            @endif
        </aside>
    </div>
</x-layouts.portal>
