<x-layouts.auth :title="__('auth.reauth_title')">
    <h1 class="text-3xl font-bold mb-2">{{ __('auth.reauth_title') }}</h1>
    <p class="muted text-sm mb-4">{{ __('auth.reauth_intro') }}</p>
    <form method="POST" action="{{ route('reauth.confirm') }}" class="space-y-3">
        @csrf
        <div class="field">
            <label class="label" for="password">{{ __('fields.password') }}</label>
            <input class="input" id="password" name="password" type="password" autocomplete="current-password" required autofocus>
            <x-error for="password" />
        </div>
        @if (auth()->user()->mfaEnabled())
            <div class="field">
                <label class="label" for="code">{{ __('auth.mfa_code') }}</label>
                <input class="input" id="code" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="20" required>
            </div>
        @endif
        <button class="btn btn-primary w-full" type="submit">{{ __('auth.confirm') }}</button>
    </form>
</x-layouts.auth>
