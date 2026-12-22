<dl class="grid grid-cols-2 gap-4 sm:grid-cols-4">
    <div class="stat"><dt class="stat-label">{{ __('squad.total') }}</dt><dd class="stat-value">{{ $summary['total'] }}/{{ $summary['max'] }}</dd></div>
    <div class="stat"><dt class="stat-label">{{ __('squad.minimum') }}</dt><dd class="stat-value">{{ $summary['min'] }}</dd></div>
    <div class="stat"><dt class="stat-label">{{ __('status.ALUMNI') }}</dt><dd class="stat-value">{{ $summary['alumni'] }}</dd></div>
    <div class="stat"><dt class="stat-label">{{ __('status.IMPORT') }}</dt><dd class="stat-value">{{ $summary['imports'] }}/{{ $summary['max_imports'] }}</dd></div>
    <div class="stat"><dt class="stat-label">{{ __('squad.pending') }}</dt><dd class="stat-value">{{ $summary['pending'] }}</dd></div>
    <div class="stat"><dt class="stat-label">{{ __('squad.approved') }}</dt><dd class="stat-value">{{ $summary['approved'] }}</dd></div>
    <div class="stat"><dt class="stat-label">{{ __('squad.rejected') }}</dt><dd class="stat-value">{{ $summary['rejected'] }}</dd></div>
    <div class="stat"><dt class="stat-label">{{ __('squad.remaining') }}</dt><dd class="stat-value">{{ $summary['remaining'] }}</dd></div>
</dl>
<div class="meter mt-4" role="progressbar" aria-valuemin="0" aria-valuemax="{{ $summary['max'] }}" aria-valuenow="{{ $summary['total'] }}" aria-label="{{ __('squad.total') }}">
    <span style="width: {{ $summary['max'] ? round($summary['total'] / $summary['max'] * 100) : 0 }}%"></span>
</div>
