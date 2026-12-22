<x-layouts.portal :title="__('nav.refunds')">
    <x-page-header :title="__('refunds.title')" :subtitle="__('refunds.intro')" />
    <form method="POST" action="{{ route('admin.refunds.store') }}" enctype="multipart/form-data" class="card card-pad grid gap-3 md:grid-cols-2 mb-6 max-w-4xl">@csrf
        <div class="field md:col-span-2"><label class="label" for="team_id">{{ __('nav.teams') }}</label>
            <select class="select" id="team_id" name="team_id" required><option value="">{{ __('app.select') }}</option>@foreach ($teams as $tm)<option value="{{ $tm->id }}">{{ $tm->code }} · {{ $tm->name }} ({{ __('payment.verified_total') }} {{ \App\Services\Registration\PaymentService::format($tm->verified_amount_cents) }})</option>@endforeach</select></div>
        <div class="field"><label class="label" for="amount">{{ __('refunds.amount') }}</label><input class="input" id="amount" name="amount" inputmode="decimal" required><x-error for="amount" /></div>
        <div class="field"><label class="label" for="proof">{{ __('refunds.proof') }}</label><input class="input" id="proof" name="proof" type="file" accept="application/pdf,image/png,image/jpeg"></div>
        <div class="field md:col-span-2"><label class="label" for="reason">{{ __('refunds.reason') }}</label><input class="input" id="reason" name="reason" required minlength="5" maxlength="500"></div>
        <div class="field md:col-span-2"><label class="label" for="details">{{ __('refunds.details') }}</label><textarea class="textarea" id="details" name="details" rows="2" maxlength="2000"></textarea><p class="hint">{{ __('refunds.details_hint') }}</p></div>
        <div><button class="btn btn-primary" data-confirm="{{ __('refunds.confirm') }}">{{ __('refunds.record') }}</button></div>
    </form>
    <div class="table-wrap">
        <table class="table"><thead><tr><th>{{ __('admin.time') }}</th><th>{{ __('nav.teams') }}</th><th>{{ __('refunds.amount') }}</th><th>{{ __('refunds.reason') }}</th><th>{{ __('refunds.proof') }}</th></tr></thead>
            <tbody>@forelse ($refunds as $r)<tr><td>{{ $r->refunded_at->timezone(config('ffarena.display_timezone'))->format('d M Y H:i') }}</td><td>{{ $r->team->name }}</td><td>{{ \App\Services\Registration\PaymentService::format($r->amount_cents) }}</td><td>{{ $r->reason }}</td>
                <td>@if ($r->document_id)<a class="underline" href="{{ route('documents.show', $r->document_id) }}?download=1">{{ __('admin.download') }}</a>@endif</td></tr>@empty<tr><td colspan="5" class="muted">{{ __('app.none_yet') }}</td></tr>@endforelse</tbody></table>
    </div>
    <div class="mt-4">{{ $refunds->links() }}</div>
</x-layouts.portal>
