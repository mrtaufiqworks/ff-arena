<x-layouts.portal :title="__('nav.data_requests')">
    <x-page-header :title="__('privacy.requests_title')" />
    <ul class="grid gap-3">
        @forelse ($requests as $r)
            <li class="card card-pad space-y-2">
                <div class="flex flex-wrap justify-between gap-2"><strong>{{ __('privacy.type_'.$r->type) }} · {{ $r->requester?->code }}{{ $r->player ? ' · '.$r->player->code.' ('.$r->player->team->name.')' : '' }}</strong>
                    <span class="badge badge-info">{{ __('privacy.st_'.$r->status) }}</span></div>
                <p class="text-sm whitespace-pre-line">{{ $r->details }}</p>
                @if ($r->player)
                    <div class="flex flex-wrap gap-2"><a class="btn btn-ghost btn-sm" href="{{ route('admin.privacy.export_player', $r->player) }}">{{ __('privacy.export_data') }}</a>
                        <a class="btn btn-ghost btn-sm" href="{{ route('admin.players.show', $r->player) }}">{{ __('admin.review') }}</a></div>
                @endif
                <form method="POST" action="{{ route('admin.data_requests.respond', $r) }}" class="grid gap-2 md:grid-cols-[1fr_auto_auto]">@csrf
                    <textarea class="textarea" name="response" rows="2" required minlength="5" aria-label="{{ __('privacy.response') }}" placeholder="{{ __('privacy.response') }}">{{ $r->response }}</textarea>
                    <select class="select" name="status" aria-label="{{ __('fields.status') }}">@foreach (['IN_PROGRESS', 'COMPLETED', 'REJECTED'] as $st)<option value="{{ $st }}" @selected($r->status === $st)>{{ __('privacy.st_'.$st) }}</option>@endforeach</select>
                    <button class="btn btn-primary">{{ __('app.save') }}</button></form>
            </li>
        @empty
            <li class="card card-pad muted">{{ __('app.none_yet') }}</li>
        @endforelse
    </ul>
    <div class="mt-4">{{ $requests->links() }}</div>
</x-layouts.portal>
