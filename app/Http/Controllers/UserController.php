<?php

namespace App\Http\Controllers;

use App\Models\Payment;
use App\Models\Quotation;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

/**
 * User accounts (admins only). Accounts are deactivated, never deleted, so the history of who
 * created, accepted, dispatched or was paid stays intact.
 */
class UserController extends Controller
{
    public function index(Request $request): View
    {
        $search = mb_substr($request->string('search')->trim()->value(), 0, 100);
        $role = array_key_exists($request->input('role'), User::ROLES) ? $request->input('role') : null;
        $status = in_array($request->input('status'), ['active', 'inactive'], true) ? $request->input('status') : null;

        $users = User::query()
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%")))
            ->when($role, fn ($q) => $q->where('role', $role))
            ->when($status, fn ($q) => $q->where('is_active', $status === 'active'))
            ->orderByDesc('is_active')->orderBy('name')->orderBy('id')
            ->fastPaginate();

        $counts = User::selectRaw('role, SUM(CASE WHEN is_active = 1 THEN 1 ELSE 0 END) AS active, COUNT(*) AS total')
            ->groupBy('role')->toBase()->get()->keyBy('role');

        // Invite links not used yet (waiting or expired), newest first.
        $invites = \App\Models\UserInvitation::pending()->with('inviter:id,name')
            ->orderByDesc('id')
            ->fastPaginate(\App\Support\Pagination::perPage(10), 'invites_page');

        return view('users.index', compact('users', 'search', 'role', 'status', 'counts', 'invites'));
    }

    public function create(): View
    {
        return view('users.create', ['user' => new User(['role' => 'staff', 'is_active' => true])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request, null);

        $user = new User;
        $user->forceFill([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => $data['password'],
            'role' => $data['role'],
            'is_active' => $request->boolean('is_active'),
            'email_verified_at' => now(),
        ])->save();

        $this->log($request, 'User created', $user, ['role' => $user->role]);

        return redirect()->route('users.index')->with('success', "{$user->name} can now log in as {$user->roleLabel()}.");
    }

    public function edit(User $user): View
    {
        $activity = [
            'quotations' => Quotation::withTrashed()->where('created_by', $user->id)->count(),
            'accepted' => Quotation::withTrashed()->where('accepted_by', $user->id)->count(),
            'payments' => Payment::where('recorded_by', $user->id)->count(),
            'movements' => DB::table('bed_movements')->where('created_by', $user->id)->count(),
        ];

        $logins = \App\Models\LoginLog::where('user_id', $user->id)->latest('created_at')->latest('id')->limit(8)->get();

        return view('users.edit', compact('user', 'activity', 'logins'));
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $data = $this->validated($request, $user);
        $active = $request->boolean('is_active');
        $isSelf = $request->user()->is($user);

        // Never lock yourself out, and always keep at least one active admin.
        if ($isSelf && ($data['role'] !== 'admin' || ! $active)) {
            return back()->withInput()->with('error', 'You cannot remove your own admin access or deactivate yourself. Ask another admin.');
        }
        $losesAdmin = $user->isAdmin() && $user->is_active && ($data['role'] !== 'admin' || ! $active);
        if ($losesAdmin && User::otherActiveAdmins($user->id) === 0) {
            return back()->withInput()->with('error', "{$user->name} is the only active admin. Make someone else an admin first.");
        }

        $before = ['role' => $user->roleKey(), 'is_active' => (bool) $user->is_active, 'email' => $user->email];
        $user->forceFill([
            'name' => $data['name'],
            'email' => $data['email'],
            'role' => $data['role'],
            'is_active' => $active,
        ]);
        $passwordReset = filled($data['password'] ?? null);
        if ($passwordReset) {
            $user->password = $data['password'];
        }
        $user->save();

        // A new password or a deactivation signs the person out everywhere (other browsers, "remember me").
        $signOut = $passwordReset || ($before['is_active'] && ! $active) || $before['role'] !== $user->role;
        if ($signOut && ! $isSelf) {
            $this->signOutEverywhere($user);
        }

        $changes = array_filter([
            'role' => $before['role'] !== $user->role ? "{$before['role']} → {$user->role}" : null,
            'status' => $before['is_active'] !== $user->is_active ? ($user->is_active ? 'reactivated' : 'deactivated') : null,
            'email' => $before['email'] !== $user->email ? 'changed' : null,
            'password' => $passwordReset ? 'reset by admin' : null,
        ]);
        $this->log($request, 'User updated', $user, $changes);

        $message = match (true) {
            $before['is_active'] && ! $user->is_active => "{$user->name} is deactivated and has been signed out.",
            ! $before['is_active'] && $user->is_active => "{$user->name} is active again.",
            $passwordReset => "{$user->name}'s password was reset. Give them the new password; they were signed out.",
            default => "{$user->name} updated.",
        };

        return redirect()->route('users.index')->with('success', $message);
    }

    private function validated(Request $request, ?User $user): array
    {
        $request->merge(['email' => Str::lower(trim((string) $request->input('email')))]);

        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user?->id)],
            'role' => ['required', Rule::in(array_keys(User::ROLES))],
            'is_active' => ['nullable', 'boolean'],
            'password' => [$user ? 'nullable' : 'required', 'confirmed', Password::min(8)->letters()->numbers()],
        ], [
            'password.required' => 'Set a password the person will use to log in.',
            'password.confirmed' => 'The two passwords do not match.',
        ]);
    }

    /** End every session of this user and invalidate their "remember me" cookie. */
    private function signOutEverywhere(User $user): void
    {
        $user->forceFill(['remember_token' => Str::random(60)])->save();
        $user->trustedDevices()->delete(); // PIN logins stop working too
        $table = config('session.table', 'sessions');
        if (\Illuminate\Support\Facades\Schema::hasTable($table)) {
            DB::table($table)->where('user_id', $user->id)->delete();
        }
    }

    private function log(Request $request, string $event, User $user, array $changes): void
    {
        Log::channel('security')->info($event, [
            'user_id' => $user->id,
            'by' => $request->user()->id,
            'changes' => $changes,
            'ip' => $request->ip(),
        ]);
    }
}
