<x-layouts.auth :title="__('auth.verify_title')">
    <h1 class="text-3xl font-bold mb-2">{{ __('auth.verify_title') }}</h1>
    <p class="muted mb-4">{{ __('auth.verify_intro') }}</p>
    <form method="POST" action="{{ route('verification.resend') }}">@csrf
        <button class="btn btn-primary w-full" type="submit">{{ __('auth.resend_verification') }}</button>
    </form>
    <form method="POST" action="{{ route('logout') }}" class="mt-3">@csrf
        <button class="btn btn-ghost w-full" type="submit">{{ __('nav.logout') }}</button>
    </form>
</x-layouts.auth>
