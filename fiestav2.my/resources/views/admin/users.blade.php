<x-layouts.portal :title="__('nav.users')">
    <x-page-header :title="__('admin.users_title')" />
    <details class="card card-pad mb-6 max-w-3xl">
        <summary class="cursor-pointer font-semibold">{{ __('admin.create_staff') }}</summary>
        <form method="POST" action="{{ route('admin.users.store') }}" class="mt-4 grid gap-3 sm:grid-cols-2" novalidate>@csrf
            <div class="field sm:col-span-2"><label class="label" for="full_name">{{ __('fields.full_name') }}</label><input class="input input-upper" id="full_name" name="full_name" data-format="upper" required></div>
            <div class="field"><label class="label" for="email">{{ __('fields.email') }}</label><input class="input" id="email" name="email" type="email" required></div>
            <div class="field"><label class="label" for="phone">{{ __('fields.phone') }}</label><input class="input" id="phone" name="phone" data-format="phone" required></div>
            <div class="field"><label class="label" for="role">{{ __('admin.role') }}</label><select class="select" id="role" name="role"><option value="MARSHAL">{{ __('roles.MARSHAL') }}</option><option value="ADMIN">{{ __('roles.ADMIN') }}</option></select></div>
            <div></div>
            <div class="field"><label class="label" for="password">{{ __('fields.password') }}</label><input class="input" id="password" name="password" type="password" autocomplete="new-password" required><p class="hint">{{ __('auth.password_hint_staff') }}</p></div>
            <div class="field"><label class="label" for="password_confirmation">{{ __('fields.password_confirm') }}</label><input class="input" id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" required></div>
            <div class="sm:col-span-2"><button class="btn btn-primary">{{ __('admin.create') }}</button></div>
        </form>
    </details>
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>{{ __('admin.code') }}</th><th>{{ __('fields.email') }}</th><th>{{ __('admin.role') }}</th><th>{{ __('fields.status') }}</th><th>MFA</th><th>{{ __('admin.last_login') }}</th><th>{{ __('app.actions') }}</th></tr></thead>
            <tbody>
            @foreach ($users as $u)
                <tr>
                    <td>{{ $u->code }}</td><td class="font-mono text-xs">{{ $u->email_hint }}</td>
                    <td>{{ $u->roles->pluck('name')->map(fn ($r) => __('roles.'.$r))->implode(', ') }}</td>
                    <td><x-status :value="$u->status" /></td><td>{{ $u->mfaEnabled() ? '✓' : '—' }}</td>
                    <td class="text-xs">{{ $u->last_login_at?->timezone(config('ffarena.display_timezone'))->format('d M Y H:i') ?? '—' }}</td>
                    <td>
                        @if ($u->id !== auth()->id())
                            <div class="flex flex-wrap gap-1">
                                <form method="POST" action="{{ route('admin.users.status', $u) }}" data-confirm="{{ __('admin.confirm_status') }}">@csrf<input type="hidden" name="status" value="{{ $u->status === 'ACTIVE' ? 'SUSPENDED' : 'ACTIVE' }}"><button class="btn btn-ghost btn-sm">{{ $u->status === 'ACTIVE' ? __('admin.suspend') : __('admin.activate') }}</button></form>
                                <form method="POST" action="{{ route('admin.users.revoke', $u) }}">@csrf<button class="btn btn-ghost btn-sm">{{ __('admin.revoke_sessions') }}</button></form>
                                @if ($u->mfaEnabled())<form method="POST" action="{{ route('admin.users.reset_mfa', $u) }}" data-confirm="{{ __('admin.confirm_reset_mfa') }}">@csrf<button class="btn btn-ghost btn-sm">{{ __('admin.reset_mfa') }}</button></form>@endif
                                @if (! $u->hasRole('CAPTAIN') && ! $u->hasRole('SUPER_ADMIN'))
                                    <form method="POST" action="{{ route('admin.users.role', $u) }}" class="flex gap-1">@csrf
                                        <select class="select !min-h-9 !py-1 text-sm" name="role" aria-label="{{ __('admin.role') }}"><option value="MARSHAL" @selected($u->hasRole('MARSHAL'))>{{ __('roles.MARSHAL') }}</option><option value="ADMIN" @selected($u->hasRole('ADMIN'))>{{ __('roles.ADMIN') }}</option></select>
                                        <button class="btn btn-ghost btn-sm">{{ __('app.save') }}</button></form>
                                @endif
                            </div>
                        @endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $users->links() }}</div>
</x-layouts.portal>
