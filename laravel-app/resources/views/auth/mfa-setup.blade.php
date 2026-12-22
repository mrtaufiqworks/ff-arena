<x-layouts.auth :title="__('auth.mfa_setup_title')">
    <h1 class="text-3xl font-bold mb-2">{{ __('auth.mfa_setup_title') }}</h1>
    <p class="muted text-sm mb-4">{{ __('auth.mfa_setup_intro') }}</p>
    <div class="mx-auto w-48 bg-white p-2 rounded" aria-label="{{ __('auth.mfa_qr_alt') }}" role="img">{!! $qr !!}</div>
    <p class="mt-3 text-sm">{{ __('auth.mfa_manual') }}</p>
    <code class="block break-all rounded bg-[var(--surface-2)] p-2 text-sm tracking-wider">{{ trim(chunk_split($secret, 4, ' ')) }}</code>
    <form method="POST" action="{{ route('mfa.enable') }}" class="mt-4 space-y-3">
        @csrf
        <div class="field">
            <label class="label" for="code">{{ __('auth.mfa_code') }}</label>
            <input class="input text-center tracking-[.3em]" id="code" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" required>
            <x-error for="code" />
        </div>
        <button class="btn btn-primary w-full" type="submit">{{ __('auth.mfa_enable') }}</button>
    </form>
</x-layouts.auth>
