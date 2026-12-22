<x-static-page :heading="__('nav.registration')">
    <ol class="space-y-4">
        @foreach (__('public.registration_steps') as $i => $s)
            <li class="card card-pad flex gap-4"><span class="display text-4xl font-extrabold text-ff-red">{{ $i + 1 }}</span><div><h2 class="text-2xl font-bold">{{ $s['title'] }}</h2><p class="muted">{{ $s['body'] }}</p></div></li>
        @endforeach
    </ol>
    @if ($t && ($windows['TEAM']['open'] ?? false))
        <a href="{{ route('register') }}" class="btn btn-accent">{{ __('public.register_now') }}</a>
    @else
        <p class="alert alert-info">{{ __('public.registration_not_open') }}</p>
    @endif
</x-static-page>
