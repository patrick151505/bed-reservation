<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\LoginLog;
use App\Models\User;
use App\Models\UserInvitation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** The page behind an invite link: the invited person sets their name and password. */
class InviteController extends Controller
{
    public function show(string $token): View|Response
    {
        $invite = UserInvitation::findUsable($token);
        if (! $invite) {
            return response()->view('auth.invite', ['invite' => null, 'token' => null], 410);
        }

        return view('auth.invite', ['invite' => $invite, 'token' => $token]);
    }

    public function store(Request $request, string $token): RedirectResponse|Response
    {
        if (Auth::check()) {
            return redirect()->route('invite.show', $token);
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'password' => ['required', 'confirmed', Password::min(8)->letters()->numbers()],
        ], [
            'password.confirmed' => 'The two passwords do not match.',
        ]);

        $user = DB::transaction(function () use ($token, $data) {
            $invite = UserInvitation::whereKey(UserInvitation::findUsable($token)?->id)->lockForUpdate()->first();
            if (! $invite || ! $invite->isUsable() || User::where('email', $invite->email)->exists()) {
                return null;
            }

            $user = new User;
            $user->forceFill([
                'name' => $data['name'],
                'email' => $invite->email,
                'password' => $data['password'],
                'role' => $invite->role,
                'is_active' => true,
                'email_verified_at' => now(),
                'last_login_at' => now(),
            ])->save();

            $invite->forceFill(['accepted_at' => now(), 'user_id' => $user->id])->save();

            return $user;
        });

        if (! $user) {
            return response()->view('auth.invite', ['invite' => null, 'token' => null], 410);
        }

        Auth::login($user);
        $request->session()->regenerate();
        LoginLog::record('invited', $request, $user);
        Log::channel('security')->info('Invite accepted', ['user_id' => $user->id, 'role' => $user->role, 'ip' => $request->ip()]);

        return redirect()->route('dashboard')->with('success', "Welcome, {$user->name}! Your account is ready.");
    }
}
