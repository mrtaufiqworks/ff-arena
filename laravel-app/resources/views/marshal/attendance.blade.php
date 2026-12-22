<x-layouts.portal :title="__('checkin.my_checkins')">
    <x-page-header :title="__('checkin.my_checkins')" />
    <ul class="grid gap-2">
        @forelse ($rows as $a)
            <li class="card card-pad flex justify-between gap-2"><span><strong>{{ $a->player->code }}</strong> · {{ $a->player->team->name }} · #{{ $a->player->home_jersey }}</span>
                <span class="flex items-center gap-2 text-sm"><x-status :value="$a->status" />{{ $a->checked_in_at->timezone(config('ffarena.display_timezone'))->format('H:i') }}</span></li>
        @empty
            <li class="card card-pad muted">{{ __('app.none_yet') }}</li>
        @endforelse
    </ul>
</x-layouts.portal>
