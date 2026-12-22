@props(['title' => null])
@php
    $nav = [
        ['home', route('home'), __('nav.home')],
        ['about', route('public.page', 'about'), __('nav.about')],
        ['tournament', route('public.page', 'tournament'), __('nav.tournament')],
        ['registration', route('public.page', 'registration'), __('nav.registration')],
        ['teams', route('public.teams'), __('nav.teams')],
        ['groups', route('public.competition', 'groups'), __('nav.groups')],
        ['fixtures', route('public.competition', 'fixtures'), __('nav.fixtures')],
        ['results', route('public.competition', 'results'), __('nav.results')],
        ['standings', route('public.competition', 'standings'), __('nav.standings')],
        ['rules', route('public.page', 'rules'), __('nav.rules')],
        ['announcements', route('public.announcements'), __('nav.announcements')],
        ['faq', route('public.page', 'faq'), __('nav.faq')],
        ['contact', route('public.page', 'contact'), __('nav.contact')],
    ];
    $current = url()->current();
@endphp
<x-layouts.base :title="$title">
    <header class="border-b hairline bg-[var(--surface)]">
        <x-band />
        <div class="container-ff flex items-center justify-between gap-2 py-3 min-w-0">
            <x-logo />
            <nav class="hidden xl:flex flex-wrap items-center gap-1" aria-label="{{ __('nav.main') }}">
                @foreach ($nav as [$k, $href, $label])
                    <a href="{{ $href }}" class="nav-link !min-h-0 !px-2 !py-1.5 text-sm" @if ($current === $href) aria-current="page" @endif>{{ $label }}</a>
                @endforeach
            </nav>
            <div class="flex items-center gap-2">
                <div class="hidden sm:block"><x-prefs /></div>
                @auth
                    <a href="{{ route('portal') }}" class="btn btn-primary btn-sm">{{ __('nav.portal') }}</a>
                @else
                    <!--<a href="{{ route('login') }}" class="btn btn-primary btn-sm">{{ __('nav.login') }}</a>-->
                @endauth
                <button type="button" class="btn btn-ghost btn-sm xl:hidden" data-drawer-toggle aria-controls="public-drawer" aria-expanded="false">
                    <span aria-hidden="true">☰</span><span class="sr-only">{{ __('nav.menu') }}</span>
                </button>
            </div>
        </div>
        <div id="public-drawer" class="drawer xl:hidden border-t hairline" hidden>
            <nav class="container-ff grid gap-1 py-3 sm:grid-cols-2" aria-label="{{ __('nav.main') }}">
                @foreach ($nav as [$k, $href, $label])
                    <a href="{{ $href }}" class="nav-link" @if ($current === $href) aria-current="page" @endif>{{ $label }}</a>
                @endforeach
                <div class="sm:hidden pt-2"><x-prefs /></div>
            </nav>
        </div>
    </header>

    <main id="main" class="min-h-[60vh]">
        <div class="container-ff pt-4"><x-flash /></div>
        {{ $slot }}
    </main>

    <footer class="mt-16 border-t hairline bg-[var(--surface)]">
        <div class="container-ff grid gap-6 py-10 sm:grid-cols-3 text-sm">
            <div class="space-y-2">
                <x-logo />
                <p class="muted">{{ __('app.footer_tagline') }}</p>
            </div>
            <nav class="grid gap-1" aria-label="{{ __('nav.footer') }}">
                <!--<a class="hover:underline" href="{{ route('public.page', 'privacy') }}">{{ __('nav.privacy') }}</a>-->
                <!--<a class="hover:underline" href="{{ route('public.page', 'terms') }}">{{ __('nav.terms') }}</a>-->
                <a class="hover:underline" href="{{ route('public.page', 'rules') }}">{{ __('nav.rules') }}</a>
                <a class="hover:underline" href="{{ route('public.page', 'contact') }}">{{ __('nav.contact') }}</a>
            </nav>
            <p class="subtle sm:text-right">© {{ now()->year }} FUTSAL FIESTA. {{ __('app.independent_note') }}</p>
        </div>
        <x-band />
    </footer>
</x-layouts.base>
