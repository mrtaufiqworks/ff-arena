<x-layouts.portal :title="__('nav.dashboard')">
    <x-page-header :title="__('captain.dashboard_title')" :subtitle="$tournament?->name" />

    @if (! $tournament)
        <div class="alert alert-info">{{ __('errors.no_active_tournament') }}</div>
    @else
        <div class="grid gap-6 xl:grid-cols-[1fr_340px]">
            <div class="space-y-6 min-w-0">
                {{-- Next action --}}
                <section class="card card-pad" aria-labelledby="next-title">
                    <h2 id="next-title" class="text-2xl font-bold mb-2">{{ __('captain.next_action') }}</h2>
                    @if (! $team)
                        @if ($windows['TEAM']['open'])
                            <p class="muted mb-3">{{ __('captain.next_register_team') }}</p>
                            <a href="{{ route('captain.team.create') }}" class="btn btn-accent">{{ __('captain.register_team') }}</a>
                        @else
                            <p class="muted">{{ __('captain.team_window_closed') }}</p>
                        @endif
                    @elseif ($team->status->value === 'DRAFT')
                        <p class="muted mb-3">{{ __('captain.next_submit_team') }}</p>
                        <a href="{{ route('captain.team.show') }}" class="btn btn-accent">{{ __('captain.complete_team') }}</a>
                    @elseif ($team->status->value === 'CORRECTION_REQUIRED')
                        <div class="alert alert-warn mb-3"><strong>{{ __('captain.correction_required') }}</strong><p class="mt-1">{{ $team->correction_note }}</p></div>
                        <a href="{{ route('captain.team.show') }}" class="btn btn-accent">{{ __('captain.fix_team') }}</a>
                    @elseif (! $team->isApprovedAndPaid())
                        <p class="muted">{{ __('errors.player_registration_locked') }}</p>
                        <p class="mt-2 text-sm">{{ __('captain.payment_status') }}: <x-status :value="$team->payment_status" /></p>
                    @elseif ($summary && $summary['total'] < $summary['min'])
                        <p class="muted mb-3">{{ __('captain.next_add_players', ['n' => $summary['min'] - $summary['total']]) }}</p>
                        <a href="{{ route('captain.players.index') }}" class="btn btn-accent">{{ __('captain.manage_players') }}</a>
                    @elseif ($team->squad && in_array($team->squad->status->value, ['IN_PROGRESS', 'INCOMPLETE', 'CORRECTION_REQUIRED']))
                        <p class="muted mb-3">{{ $windows['FINAL']['open'] ? __('captain.next_final_open') : __('captain.next_wait_final') }}</p>
                        <a href="{{ route('captain.squad.show') }}" class="btn btn-accent">{{ __('captain.review_squad') }}</a>
                    @else
                        <p class="muted">{{ __('captain.next_wait_admin') }}</p>
                    @endif
                </section>

                @if ($summary)
                    <section class="card card-pad" aria-labelledby="squad-title">
                        <h2 id="squad-title" class="text-2xl font-bold mb-4">{{ __('captain.squad_indicators') }}</h2>
                        @include('captain.partials.squad-stats', ['summary' => $summary])
                    </section>
                @endif

                <section class="card card-pad" aria-labelledby="ann-title">
                    <h2 id="ann-title" class="text-2xl font-bold mb-3">{{ __('nav.announcements') }}</h2>
                    @forelse ($announcements as $a)
                        <article class="border-t hairline py-3 first:border-0 first:pt-0">
                            <h3 class="text-lg font-bold">{{ $a->title() }}</h3>
                            <p class="subtle text-xs">{{ $a->published_at->timezone(config('ffarena.display_timezone'))->format('d M Y, H:i') }}</p>
                            <p class="mt-1 text-sm whitespace-pre-line">{{ \Illuminate\Support\Str::limit($a->body(), 280) }}</p>
                        </article>
                    @empty
                        <p class="muted text-sm">{{ __('app.none_yet') }}</p>
                    @endforelse
                </section>
            </div>

            <aside class="space-y-6">
                <section class="card card-pad" aria-labelledby="prog-title">
                    <h2 id="prog-title" class="text-2xl font-bold mb-3">{{ __('captain.progress') }}</h2>
                    <ol class="space-y-3">
                        @foreach ($progress as $i => $step)
                            <li class="progress-step {{ $step['done'] ? 'done' : '' }}">
                                <span class="progress-dot">{{ $step['done'] ? '✓' : $i + 1 }}</span>
                                <span>{{ __('captain.step_'.$step['key']) }}<span class="sr-only"> — {{ $step['done'] ? __('app.done') : __('app.not_done') }}</span></span>
                            </li>
                        @endforeach
                    </ol>
                </section>
                <section class="card card-pad" aria-labelledby="win-title">
                    <h2 id="win-title" class="text-2xl font-bold mb-3">{{ __('captain.windows') }}</h2>
                    <dl class="space-y-3 text-sm">
                        @foreach ($windows as $w => $info)
                            <div>
                                <dt class="flex items-center justify-between gap-2 font-semibold">{{ __('windows.'.$w) }}
                                    <span class="badge {{ $info['open'] ? 'badge-ok' : 'badge-neutral' }}">{{ $info['open'] ? __('app.open') : __('app.closed') }}</span></dt>
                                <dd class="subtle">@if ($info['opens_at']){{ $info['opens_at']->timezone(config('ffarena.display_timezone'))->format('d M Y H:i') }} – {{ $info['closes_at']->timezone(config('ffarena.display_timezone'))->format('d M Y H:i') }}@else{{ __('app.not_scheduled') }}@endif</dd>
                            </div>
                        @endforeach
                    </dl>
                </section>
            </aside>
        </div>
    @endif
</x-layouts.portal>
