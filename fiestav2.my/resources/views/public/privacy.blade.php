<x-static-page :heading="__('nav.privacy')">
    <!--<p class="alert alert-warn">{{ __('public.legal_review_note') }}</p>-->
    @foreach (__('public.privacy_sections') as $s)<h2 class="text-2xl font-bold mt-4">{{ $s['h'] }}</h2><p>{{ $s['p'] }}</p>@endforeach
</x-static-page>
