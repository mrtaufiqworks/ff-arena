<x-layouts.public :title="__('nav.announcements')">
    <section class="container-ff max-w-4xl py-10">
        <h1 class="text-4xl sm:text-5xl font-extrabold mb-6 break-words">{{ __('nav.announcements') }}</h1>
        @if (! $items || $items->isEmpty())
            <p class="card card-pad muted">{{ __('app.none_yet') }}</p>
        @else
            <div class="space-y-4">
                @foreach ($items as $a)
                    <article class="card card-pad min-w-0 break-words"><h2 class="text-2xl font-bold">{{ $a->title() }}</h2><p class="subtle text-xs mb-2">{{ $a->published_at->timezone(config('ffarena.display_timezone'))->format('d M Y, H:i') }}</p><p class="whitespace-pre-line">{{ $a->body() }}</p></article>
                @endforeach
            </div>
            <div class="mt-4">{{ $items->links() }}</div>
        @endif
    </section>
</x-layouts.public>
