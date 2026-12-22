<x-layouts.public :title="__('nav.teams')">
    <section class="container-ff py-10">
        <h1 class="text-5xl font-extrabold mb-6">{{ __('public.registered_teams') }}</h1>
        @if ($teams->isEmpty())
            <p class="card card-pad muted">{{ __('public.no_teams_yet') }}</p>
        @else
            <ul class="grid gap-4 grid-cols-1 min-[420px]:grid-cols-2 md:grid-cols-3 xl:grid-cols-4">
                @foreach ($teams as $team)
                    <li class="card card-pad flex items-center gap-3">
                        @if ($team->logoUrl())<img src="{{ $team->logoUrl() }}" alt="" class="h-16 w-16 flex-none rounded bg-white object-contain" loading="lazy">@endif
                        <div class="min-w-0"><p class="display text-xl font-bold break-words">{{ $team->name }}</p><p class="subtle text-xs break-words">{{ $team->school?->name }}</p></div>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
</x-layouts.public>
