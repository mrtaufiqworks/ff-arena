<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Role as RoleEnum;
use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Auth\AccountService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;

/** Staff account management — Super Admin only (spec §6.1). */
class UserController extends Controller
{
    public function index(Request $request)
    {
        $q = User::with('roles');
        if ($role = $request->query('role')) {
            $q->whereHas('roles', fn ($r) => $r->where('name', $role));
        }
        if ($s = trim((string) $request->query('q'))) {
            $q->where('code', 'like', '%'.addcslashes(strtoupper($s), '%_').'%');
        }

        return view('admin.users', ['users' => $q->orderBy('code')->paginate(40)->withQueryString()]);
    }

    public function store(Request $request, AccountService $accounts)
    {
        $data = $request->validate([
            'full_name' => 'required|string|max:150', 'email' => 'required|string|max:254', 'phone' => 'required|string|max:20',
            'role' => 'required|in:ADMIN,MARSHAL',
            'password' => ['required', 'confirmed', Password::min(12)->mixedCase()->numbers()->symbols()],
        ]);
        $user = $accounts->createStaff($data, $data['password'], RoleEnum::from($data['role']));

        return back()->with('status', __('admin.staff_created', ['code' => $user->code]));
    }

    public function setStatus(Request $request, User $user, AuditLogger $audit, AccountService $accounts)
    {
        $status = $request->validate(['status' => 'required|in:ACTIVE,SUSPENDED'])['status'];
        abort_if($user->id === $request->user()->id, 422, __('admin.cannot_change_self'));
        $before = $user->status;
        $user->forceFill(['status' => $status])->save();
        if ($status === 'SUSPENDED') {
            $accounts->revokeSessions($user);
        }
        $audit->log('user.status_changed', 'user', $user->id, ['status' => $before], ['status' => $status]);

        return back()->with('status', __('admin.user_updated'));
    }

    public function setRole(Request $request, User $user, AuditLogger $audit)
    {
        $role = $request->validate(['role' => 'required|in:ADMIN,MARSHAL'])['role'];
        abort_if($user->hasRole('CAPTAIN') || $user->hasRole('SUPER_ADMIN') || $user->id === $request->user()->id, 422, __('admin.role_change_not_allowed'));
        $before = $user->roleNames()->all();
        $user->roles()->sync([Role::where('name', $role)->value('id')]);
        $user->forceFill(['session_version' => $user->session_version + 1])->save();
        $audit->log('user.role_changed', 'user', $user->id, ['roles' => $before], ['roles' => [$role]]);

        return back()->with('status', __('admin.user_updated'));
    }

    public function revokeSessions(User $user, AccountService $accounts)
    {
        $accounts->revokeSessions($user);

        return back()->with('status', __('admin.sessions_revoked'));
    }

    public function resetMfa(User $user, \App\Services\Auth\MfaService $mfa, AccountService $accounts)
    {
        $mfa->disable($user);
        $accounts->revokeSessions($user);

        return back()->with('status', __('admin.mfa_reset'));
    }
}
