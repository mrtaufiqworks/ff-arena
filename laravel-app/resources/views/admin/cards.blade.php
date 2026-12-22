<x-layouts.portal :title="__('cards.title')">
    <x-page-header :title="__('cards.admin_title')" />
    <form method="GET" class="card card-pad mb-4 grid gap-3 sm:grid-cols-3" role="search">
        <div class="field"><label class="label" for="team">{{ __('nav.teams') }}</label><select class="select" id="team" name="team"><option value="">{{ __('app.all') }}</option>@foreach ($teams as $tm)<option value="{{ $tm->id }}" @selected(request('team') === $tm->id)>{{ $tm->name }}</option>@endforeach</select></div>
        <div class="field"><label class="label" for="status">{{ __('fields.status') }}</label><select class="select" id="status" name="status"><option value="">{{ __('app.all') }}</option><option value="NONE" @selected(request('status') === 'NONE')>{{ __('cards.no_card') }}</option>@foreach (\App\Enums\CardStatus::cases() as $c)<option value="{{ $c->value }}" @selected(request('status') === $c->value)>{{ $c->label() }}</option>@endforeach</select></div>
        <div class="flex items-end gap-2"><button class="btn btn-primary">{{ __('app.filter') }}</button>
            @if (request('team'))
                <a class="btn btn-ghost" href="{{ route('admin.cards.team_pdf', request('team')) }}">PDF</a>
                <form method="POST" action="{{ route('admin.cards.activate', request('team')) }}">@csrf<button class="btn btn-ghost">{{ __('cards.activate_team') }}</button></form>
            @endif
        </div>
    </form>
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>{{ __('player.id') }}</th><th>{{ __('nav.teams') }}</th><th>{{ __('nav.squad') }}</th><th>{{ __('cards.card') }}</th><th>{{ __('cards.version') }}</th><th>{{ __('app.actions') }}</th></tr></thead>
            <tbody>
            @forelse ($players as $p)
                <tr>
                    <td><a class="underline" href="{{ route('admin.cards.image', $p) }}" target="_blank" rel="noopener">{{ $p->code }}</a> <x-status :value="$p->status" /></td>
                    <td>{{ $p->team->name }}</td><td>@if ($p->team->squad)<x-status :value="$p->team->squad->status" />@endif</td>
                    <td>@if ($p->card)<x-status :value="$p->card->status" />@else<span class="subtle">{{ __('cards.no_card') }}</span>@endif</td>
                    <td>{{ $p->card?->current_version ?: '—' }}</td>
                    <td>
                        @if ($p->card)
                            <details><summary class="btn btn-ghost btn-sm list-none cursor-pointer">{{ __('cards.manage') }}</summary>
                                <div class="mt-2 grid gap-2 min-w-[16rem]">
                                    <form method="POST" action="{{ route('admin.cards.regenerate', $p->card) }}" class="flex gap-1" data-confirm="{{ __('cards.confirm_regenerate') }}">@csrf
                                        <input class="input" name="reason" required minlength="3" placeholder="{{ __('admin.reason') }}" aria-label="{{ __('admin.reason') }}"><button class="btn btn-ghost btn-sm">{{ __('cards.regenerate') }}</button></form>
                                    <form method="POST" action="{{ route('admin.cards.status', $p->card) }}" class="flex gap-1">@csrf
                                        <select class="select" name="status" aria-label="{{ __('fields.status') }}">@foreach (['ACTIVE', 'SUSPENDED', 'REVOKED', 'EXPIRED'] as $s)<option value="{{ $s }}">{{ __('status.'.$s) }}</option>@endforeach</select>
                                        <input class="input" name="reason" required minlength="3" placeholder="{{ __('admin.reason') }}" aria-label="{{ __('admin.reason') }}"><button class="btn btn-ghost btn-sm">{{ __('app.save') }}</button></form>
                                </div></details>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="6" class="muted">{{ __('app.no_results') }}</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $players->links() }}</div>
</x-layouts.portal>
