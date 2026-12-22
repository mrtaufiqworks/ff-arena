<x-layouts.auth :title="__('auth.mfa_challenge_title')">
    <h1 class="text-3xl font-bold mb-2">{{ __('auth.mfa_challenge_title') }}</h1>
    <p class="muted text-sm mb-4">{{ __('auth.mfa_challenge_intro') }}</p>
    <form method="POST" action="{{ route('mfa.verify') }}" class="space-y-3">
        @csrf
        <div class="field">
            <label class="label" for="code">{{ __('auth.mfa_code_or_recovery') }}</label>
            <input class="input text-center tracking-[.2em]" id="code" name="code" autocomplete="one-time-code" maxlength="20" required autofocus>
            <x-error for="code" />
        </div>
        <button class="btn btn-primary w-full" type="submit">{{ __('auth.verify') }}</button>
    </form>
    <form method="POST" action="{{ route('logout') }}" class="mt-3">@csrf<button class="btn btn-ghost w-full">{{ __('nav.logout') }}</button></form>
</x-layouts.auth>
