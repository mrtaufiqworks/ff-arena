@props(['title' => null])
@php
    $u = auth()->user();
    $links = [];
    if ($u->hasRole('CAPTAIN')) {
        $links = [
            [route('captain.dashboard'), __('nav.dashboard'), 'captain.dashboard'],
            [route('captain.team.show'), __('nav.my_team'), 'captain.team.*'],
            [route('captain.players.index'), __('nav.players'), 'captain.players.*'],
            [route('captain.squad.show'), __('nav.squad'), 'captain.squad.*'],
            [route('captain.cards.index'), __('nav.cards'), 'captain.cards.*'],
            [route('captain.attendance'), __('nav.attendance'), 'captain.attendance'],
            [route('captain.matches'), __('nav.fixtures'), 'captain.matches*'],
            [route('captain.data_requests.index'), __('nav.data_requests'), 'captain.data_requests.*'],
        ];
    }
    if ($u->hasRole('ADMIN', 'SUPER_ADMIN')) {
        $links = [
            [route('admin.dashboard'), __('nav.dashboard'), 'admin.dashboard'],
            [route('admin.teams.index'), __('nav.teams'), 'admin.teams.*'],
            [route('admin.payments.index'), __('nav.payments'), 'admin.payments.*'],
            [route('admin.players.index'), __('nav.players'), 'admin.players.*'],
            [route('admin.squads.index'), __('nav.squads'), 'admin.squads.*'],
            [route('admin.schools.index'), __('nav.schools'), 'admin.schools.*'],
            [route('admin.cards.index'), __('nav.cards'), 'admin.cards.*'],
            [route('admin.checkin.index'), __('nav.checkin'), 'admin.checkin.*'],
            [route('marshal.dashboard'), __('nav.matchday'), 'marshal.*'],
            [route('admin.competition'), __('nav.competition'), 'admin.competition*'],
            [route('admin.discipline.index'), __('nav.discipline'), 'admin.discipline.*'],
            [route('admin.announcements.index'), __('nav.announcements'), 'admin.announcements.*'],
            [route('admin.reports.index'), __('nav.reports'), 'admin.reports.*'],
            [route('admin.refunds.index'), __('nav.refunds'), 'admin.refunds.*'],
            [route('admin.data_requests.index'), __('nav.data_requests'), 'admin.data_requests.*'],
            [route('admin.integrations'), __('nav.integrations'), 'admin.integrations*'],
            [route('admin.audit'), __('nav.audit'), 'admin.audit'],
        ];
        if ($u->hasPermission('settings.manage')) {
            $links[] = [route('admin.settings.edit'), __('nav.settings'), 'admin.settings.*'];
        }
        if ($u->hasPermission('users.manage')) {
            $links[] = [route('admin.users.index'), __('nav.users'), 'admin.users.*'];
        }
        if ($u->hasPermission('backups.manage')) {
            $links[] = [route('admin.privacy.index'), __('nav.privacy_admin'), 'admin.privacy.*'];
            $links[] = [route('admin.backups.index'), __('nav.backups'), 'admin.backups.*'];
        }
    } elseif ($u->hasRole('MARSHAL')) {
        $links = [[route('marshal.dashboard'), __('nav.dashboard'), 'marshal.dashboard']];
        if ($u->hasPermission('checkin.scan')) {
            $links[] = [route('marshal.scanner'), __('nav.scanner'), 'marshal.scanner'];
            $links[] = [route('marshal.attendance'), __('nav.attendance'), 'marshal.attendance'];
        }
        if ($u->hasPermission('results.record')) {
            $links[] = [route('marshal.matches'), __('competition.matches'), 'marshal.match*'];
        }
    }
    $links[] = [route('account'), __('nav.account'), 'account'];
    $unread = $u->unreadNotifications()->count();
@endphp
<x-layouts.base :title="$title" robots="noindex,nofollow">
    <div class="min-h-screen lg:grid lg:grid-cols-[260px_1fr]">
        <aside class="hidden lg:flex flex-col border-r hairline bg-[var(--surface)]">
            <x-band />
            <div class="p-4"><x-logo /></div>
            <nav class="flex-1 space-y-1 px-3 pb-6" aria-label="{{ __('nav.portal') }}">
                @foreach ($links as [$href, $label, $pattern])
                    <a href="{{ $href }}" class="nav-link" @if (request()->routeIs($pattern)) aria-current="page" @endif>{{ $label }}</a>
                @endforeach
            </nav>
        </aside>

        <div class="min-w-0">
            <header class="sticky top-0 z-20 border-b hairline bg-[var(--surface)]/95 backdrop-blur">
                <div class="flex items-center justify-between gap-2 px-3 py-2 sm:px-6 min-w-0">
                    <div class="flex items-center gap-2">
                        <button type="button" class="btn btn-ghost btn-sm lg:hidden" data-drawer-toggle aria-controls="portal-drawer" aria-expanded="false">
                            <span aria-hidden="true">☰</span><span class="max-[399px]:inline hidden">{{ __('nav.menu') }}</span><span class="sr-only min-[400px]:not-sr-only min-[400px]:hidden">{{ __('nav.menu') }}</span>
                        </button>
                        <span class="lg:hidden hidden min-[400px]:block"><x-logo /></span>
                    </div>
                    <div class="flex items-center gap-2">
                        <div class="hidden sm:block"><x-prefs /></div>
                        <a href="{{ route('account') }}" class="btn btn-ghost btn-sm hidden sm:inline-flex">
                            {{ __('nav.notifications') }} @if ($unread)<span class="badge badge-bad">{{ $unread }}</span>@endif
                        </a>
                        <span class="hidden md:inline text-sm muted" title="{{ $u->code }}">{{ $u->displayName() }} · {{ $u->primaryRole()?->label() }}</span>
                        <form method="POST" action="{{ route('logout') }}">@csrf<button class="btn btn-ghost btn-sm" type="submit">{{ __('nav.logout') }}</button></form>
                    </div>
                </div>
                <div id="portal-drawer" class="drawer lg:hidden border-t hairline" hidden>
                    <nav class="grid gap-1 p-3" aria-label="{{ __('nav.portal') }}">
                        @foreach ($links as [$href, $label, $pattern])
                            <a href="{{ $href }}" class="nav-link" @if (request()->routeIs($pattern)) aria-current="page" @endif>{{ $label }}</a>
                        @endforeach
                        <a href="{{ route('account') }}" class="nav-link sm:hidden">{{ __('nav.notifications') }} @if ($unread)<span class="badge badge-bad">{{ $unread }}</span>@endif</a>
                        <div class="pt-2 sm:hidden"><x-prefs /></div>
                    </nav>
                </div>
            </header>
            <main id="main" class="px-3 py-6 sm:px-6 lg:px-8 max-w-[1500px]">
                <div class="mb-4"><x-flash /></div>
                {{ $slot }}
            </main>
        </div>
    </div>
</x-layouts.base>
