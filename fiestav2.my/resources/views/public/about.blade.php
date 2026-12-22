<x-static-page :heading="__('nav.about')">
    @foreach (__('public.about_paragraphs') as $p)<p>{{ $p }}</p>@endforeach
</x-static-page>
