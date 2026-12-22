<x-layouts.portal :title="__('cards.title')">
    <x-page-header :title="__('cards.title')" :subtitle="$team->name">
        <x-slot:actions>
            @if ($players->where('status', \App\Enums\PlayerStatus::APPROVED)->isNotEmpty())
                <a class="btn btn-primary" href="{{ route('captain.cards.all') }}">{{ __('cards.download_all') }}</a>
            @endif
        </x-slot:actions>
    </x-page-header>
    <div class="alert alert-info mb-6">{{ __('cards.captain_intro') }}</div>
    @if ($players->isEmpty())
        <p class="card card-pad muted">{{ __('player.none') }}</p>
    @else
        <ul class="grid gap-4 md:grid-cols-2 2xl:grid-cols-3">
            @foreach ($players as $p)
                @php $b = $blockers[$p->id]; $active = $p->card?->status?->value === 'ACTIVE' && $b === []; @endphp
                <li class="card card-pad space-y-3">
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0"><p class="font-semibold break-words">{{ $names[$p->id] ?? $p->code }}</p><p class="subtle text-xs">{{ $p->code }}</p></div>
                        <span class="badge {{ $active ? 'badge-ok' : 'badge-warn' }}">{{ $active ? __('cards.status_valid') : __('cards.status_pending') }}</span>
                    </div>
                    <img src="{{ route('captain.cards.image', $p) }}" alt="{{ __('cards.card_of', ['code' => $p->code]) }}" class="w-full rounded border hairline" loading="lazy">
                    @if (! $active && $b)
                        <ul class="text-xs list-disc pl-5 muted">@foreach ($b as $reason)<li>{{ $reason }}</li>@endforeach</ul>
                    @endif
                    <div class="flex flex-wrap gap-2">
                        <a class="btn btn-ghost btn-sm" href="{{ route('captain.cards.image', $p) }}?download=1">PNG</a>
                        <a class="btn btn-ghost btn-sm" href="{{ route('captain.cards.pdf', $p) }}">PDF</a>
                    </div>
                </li>
            @endforeach
        </ul>
    @endif
</x-layouts.portal>
