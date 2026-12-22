<x-layouts.auth :title="__('auth.mfa_recovery_title')">
    <h1 class="text-3xl font-bold mb-2">{{ __('auth.mfa_recovery_title') }}</h1>
    <div class="alert alert-warn mb-4">{{ __('auth.mfa_recovery_intro') }}</div>
    <ul class="grid grid-cols-2 gap-2 font-mono text-sm">
        @foreach ($codes as $c)<li class="rounded bg-[var(--surface-2)] p-2 text-center">{{ $c }}</li>@endforeach
    </ul>
    <a class="btn btn-primary w-full mt-4" href="{{ route('portal') }}">{{ __('auth.mfa_recovery_done') }}</a>
</x-layouts.auth>
