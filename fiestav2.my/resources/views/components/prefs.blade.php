{{-- Language and theme switchers (keyboard accessible, no JS required). --}}
<div class="flex flex-wrap items-center gap-2 text-sm">
    <form method="POST" action="{{ route('locale.set', app()->getLocale() === 'en' ? 'ms' : 'en') }}" data-locale-switch>
        @csrf
        <button class="btn btn-ghost btn-sm" type="submit" lang="{{ app()->getLocale() === 'en' ? 'ms' : 'en' }}"
                aria-label="{{ __('app.switch_language') }}">{{ app()->getLocale() === 'en' ? 'BM' : 'EN' }}</button>
    </form>
    <details class="relative">
        <summary class="btn btn-ghost btn-sm list-none cursor-pointer" aria-label="{{ __('app.theme') }}">{{ __('app.theme') }}</summary>
        <div class="card absolute right-0 z-30 mt-1 w-40 p-1">
            @foreach (['light', 'dark', 'system'] as $th)
                <form method="POST" action="{{ route('theme.set', $th) }}">@csrf
                    <button class="nav-link w-full" type="submit">{{ __('app.theme_'.$th) }}</button>
                </form>
            @endforeach
        </div>
    </details>
</div>
