<x-layouts.portal :title="__('nav.account')">
    <x-page-header :title="__('account.title')" :subtitle="$user->code.' · '.$user->email_hint" />
    <div class="grid gap-6 lg:grid-cols-2">
        <section class="card card-pad">
            <h2 class="text-2xl font-bold mb-3">{{ __('account.change_password') }}</h2>
            <form method="POST" action="{{ route('account.password') }}" class="space-y-3">@csrf
                <div class="field"><label class="label" for="current_password">{{ __('fields.current_password') }}</label><input class="input" id="current_password" name="current_password" type="password" autocomplete="current-password" required><x-error for="current_password" /></div>
                <div class="field"><label class="label" for="password">{{ __('fields.new_password') }}</label><input class="input" id="password" name="password" type="password" autocomplete="new-password" required>
                    <p class="hint">{{ $user->requiresMfa() ? __('auth.password_hint_staff') : __('auth.password_hint') }}</p><x-error for="password" /></div>
                <div class="field"><label class="label" for="password_confirmation">{{ __('fields.password_confirm') }}</label><input class="input" id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" required></div>
                <button class="btn btn-primary">{{ __('account.update_password') }}</button>
            </form>
        </section>
        <section class="card card-pad space-y-3">
            <h2 class="text-2xl font-bold">{{ __('account.security') }}</h2>
            <p class="text-sm">{{ __('account.mfa_status') }}: <strong>{{ $user->mfaEnabled() ? __('app.enabled') : __('app.disabled') }}</strong></p>
            @if (! $user->mfaEnabled())
                <a class="btn btn-ghost" href="{{ route('mfa.setup') }}">{{ __('account.enable_mfa') }}</a>
            @elseif (! $user->requiresMfa())
                <form method="POST" action="{{ route('mfa.disable') }}" class="flex flex-wrap gap-2 items-end">@csrf
                    <div class="field"><label class="label" for="cp2">{{ __('fields.current_password') }}</label><input class="input" id="cp2" name="current_password" type="password" required></div>
                    <button class="btn btn-danger">{{ __('account.disable_mfa') }}</button></form>
            @else
                <p class="hint">{{ __('auth.mfa_required_for_role') }}</p>
            @endif
            <div class="pt-2"><p class="label mb-2">{{ __('app.preferences') }}</p><x-prefs /></div>
        </section>
        <section class="card card-pad lg:col-span-2">
            <div class="flex items-center justify-between mb-3"><h2 class="text-2xl font-bold">{{ __('nav.notifications') }}</h2>
                <form method="POST" action="{{ route('account.notifications.read') }}">@csrf<button class="btn btn-ghost btn-sm">{{ __('account.mark_read') }}</button></form></div>
            <ul class="divide-y divide-[var(--line)]">
                @forelse ($notifications as $n)
                    @php $d = $n->data; @endphp
                    <li class="py-3 {{ $n->read_at ? '' : 'font-semibold' }}">
                        <p>{{ __('notices.'.$d['key'].'.subject', $d['params'] ?? []) }}</p>
                        <p class="text-sm muted font-normal">{{ __('notices.'.$d['key'].'.body', $d['params'] ?? []) }}</p>
                        <p class="subtle text-xs font-normal">{{ $n->created_at->timezone(config('ffarena.display_timezone'))->format('d M Y H:i') }}</p>
                    </li>
                @empty
                    <li class="py-3 muted">{{ __('app.none_yet') }}</li>
                @endforelse
            </ul>
        </section>
    </div>
</x-layouts.portal>
