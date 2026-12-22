<x-layouts.auth :title="__('auth.forgot')">
    <h1 class="text-3xl font-bold mb-2">{{ __('auth.forgot') }}</h1>
    <p class="muted text-sm mb-4">{{ __('auth.forgot_intro') }}</p>
    <form method="POST" action="{{ route('password.email') }}" class="space-y-4">
        @csrf
        <div class="field">
            <label class="label" for="email">{{ __('fields.email') }}</label>
            <input class="input" id="email" name="email" type="email" autocomplete="email" required>
        </div>
        <x-turnstile />
        <button class="btn btn-primary w-full" type="submit">{{ __('auth.send_reset') }}</button>
    </form>
    <p class="mt-4 text-sm"><a class="underline" href="{{ route('login') }}">{{ __('auth.back_to_login') }}</a></p>
</x-layouts.auth>
