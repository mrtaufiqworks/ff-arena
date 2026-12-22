<x-static-page :heading="__('nav.faq')">
    @foreach (__('public.faq') as $q)
        <details class="card card-pad"><summary class="cursor-pointer font-semibold">{{ $q['q'] }}</summary><p class="mt-2 muted">{{ $q['a'] }}</p></details>
    @endforeach
</x-static-page>
