<x-layouts.public :title="__('nav.home')">
    <section class="border-b hairline">
        <div class="container-ff grid items-center gap-8 py-10 md:grid-cols-[1.25fr_1fr] md:py-16">
            <div class="min-w-0">
                <p class="display text-lg font-semibold tracking-wider text-ff-red">{{ __('public.official_platform') }}</p>
                <h1 class="mt-2 text-[clamp(3rem,11vw,7.5rem)] font-extrabold">{{ $t?->name ?? 'FUTSAL FIESTA' }}</h1>
                @if ($t)
                    <dl class="mt-6 grid grid-cols-1 gap-4 sm:grid-cols-3">
                        <div class="border-l-4 border-ff-blue pl-3"><dt class="stat-label">{{ __('public.date') }}</dt><dd class="display text-2xl font-bold">{{ $t->tournament_date->locale(app()->getLocale())->translatedFormat('j F Y') }}</dd></div>
                        <div class="border-l-4 border-ff-green pl-3"><dt class="stat-label">{{ __('public.time') }}</dt><dd class="display text-2xl font-bold">{{ \Carbon\Carbon::parse($t->start_time)->format('g:i A') }} – {{ \Carbon\Carbon::parse($t->end_time)->format('g:i A') }}</dd></div>
                        <div class="border-l-4 border-ff-orange pl-3"><dt class="stat-label">{{ __('public.venue') }}</dt><dd class="display text-2xl font-bold">{{ $t->venue }}</dd></div>
                    </dl>
                    <div class="mt-8 flex flex-wrap gap-3">
                        @if ($windows['TEAM']['open'])
                            <a href="{{ route('register') }}" class="btn btn-accent">{{ __('public.register_now') }}</a>
                        @endif
                        <a href="{{ route('public.page', 'tournament') }}" class="btn btn-ghost">{{ __('public.tournament_info') }}</a>
                    </div>
                @endif
            </div>
            <div class="ff-tiles mx-auto w-full max-w-[420px]" aria-hidden="true">
                <span class="ff-tile q1 bg-ff-red"></span><span class="ff-tile circ bg-ff-yellow"></span><span class="ff-tile bg-ff-blue"></span><span class="ff-tile q2 bg-ff-green"></span>
                <span class="ff-tile half bg-ff-purple"></span><span class="ff-tile tri bg-ff-mint"></span><span class="ff-tile q3 bg-ff-orange"></span><span class="ff-tile circ bg-ff-red"></span>
                <span class="ff-tile bg-ff-yellow"></span><span class="ff-tile q4 bg-ff-blue"></span><span class="ff-tile circ bg-ff-green"></span><span class="ff-tile half bg-ff-orange"></span>
                <span class="ff-tile q2 bg-ff-mint"></span><span class="ff-tile bg-ff-red"></span><span class="ff-tile tri bg-ff-purple"></span><span class="ff-tile q1 bg-ff-yellow"></span>
            </div>
        </div>
    </section>

    @if ($t)
        <section class="container-ff grid gap-4 py-10 sm:grid-cols-2 lg:grid-cols-4">
            <div class="card card-pad stat"><span class="stat-label">{{ __('public.registration_fee') }}</span><span class="stat-value">{{ $t->feeFormatted() }}</span><span class="subtle text-sm">{{ __('public.per_team') }}</span></div>
            <div class="card card-pad stat"><span class="stat-label">{{ __('public.registration_status') }}</span>
                <span class="stat-value">{{ $windows['TEAM']['open'] ? __('app.open') : __('app.closed') }}</span>
                <span class="subtle text-sm">@if ($windows['TEAM']['closes_at']){{ __('public.closes', ['date' => $windows['TEAM']['closes_at']->timezone($t->timezone)->format('d M Y')]) }}@endif</span></div>
            <div class="card card-pad stat"><span class="stat-label">{{ __('public.approved_teams') }}</span><span class="stat-value">{{ $approvedTeams }}</span></div>
            <div class="card card-pad stat"><span class="stat-label">{{ __('public.slots_left') }}</span><span class="stat-value">{{ $slotsLeft ?? '—' }}</span>
                @if ($slotsLeft === null)<span class="subtle text-sm">{{ __('public.capacity_tbc') }}</span>@endif</div>
        </section>

        <section class="container-ff grid gap-6 pb-4 lg:grid-cols-3">
            <div class="card card-pad lg:col-span-2">
                <h2 class="text-3xl font-bold mb-3">{{ __('public.squad_rules') }}</h2>
                <ul class="grid gap-3 sm:grid-cols-3 text-sm">
                    <li class="border-t-4 border-ff-red pt-2"><strong class="display text-3xl block">{{ $t->min_players }}–{{ $t->max_players }}</strong>{{ __('public.players_per_squad') }}</li>
                    <li class="border-t-4 border-ff-blue pt-2"><strong class="display text-3xl block">{{ $t->alumni_birth_year }}</strong>{{ __('public.alumni_cohort') }}</li>
                    <li class="border-t-4 border-ff-green pt-2"><strong class="display text-3xl block">≤ {{ $t->max_imports }}</strong>{{ __('public.import_limit', ['year' => $t->earliest_import_birth_year]) }}</li>
                </ul>
                <a class="mt-4 inline-block underline" href="{{ route('public.page', 'rules') }}">{{ __('public.read_rules') }}</a>
            </div>
            <div class="card card-pad">
                <h2 class="text-3xl font-bold mb-3">{{ __('nav.announcements') }}</h2>
                @forelse ($announcements as $a)
                    <article class="border-t hairline py-2 first:border-0"><h3 class="text-lg font-bold">{{ $a->title() }}</h3><p class="subtle text-xs">{{ $a->published_at->timezone($t->timezone)->format('d M Y') }}</p></article>
                @empty
                    <p class="muted text-sm">{{ __('app.none_yet') }}</p>
                @endforelse
            </div>
        </section>
    @endif
</x-layouts.public>
