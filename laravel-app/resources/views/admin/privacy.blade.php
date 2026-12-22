<x-layouts.portal :title="__('nav.privacy_admin')">
    <x-page-header :title="__('privacy.retention_title')" :subtitle="__('privacy.retention_intro')" />
    <section class="card card-pad mb-6 space-y-3">
        <p>{{ __('privacy.due_on', ['date' => $due->timezone($t->timezone)->format('d M Y'), 'days' => $t->setting('retention_days_after_event')]) }}
            <span class="badge {{ $isDue ? 'badge-warn' : 'badge-neutral' }}">{{ $isDue ? __('privacy.due_now') : __('privacy.not_yet') }}</span></p>
        <dl class="grid grid-cols-2 gap-3 sm:grid-cols-4">@foreach ($preview as $k => $v)<div class="stat"><dt class="stat-label">{{ __('privacy.p_'.$k) }}</dt><dd class="stat-value">{{ $v }}</dd></div>@endforeach</dl>
        <div class="alert alert-warn text-sm">{{ __('privacy.purge_warning') }}</div>
        <form method="POST" action="{{ route('admin.privacy.purge') }}" class="flex flex-wrap items-end gap-2" data-confirm="{{ __('privacy.confirm_purge') }}">@csrf
            <div class="field"><label class="label" for="confirm">{{ __('privacy.type_to_confirm', ['text' => 'DELETE '.$t->edition]) }}</label><input class="input" id="confirm" name="confirm" required autocomplete="off"></div>
            @unless ($isDue)<label class="flex items-center gap-2 text-sm pb-3"><input type="checkbox" name="early" value="1" class="h-5 w-5"> {{ __('privacy.early') }}</label>@endunless
            <button class="btn btn-danger">{{ __('privacy.purge_edition') }}</button>
        </form>
    </section>
    <section class="card card-pad">
        <h2 class="text-xl font-bold mb-2">{{ __('privacy.individual') }}</h2>
        <p class="hint mb-3">{{ __('privacy.individual_hint') }}</p>
        <div class="table-wrap"><table class="table"><thead><tr><th>{{ __('player.id') }}</th><th>{{ __('nav.teams') }}</th><th>{{ __('fields.status') }}</th><th>{{ __('app.actions') }}</th></tr></thead><tbody>
            @foreach ($players as $p)
                <tr><td>{{ $p->code }}</td><td>{{ $p->team->name }}</td><td><x-status :value="$p->status" /></td>
                    <td class="flex flex-wrap gap-1"><a class="btn btn-ghost btn-sm" href="{{ route('admin.privacy.export_player', $p) }}">{{ __('privacy.export_data') }}</a>
                        <details><summary class="btn btn-danger btn-sm list-none cursor-pointer">{{ __('privacy.delete_data') }}</summary>
                            <form method="POST" action="{{ route('admin.privacy.purge_player', $p) }}" class="mt-2 grid gap-1 min-w-[16rem]">@csrf
                                <input class="input" name="reason" required minlength="5" placeholder="{{ __('admin.reason') }}" aria-label="{{ __('admin.reason') }}">
                                <input class="input" name="confirm" required placeholder="{{ __('privacy.type_to_confirm', ['text' => $p->code]) }}" aria-label="{{ __('privacy.type_to_confirm', ['text' => $p->code]) }}">
                                <button class="btn btn-danger btn-sm">{{ __('privacy.delete_data') }}</button></form></details></td></tr>
            @endforeach
        </tbody></table></div>
    </section>
</x-layouts.portal>
