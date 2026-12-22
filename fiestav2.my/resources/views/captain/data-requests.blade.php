<x-layouts.portal :title="__('nav.data_requests')">
    <x-page-header :title="__('privacy.requests_title')" :subtitle="__('privacy.requests_intro')" />
    <form method="POST" action="{{ route('captain.data_requests.store') }}" class="card card-pad grid gap-3 md:grid-cols-2 max-w-3xl mb-6">@csrf
        <div class="field"><label class="label" for="type">{{ __('admin.type') }}</label><select class="select" id="type" name="type">@foreach (['ACCESS', 'CORRECTION', 'DELETION'] as $ty)<option value="{{ $ty }}">{{ __('privacy.type_'.$ty) }}</option>@endforeach</select></div>
        <div class="field"><label class="label" for="player_id">{{ __('privacy.subject') }}</label><select class="select" id="player_id" name="player_id"><option value="">{{ __('privacy.subject_me') }}</option>@foreach ($players as $p)<option value="{{ $p->id }}">{{ $p->code }}</option>@endforeach</select></div>
        <div class="field md:col-span-2"><label class="label" for="details">{{ __('privacy.details') }}</label><textarea class="textarea" id="details" name="details" rows="4" required minlength="10" maxlength="2000"></textarea><x-error for="details" /></div>
        <div><button class="btn btn-primary">{{ __('privacy.submit_request') }}</button></div>
    </form>
    <ul class="grid gap-3">
        @forelse ($requests as $r)
            <li class="card card-pad"><div class="flex flex-wrap justify-between gap-2"><strong>{{ __('privacy.type_'.$r->type) }}{{ $r->player ? ' · '.$r->player->code : '' }}</strong><span class="badge badge-info">{{ __('privacy.st_'.$r->status) }}</span></div>
                <p class="text-sm mt-1 whitespace-pre-line">{{ $r->details }}</p>@if ($r->response)<p class="alert alert-info mt-2 text-sm whitespace-pre-line">{{ $r->response }}</p>@endif</li>
        @empty
            <li class="card card-pad muted">{{ __('app.none_yet') }}</li>
        @endforelse
    </ul>
</x-layouts.portal>
