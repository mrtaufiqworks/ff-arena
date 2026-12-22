<x-layouts.portal :title="__('nav.squad')">
    <x-page-header :title="__('squad.title')" :subtitle="$team->name">
        <x-slot:actions><x-status :value="$team->squad->status" /></x-slot:actions>
    </x-page-header>

    <section class="card card-pad mb-6">@include('captain.partials.squad-stats', ['summary' => $summary])</section>

    @if ($team->squad->status->value === 'CORRECTION_REQUIRED')
        <div class="alert alert-warn mb-4"><strong>{{ __('captain.correction_required') }}</strong><p class="mt-1">{{ $team->squad->correction_note }}</p></div>
    @endif

    <div class="table-wrap mb-6">
        <table class="table">
            <thead><tr><th scope="col">#</th><th scope="col">{{ __('fields.full_name') }}</th><th scope="col">{{ __('fields.category') }}</th><th scope="col">{{ __('player.home') }}/{{ __('player.away') }}</th><th scope="col">{{ __('fields.status') }}</th></tr></thead>
            <tbody>
            @forelse ($players as $p)
                <tr><td>{{ $p->code }}</td><td>{{ $names[$p->id] ?? __('player.name_unavailable') }}</td><td>{{ __('status.'.$p->category->value) }}</td>
                    <td>{{ $p->home_jersey }} / {{ $p->away_effective }}</td><td><x-status :value="$p->status" /></td></tr>
            @empty
                <tr><td colspan="5" class="muted">{{ __('player.none') }}</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>

    @if (in_array($team->squad->status->value, ['NOT_STARTED', 'IN_PROGRESS', 'INCOMPLETE', 'CORRECTION_REQUIRED']))
        <section class="card card-pad max-w-2xl">
            <h2 class="text-2xl font-bold mb-2">{{ __('squad.final_title') }}</h2>
            @if (! $finalOpen)
                <p class="muted">{{ __('errors.window_closed', ['window' => __('windows.FINAL')]) }}</p>
            @elseif (! $summary['can_submit'])
                <div class="alert alert-warn"><strong>{{ __('squad.not_ready') }}</strong>
                    <ul class="mt-1 list-disc pl-5 text-sm">@foreach ($summary['blockers'] as $b)<li>{{ $b }}</li>@endforeach</ul></div>
            @else
                <form method="POST" action="{{ route('captain.squad.submit') }}" class="space-y-3" data-confirm="{{ __('squad.confirm_submit') }}">@csrf
                    <label class="flex items-start gap-3 text-sm"><input type="checkbox" name="accept_regulations" value="1" class="mt-1 h-5 w-5" required>
                        <span>{{ __('squad.accept_regulations') }} <a class="underline" href="{{ route('public.page', 'rules') }}" target="_blank" rel="noopener">{{ __('nav.rules') }}</a></span></label>
                    <x-error for="accept_regulations" />
                    <button class="btn btn-accent" type="submit">{{ __('squad.submit_final') }}</button>
                </form>
            @endif
        </section>
    @else
        <div class="alert alert-info">{{ __('squad.status_'.$team->squad->status->value) }}</div>
    @endif
</x-layouts.portal>
