<x-layouts.auth :title="__('auth.reset_title')">
    <h1 class="text-3xl font-bold mb-4">{{ __('auth.reset_title') }}</h1>
    <form method="POST" action="{{ route('password.update') }}" class="space-y-4">
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">
        <div class="field">
            <label class="label" for="password">{{ __('fields.new_password') }}</label>
            <input class="input" id="password" name="password" type="password" autocomplete="new-password" required>
            <p class="hint">{{ __('auth.password_hint') }}</p>
            <x-error for="password" />
        </div>
        <div class="field">
            <label class="label" for="password_confirmation">{{ __('fields.password_confirm') }}</label>
            <input class="input" id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" required>
        </div>
        <button class="btn btn-primary w-full" type="submit">{{ __('auth.reset_button') }}</button>
    </form>
</x-layouts.auth>
