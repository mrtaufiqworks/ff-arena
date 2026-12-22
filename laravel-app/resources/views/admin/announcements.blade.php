<x-layouts.portal :title="__('nav.announcements')">
    <x-page-header :title="__('announcements.title')" />
    <form method="POST" action="{{ route('admin.announcements.store') }}" class="card card-pad grid gap-3 md:grid-cols-2 mb-6">@csrf
        <h2 class="text-xl font-bold md:col-span-2">{{ __('announcements.new') }}</h2>
        <div class="field"><label class="label" for="title_en">{{ __('announcements.title_en') }}</label><input class="input" id="title_en" name="title_en" required maxlength="160"></div>
        <div class="field"><label class="label" for="title_ms">{{ __('announcements.title_ms') }}</label><input class="input" id="title_ms" name="title_ms" maxlength="160"></div>
        <div class="field"><label class="label" for="body_en">{{ __('announcements.body_en') }}</label><textarea class="textarea" id="body_en" name="body_en" rows="5" required maxlength="5000"></textarea></div>
        <div class="field"><label class="label" for="body_ms">{{ __('announcements.body_ms') }}</label><textarea class="textarea" id="body_ms" name="body_ms" rows="5" maxlength="5000"></textarea></div>
        <div class="field"><label class="label" for="audience">{{ __('announcements.audience') }}</label><select class="select" id="audience" name="audience">@foreach (['PUBLIC', 'CAPTAINS', 'STAFF'] as $a)<option value="{{ $a }}">{{ __('announcements.aud_'.$a) }}</option>@endforeach</select></div>
        <label class="flex items-center gap-2 self-end pb-3"><input type="checkbox" name="publish" value="1" class="h-5 w-5"> {{ __('announcements.publish_now') }}</label>
        <p class="hint md:col-span-2">{{ __('announcements.no_auto_translate') }}</p>
        <div class="md:col-span-2"><button class="btn btn-primary">{{ __('app.save') }}</button></div>
    </form>
    <div class="space-y-3">
        @forelse ($items as $a)
            <article class="card card-pad">
                <div class="flex flex-wrap justify-between gap-2"><div><h3 class="text-lg font-bold">{{ $a->title_en }}</h3>@if ($a->title_ms)<p class="subtle text-sm" lang="ms">{{ $a->title_ms }}</p>@endif</div>
                    <div class="flex items-center gap-2"><span class="badge badge-neutral">{{ __('announcements.aud_'.$a->audience) }}</span><span class="badge {{ $a->published_at ? 'badge-ok' : 'badge-warn' }}">{{ $a->published_at ? __('competition.published') : __('status.DRAFT') }}</span></div></div>
                <p class="mt-2 text-sm whitespace-pre-line">{{ \Illuminate\Support\Str::limit($a->body_en, 400) }}</p>
                <div class="mt-3 flex flex-wrap gap-2">
                    <form method="POST" action="{{ route('admin.announcements.publish', $a) }}">@csrf<input type="hidden" name="publish" value="{{ $a->published_at ? 0 : 1 }}"><button class="btn btn-ghost btn-sm">{{ $a->published_at ? __('announcements.unpublish') : __('announcements.publish') }}</button></form>
                    <details><summary class="btn btn-ghost btn-sm list-none cursor-pointer">{{ __('app.edit') }}</summary>
                        <form method="POST" action="{{ route('admin.announcements.update', $a) }}" class="mt-2 grid gap-2 md:grid-cols-2">@csrf @method('PUT')
                            <input class="input" name="title_en" value="{{ $a->title_en }}" required aria-label="{{ __('announcements.title_en') }}"><input class="input" name="title_ms" value="{{ $a->title_ms }}" aria-label="{{ __('announcements.title_ms') }}">
                            <textarea class="textarea" name="body_en" rows="4" required aria-label="{{ __('announcements.body_en') }}">{{ $a->body_en }}</textarea><textarea class="textarea" name="body_ms" rows="4" aria-label="{{ __('announcements.body_ms') }}">{{ $a->body_ms }}</textarea>
                            <select class="select" name="audience" aria-label="{{ __('announcements.audience') }}">@foreach (['PUBLIC', 'CAPTAINS', 'STAFF'] as $au)<option value="{{ $au }}" @selected($a->audience === $au)>{{ __('announcements.aud_'.$au) }}</option>@endforeach</select>
                            <button class="btn btn-primary btn-sm">{{ __('app.save') }}</button></form></details>
                    <form method="POST" action="{{ route('admin.announcements.destroy', $a) }}" data-confirm="{{ __('announcements.confirm_delete') }}">@csrf @method('DELETE')<button class="btn btn-danger btn-sm">{{ __('app.remove') }}</button></form>
                </div>
            </article>
        @empty
            <p class="card card-pad muted">{{ __('app.none_yet') }}</p>
        @endforelse
    </div>
    <div class="mt-4">{{ $items->links() }}</div>
</x-layouts.portal>
