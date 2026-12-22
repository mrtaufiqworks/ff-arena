<x-layouts.portal :title="__('nav.matchday')">
    <x-page-header :title="__('marshal.title')" :subtitle="$tournament?->name" />
    <div class="grid gap-3 sm:grid-cols-3 mb-6">
        <div class="card card-pad stat"><span class="stat-label">{{ __('checkin.session') }}</span>
            <span class="text-lg font-bold">{{ $session?->name ?? __('checkin.no_session_short') }}</span>
            @if ($session)<span class="subtle text-xs">{{ __('checkin.until', ['time' => $session->closes_at->timezone(config('ffarena.display_timezone'))->format('H:i')]) }}</span>@endif</div>
        <div class="card card-pad stat"><span class="stat-label">{{ __('checkin.checked_in_total') }}</span><span class="stat-value">{{ $checkedIn }}</span></div>
        <div class="card card-pad stat"><span class="stat-label">{{ __('checkin.checked_in_by_me') }}</span><span class="stat-value">{{ $mine }}</span></div>
    </div>
    <div class="grid gap-3 sm:grid-cols-3 mb-6">
        @if (auth()->user()->hasPermission('checkin.scan'))
            <a href="{{ route('marshal.scanner') }}" class="btn btn-accent !min-h-16 text-lg">{{ __('checkin.open_scanner') }}</a>
            <a href="{{ route('marshal.attendance') }}" class="btn btn-ghost !min-h-16">{{ __('checkin.my_checkins') }}</a>
        @endif
        @if (auth()->user()->hasPermission('results.record'))
            <a href="{{ route('marshal.matches') }}" class="btn btn-ghost !min-h-16">{{ __('competition.matches') }}</a>
        @endif
    </div>
    @if ($upcoming->isNotEmpty())
        <section class="card card-pad mb-6"><h2 class="text-2xl font-bold mb-3">{{ __('competition.upcoming') }}</h2>
            <ul class="divide-y divide-[var(--line)]">
                @foreach ($upcoming as $m)
                    <li class="py-2 flex justify-between gap-2"><span>{{ $m->home?->name ?? __('public.tbd') }} vs {{ $m->away?->name ?? __('public.tbd') }}</span>
                        <span class="subtle text-sm whitespace-nowrap">{{ $m->court?->name }} · {{ $m->scheduled_at?->timezone(config('ffarena.display_timezone'))->format('H:i') }}</span></li>
                @endforeach
            </ul></section>
    @endif
    <section class="card card-pad">
        <h2 class="text-2xl font-bold mb-3">{{ __('nav.announcements') }}</h2>
        @forelse ($announcements as $a)
            <article class="border-t hairline py-3 first:border-0 first:pt-0"><h3 class="text-lg font-bold">{{ $a->title() }}</h3><p class="text-sm whitespace-pre-line">{{ $a->body() }}</p></article>
        @empty
            <p class="muted text-sm">{{ __('app.none_yet') }}</p>
        @endforelse
    </section>
</x-layouts.portal>
