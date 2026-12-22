<x-layouts.portal :title="__('nav.teams')">
    <x-page-header :title="__('admin.teams_title')" />
    <form method="GET" class="card card-pad mb-4 grid gap-3 sm:grid-cols-4" role="search">
        <div class="field sm:col-span-2"><label class="label" for="q">{{ __('app.search') }}</label><input class="input" id="q" name="q" value="{{ request('q') }}" placeholder="{{ __('admin.search_team') }}"></div>
        <div class="field"><label class="label" for="status">{{ __('fields.status') }}</label>
            <select class="select" id="status" name="status"><option value="">{{ __('app.all') }}</option>@foreach (\App\Enums\TeamStatus::cases() as $s)<option value="{{ $s->value }}" @selected(request('status') === $s->value)>{{ $s->label() }}</option>@endforeach</select></div>
        <div class="field"><label class="label" for="payment">{{ __('captain.payment_status') }}</label>
            <select class="select" id="payment" name="payment"><option value="">{{ __('app.all') }}</option>@foreach (\App\Enums\PaymentStatus::cases() as $s)<option value="{{ $s->value }}" @selected(request('payment') === $s->value)>{{ $s->label() }}</option>@endforeach</select></div>
        <div class="sm:col-span-4 flex gap-2"><button class="btn btn-primary btn-sm">{{ __('app.filter') }}</button><a class="btn btn-ghost btn-sm" href="{{ route('admin.teams.index') }}">{{ __('app.reset') }}</a></div>
    </form>
    <div class="table-wrap">
        <table class="table">
            <thead><tr>
                <th scope="col"><a href="{{ request()->fullUrlWithQuery(['sort' => 'code']) }}">{{ __('admin.code') }}</a></th>
                <th scope="col"><a href="{{ request()->fullUrlWithQuery(['sort' => 'name']) }}">{{ __('fields.team_name') }}</a></th>
                <th scope="col">{{ __('fields.school') }}</th><th scope="col">{{ __('fields.status') }}</th><th scope="col">{{ __('captain.payment_status') }}</th>
                <th scope="col">{{ __('nav.players') }}</th><th scope="col">{{ __('nav.squad') }}</th>
                <th scope="col"><a href="{{ request()->fullUrlWithQuery(['sort' => 'submitted_at']) }}">{{ __('admin.submitted') }}</a></th>
            </tr></thead>
            <tbody>
            @forelse ($teams as $t)
                <tr>
                    <td class="whitespace-nowrap"><a class="underline font-semibold" href="{{ route('admin.teams.show', $t) }}">{{ $t->code }}</a></td>
                    <td>{{ $t->name }}</td><td class="text-xs">{{ $t->school?->name }}</td>
                    <td><x-status :value="$t->status" /></td><td><x-status :value="$t->payment_status" /></td>
                    <td>{{ $t->active_players_count }}</td><td>@if ($t->squad)<x-status :value="$t->squad->status" />@endif</td>
                    <td class="whitespace-nowrap text-xs">{{ $t->submitted_at?->timezone(config('ffarena.display_timezone'))->format('d M Y H:i') ?? '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="8" class="muted">{{ __('app.no_results') }}</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $teams->links() }}</div>
</x-layouts.portal>
