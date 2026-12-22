@props(['value'])
@php
    $v = $value instanceof \BackedEnum ? $value->value : (string) $value;
    $tone = match (true) {
        in_array($v, ['APPROVED', 'VERIFIED', 'SYNCED', 'LOCKED', 'ACTIVE', 'CHECKED_IN', 'DONE', 'BASIC_PASSED'], true) => 'ok',
        in_array($v, ['REJECTED', 'DISQUALIFIED', 'FAILED', 'SUSPENDED', 'REVOKED', 'NOT_ELIGIBLE', 'UNPAID'], true) => 'bad',
        in_array($v, ['CORRECTION_REQUIRED', 'PARTIALLY_PAID', 'OVERPAID', 'WAITLISTED', 'INCOMPLETE', 'PENDING_SYNC', 'PENDING'], true) => 'warn',
        in_array($v, ['SUBMITTED', 'UNDER_REVIEW', 'PENDING_VERIFICATION', 'IN_PROGRESS', 'PROCESSING'], true) => 'info',
        default => 'neutral',
    };
@endphp
<span {{ $attributes->merge(['class' => "badge badge-{$tone}"]) }}>{{ __('status.'.$v) }}</span>
