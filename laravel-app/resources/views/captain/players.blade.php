<x-layouts.portal :title="__('nav.players')">
    <x-page-header :title="__('player.title')" :subtitle="$team->name">
        <x-slot:actions>
            @if ($canModify && $summary && $summary['remaining'] > 0)
                <a href="{{ route('captain.players.create') }}" class="btn btn-accent">{{ __('player.add') }}</a>
            @endif
        </x-slot:actions>
    </x-page-header>

    @if ($summary)
        <section class="card card-pad mb-6">@include('captain.partials.squad-stats', ['summary' => $summary])</section>
        @if ($summary['remaining'] <= 0)<div class="alert alert-info mb-4">{{ __('eligibility.squad_full', ['max' => $summary['max']]) }}</div>@endif
        @if ($summary['import_slots_left'] <= 0)<div class="alert alert-info mb-4">{{ __('eligibility.import_full', ['max' => $summary['max_imports']]) }}</div>@endif
    @endif
    @unless ($canModify)<div class="alert alert-info mb-4">{{ __('player.modifications_closed') }}</div>@endunless

    @if ($players->isEmpty())
        <div class="card card-pad text-center muted">{{ __('player.none') }}</div>
    @else
        {{-- Cards on small screens, table on wide screens --}}
        <ul class="grid gap-3 md:hidden">
            @foreach ($players as $p)
                <li class="card card-pad">
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0">
                            <p class="font-semibold break-words">{{ $names[$p->id] ?? __('player.name_unavailable') }}</p>
                            <p class="subtle text-xs">{{ $p->code }} · {{ $p->maskedMyKad() }}</p>
                        </div>
                        <x-status :value="$p->status" />
                    </div>
                    <p class="mt-2 text-sm">{{ __('status.'.$p->category->value) }} · {{ __('player.home') }} {{ $p->home_jersey }} · {{ __('player.away') }} {{ $p->away_effective }}</p>
                    @if ($p->correction_note && $p->status->value === 'CORRECTION_REQUIRED')<p class="alert alert-warn mt-2 text-sm">{{ $p->correction_note }}</p>@endif
                    @include('captain.partials.player-actions', ['p' => $p])
                </li>
            @endforeach
        </ul>
        <div class="table-wrap hidden md:block">
            <table class="table">
                <thead><tr>
                    <th scope="col">{{ __('player.id') }}</th><th scope="col">{{ __('fields.full_name') }}</th><th scope="col">{{ __('fields.mykad') }}</th>
                    <th scope="col">{{ __('fields.category') }}</th><th scope="col">{{ __('player.home') }}</th><th scope="col">{{ __('player.away') }}</th>
                    <th scope="col">{{ __('player.documents') }}</th><th scope="col">{{ __('fields.status') }}</th><th scope="col"><span class="sr-only">{{ __('app.actions') }}</span></th>
                </tr></thead>
                <tbody>
                @foreach ($players as $p)
                    <tr>
                        <td class="whitespace-nowrap">{{ $p->code }}</td>
                        <td class="min-w-[12rem]">{{ $names[$p->id] ?? __('player.name_unavailable') }}
                            @if ($p->correction_note && $p->status->value === 'CORRECTION_REQUIRED')<p class="text-xs mt-1 text-[var(--warn)]">{{ $p->correction_note }}</p>@endif
                            @if ($p->rejection_reason && $p->status->value === 'REJECTED')<p class="text-xs mt-1 text-[var(--bad)]">{{ $p->rejection_reason }}</p>@endif
                        </td>
                        <td class="whitespace-nowrap font-mono text-xs">{{ $p->maskedMyKad() }}</td>
                        <td>{{ __('status.'.$p->category->value) }}</td>
                        <td>{{ $p->home_jersey }}</td>
                        <td>{{ $p->away_effective }}@if ($p->away_jersey === null)<span class="subtle text-xs"> ({{ __('player.fallback') }})</span>@endif</td>
                        <td class="text-xs">
                            @if ($p->photo_document_id)<a class="underline" href="{{ route('documents.show', $p->photo_document_id) }}">{{ __('fields.photo') }}</a>@endif
                            @if ($p->certificate_document_id) · <a class="underline" href="{{ route('documents.show', $p->certificate_document_id) }}?download=1">{{ __('fields.certificate') }}</a>@endif
                            @if ($p->sync_status !== 'SYNCED')<span class="block subtle">{{ __('player.processing') }}</span>@endif
                        </td>
                        <td><x-status :value="$p->status" /></td>
                        <td>@include('captain.partials.player-actions', ['p' => $p])</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif
</x-layouts.portal>
