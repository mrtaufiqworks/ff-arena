<x-layouts.auth :title="__('auth.login_title')">
    <h1 class="text-3xl font-bold mb-4">{{ __('auth.login_title') }}</h1>
    <form method="POST" action="{{ route('login') }}" class="space-y-4" novalidate>
        @csrf
        <div class="field">
            <label class="label" for="email">{{ __('fields.email') }}</label>
            <input class="input" id="email" name="email" type="email" autocomplete="username" value="{{ old('email') }}" required autofocus @error('email') aria-invalid="true" aria-describedby="email-error" @enderror>
            <x-error for="email" />
        </div>
        <div class="field">
            <label class="label" for="password">{{ __('fields.password') }}</label>
            <input class="input" id="password" name="password" type="password" autocomplete="current-password" required>
        </div>
        <x-turnstile />
        <button class="btn btn-primary w-full" type="submit">{{ __('auth.login') }}</button>
    </form>
    <div class="mt-4 flex flex-wrap justify-between gap-2 text-sm">
        <a class="underline" href="{{ route('password.request') }}">{{ __('auth.forgot') }}</a>
        <a class="underline" href="{{ route('register') }}">{{ __('auth.register_captain') }}</a>
    </div>
</x-layouts.auth>
