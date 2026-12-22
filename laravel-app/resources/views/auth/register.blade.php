<x-layouts.auth :title="__('auth.register_title')">
    <h1 class="text-3xl font-bold">{{ __('auth.register_title') }}</h1>
    <p class="muted text-sm mt-1 mb-4">{{ __('auth.register_intro') }}</p>
    <form method="POST" action="{{ route('register') }}" class="space-y-4" data-preserve novalidate>
        @csrf
        <div class="field">
            <label class="label" for="full_name">{{ __('fields.full_name') }}<span class="req">*</span></label>
            <input class="input input-upper" id="full_name" name="full_name" data-format="upper" autocomplete="name" value="{{ old('full_name') }}" required maxlength="150" data-sensitive>
            <x-error for="full_name" />
        </div>
        <div class="field">
            <label class="label" for="email">{{ __('fields.email') }}<span class="req">*</span></label>
            <input class="input" id="email" name="email" type="email" autocomplete="email" value="{{ old('email') }}" required data-sensitive>
            <x-error for="email" />
        </div>
        <div class="field">
            <label class="label" for="phone">{{ __('fields.phone') }}<span class="req">*</span></label>
            <input class="input" id="phone" name="phone" type="tel" inputmode="tel" data-format="phone" autocomplete="tel" placeholder="012-3456789" value="{{ old('phone') }}" required data-sensitive>
            <x-error for="phone" />
        </div>
        <div class="field">
            <label class="label" for="password">{{ __('fields.password') }}<span class="req">*</span></label>
            <input class="input" id="password" name="password" type="password" autocomplete="new-password" required aria-describedby="pw-hint">
            <p id="pw-hint" class="hint">{{ __('auth.password_hint') }}</p>
            <x-error for="password" />
        </div>
        <div class="field">
            <label class="label" for="password_confirmation">{{ __('fields.password_confirm') }}<span class="req">*</span></label>
            <input class="input" id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" required>
        </div>
        <label class="flex items-start gap-2 text-sm">
            <input type="checkbox" name="consent" value="1" class="mt-1 h-5 w-5" required @checked(old('consent'))>
            <span>{!! __('auth.consent_text', ['privacy' => '<a class="underline" href="'.e(route('public.page', 'privacy')).'">'.e(__('nav.privacy')).'</a>', 'terms' => '<a class="underline" href="'.e(route('public.page', 'terms')).'">'.e(__('nav.terms')).'</a>']) !!}</span>
        </label>
        <x-error for="consent" />
        <x-turnstile />
        <button class="btn btn-primary w-full" type="submit">{{ __('auth.register') }}</button>
    </form>
    <p class="mt-4 text-sm"><a class="underline" href="{{ route('login') }}">{{ __('auth.have_account') }}</a></p>
</x-layouts.auth>
