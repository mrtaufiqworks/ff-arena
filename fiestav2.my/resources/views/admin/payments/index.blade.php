<x-layouts.portal :title="__('nav.payments')">
    <x-page-header :title="__('admin.payments_title')" />
    <nav class="mb-4 flex flex-wrap gap-2" aria-label="{{ __('app.filter') }}">
        @foreach (['PENDING_VERIFICATION', 'VERIFIED', 'REJECTED', 'DRAFT'] as $s)
            <a href="{{ route('admin.payments.index', ['status' => $s]) }}" class="btn btn-sm {{ $status === $s ? 'btn-primary' : 'btn-ghost' }}" @if ($status === $s) aria-current="page" @endif>{{ __('status.'.$s) }}</a>
        @endforeach
    </nav>
    <div class="space-y-3">
        @forelse ($receipts as $r)
            <article class="card card-pad grid gap-4 lg:grid-cols-[1fr_auto] lg:items-start">
                <div class="min-w-0 space-y-1">
                    <p class="font-semibold"><a class="underline" href="{{ route('documents.show', $r->document_id) }}?download=1">{{ $r->code }}</a> ·
                        <a class="underline" href="{{ route('admin.teams.show', $r->team) }}">{{ $r->team->name }}</a></p>
                    <p class="text-sm muted">{{ __('payment.uploaded') }}: {{ $r->uploaded_at->timezone(config('ffarena.display_timezone'))->format('d M Y H:i') }} ·
                        {{ __('payment.declared') }}: {{ $r->declared_amount_cents !== null ? \App\Services\Registration\PaymentService::format($r->declared_amount_cents) : '—' }} ·
                        {{ __('captain.payment_status') }}: <x-status :value="$r->team->payment_status" /></p>
                    <div class="flex flex-wrap gap-2">
                        <x-status :value="$r->status" />
                        @if ($r->duplicate_ref_flag)<span class="badge badge-warn">{{ __('admin.duplicate_ref') }}</span>@endif
                        @if ($r->document?->sync_status !== 'SYNCED')<span class="badge badge-warn">{{ __('admin.not_synced') }}</span>@endif
                    </div>
                    @if ($r->rejection_reason)<p class="text-sm">{{ $r->rejection_reason }}</p>@endif
                </div>
                @if ($r->status->value === 'PENDING_VERIFICATION' || $r->status->value === 'VERIFIED')
                    <div class="grid gap-2 sm:grid-cols-2 lg:w-[480px]">
                        @if ($r->status->value === 'PENDING_VERIFICATION')
                            <form method="POST" action="{{ route('admin.payments.verify', $r) }}" class="flex gap-2">@csrf
                                <label class="sr-only" for="amt-{{ $r->id }}">{{ __('admin.verified_amount') }}</label>
                                <input class="input" id="amt-{{ $r->id }}" name="verified_amount" inputmode="decimal" placeholder="{{ __('admin.verified_amount') }}" required pattern="\d{1,6}(\.\d{1,2})?"
                                       value="{{ $r->declared_amount_cents !== null ? number_format($r->declared_amount_cents / 100, 2, '.', '') : '' }}">
                                <button class="btn btn-ok">{{ __('admin.verify') }}</button>
                            </form>
                        @endif
                        <form method="POST" action="{{ route('admin.payments.reject', $r) }}" class="flex gap-2" data-confirm="{{ __('admin.confirm_reject') }}">@csrf
                            <label class="sr-only" for="rsn-{{ $r->id }}">{{ __('admin.reject_reason') }}</label>
                            <input class="input" id="rsn-{{ $r->id }}" name="reason" placeholder="{{ __('admin.reject_reason') }}" required minlength="5">
                            <button class="btn btn-danger">{{ __('admin.reject') }}</button>
                        </form>
                    </div>
                @endif
            </article>
        @empty
            <div class="card card-pad muted">{{ __('app.no_results') }}</div>
        @endforelse
    </div>
    <div class="mt-4">{{ $receipts->links() }}</div>
</x-layouts.portal>
