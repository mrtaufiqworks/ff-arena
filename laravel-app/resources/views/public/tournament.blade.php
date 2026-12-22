<x-static-page :heading="__('nav.tournament')">
    @if ($t)
        <dl class="card card-pad grid gap-4 sm:grid-cols-2">
            <div><dt class="stat-label">{{ __('public.event') }}</dt><dd class="font-semibold">{{ $t->name }}</dd></div>
            <div><dt class="stat-label">{{ __('public.date') }}</dt><dd class="font-semibold">{{ $t->tournament_date->locale(app()->getLocale())->translatedFormat('l, j F Y') }}</dd></div>
            <div><dt class="stat-label">{{ __('public.time') }}</dt><dd class="font-semibold">{{ \Carbon\Carbon::parse($t->start_time)->format('g:i A') }} – {{ \Carbon\Carbon::parse($t->end_time)->format('g:i A') }} ({{ $t->timezone }})</dd></div>
            <div><dt class="stat-label">{{ __('public.venue') }}</dt><dd class="font-semibold">{{ $t->venue }}</dd></div>
            <div><dt class="stat-label">{{ __('public.registration_fee') }}</dt><dd class="font-semibold">{{ $t->feeFormatted() }} {{ __('public.per_team') }}</dd></div>
            <div><dt class="stat-label">{{ __('public.format') }}</dt><dd class="font-semibold">{{ __('public.format_tbc') }}</dd></div>
        </dl>
        <h2 class="text-3xl font-bold mt-8">{{ __('captain.windows') }}</h2>
        <ul class="grid gap-3 sm:grid-cols-2">
            @foreach ($windows as $w => $info)
                <li class="card card-pad"><p class="font-semibold">{{ __('windows.'.$w) }}</p>
                    <p class="text-sm muted">@if ($info['opens_at']){{ $info['opens_at']->timezone($t->timezone)->format('d M Y, H:i') }} – {{ $info['closes_at']->timezone($t->timezone)->format('d M Y, H:i') }}@else{{ __('app.not_scheduled') }}@endif</p></li>
            @endforeach
        </ul>
    @else
        <p>{{ __('errors.no_active_tournament') }}</p>
    @endif
</x-static-page>
