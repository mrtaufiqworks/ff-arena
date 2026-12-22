<x-layouts.portal :title="__('nav.backups')">
    <x-page-header :title="__('backups.title')" :subtitle="__('backups.intro')" />
    <form method="POST" action="{{ route('admin.backups.store') }}" class="card card-pad mb-6 flex flex-wrap items-center gap-3">@csrf
        <label class="flex items-center gap-2"><input type="checkbox" name="documents" value="1" class="h-5 w-5"> {{ __('backups.include_documents') }}</label>
        <button class="btn btn-primary">{{ __('backups.create') }}</button>
        <p class="hint w-full">{{ __('backups.location', ['dir' => $dir]) }} {{ __('backups.restore_cli') }}</p>
    </form>
    <div class="table-wrap">
        <table class="table"><thead><tr><th>{{ __('backups.file') }}</th><th>{{ __('admin.time') }}</th><th>{{ __('backups.size') }}</th><th>{{ __('backups.contents') }}</th><th>{{ __('app.actions') }}</th></tr></thead>
            <tbody>@forelse ($backups as $b)
                <tr><td class="font-mono text-xs">{{ $b->filename }}</td><td>{{ $b->created_at->timezone(config('ffarena.display_timezone'))->format('d M Y H:i') }}</td><td>{{ number_format($b->size_bytes / 1024, 0) }} KB</td>
                    <td class="text-xs">DB · {{ ($b->contents['vault'] ?? false) ? 'Vault · ' : '' }}{{ __('backups.docs_n', ['n' => $b->contents['documents'] ?? 0]) }}</td>
                    <td class="flex flex-wrap gap-1"><a class="btn btn-ghost btn-sm" href="{{ route('admin.backups.download', $b) }}">{{ __('admin.download') }}</a>
                        <form method="POST" action="{{ route('admin.backups.verify', $b) }}">@csrf<button class="btn btn-ghost btn-sm">{{ __('backups.verify') }}</button></form>
                        <form method="POST" action="{{ route('admin.backups.destroy', $b) }}" data-confirm="{{ __('backups.confirm_delete') }}">@csrf @method('DELETE')<button class="btn btn-danger btn-sm">{{ __('app.remove') }}</button></form></td></tr>
            @empty<tr><td colspan="5" class="muted">{{ __('app.none_yet') }}</td></tr>@endforelse</tbody></table>
    </div>
</x-layouts.portal>
