<x-static-page :heading="__('nav.contact')">
    @php
        $items = array_filter([
            'organiser_name' => $t?->setting('organiser_name'),
            'contact_email' => $t?->setting('contact_email'),
            'contact_phone' => $t?->setting('contact_phone'),
            'contact_whatsapp' => $t?->setting('contact_whatsapp'),
            'contact_address' => $t?->setting('contact_address'),
        ]);
    @endphp
    @if (count($items) > 1 || (! isset($items['organiser_name']) && $items))
        <dl class="card card-pad grid gap-4 sm:grid-cols-2">
            @foreach ($items as $k => $v)
                <div><dt class="stat-label">{{ __('admin.f_'.$k) }}</dt>
                    <dd class="mt-1 whitespace-pre-line">
                        @if ($k === 'contact_email')<a class="underline" href="mailto:{{ $v }}">{{ $v }}</a>
                        @elseif ($k === 'contact_whatsapp')<a class="underline" href="https://wa.me/{{ preg_replace('/\D/', '', preg_replace('/^0/', '60', $v)) }}" rel="noopener noreferrer" target="_blank">{{ $v }}</a>
                        @else{{ $v }}@endif
                    </dd></div>
            @endforeach
        </dl>
    @else
        <p class="alert alert-info">{{ __('public.contact_pending') }}</p>
    @endif
    <p class="muted">{{ __('public.contact_support_note') }}</p>
</x-static-page>
