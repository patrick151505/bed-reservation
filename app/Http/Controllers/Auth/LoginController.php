<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\LoginLog;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class LoginController extends Controller
{
    public function create(Request $request): View
    {
        // A remembered device asks only for its PIN (unless "Use password instead" was clicked).
        $device = $request->boolean('password') ? null : \App\Models\TrustedDevice::fromRequest($request);

        return view('auth.login', ['device' => $device]);
    }

    public function store(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ]);

        $throttleKey = Str::transliterate(Str::lower($request->input('email')).'|'.$request->ip());
        $ipKey = 'login-ip|'.$request->ip(); // also limits one IP trying many different emails

        $limits = config('security.login');
        $email = Str::lower(trim($request->input('email')));
        $account = User::where('email', $email)->first(); // only to link the log entry; never changes the answer

        $emailLocked = RateLimiter::tooManyAttempts($throttleKey, $limits['per_account']);
        if ($emailLocked || RateLimiter::tooManyAttempts($ipKey, $limits['per_ip'])) {
            $seconds = RateLimiter::availableIn($emailLocked ? $throttleKey : $ipKey);
            Log::channel('security')->warning('Login locked out', ['email' => Str::limit($request->input('email'), 100), 'ip' => $request->ip()]);
            LoginLog::record('locked', $request, $account, $email);

            throw ValidationException::withMessages([
                'email' => "Too many login attempts. Please try again in {$seconds} seconds.",
            ]);
        }

        // Only active accounts may sign in.
        // Emails are stored lower-case, so "Boss@Example.com" signs in too.
        // "Keep me logged in" no longer uses a silent remember cookie: the user sets a PIN for this device instead.
        if (! Auth::attempt(['email' => $email, 'password' => $credentials['password'], 'is_active' => true])) {
            RateLimiter::hit($throttleKey, $limits['account_decay']);
            RateLimiter::hit($ipKey, $limits['ip_decay']);
            // Right password on a deactivated account is logged separately (the message stays the same).
            $blocked = $account && ! $account->is_active && Hash::check($credentials['password'], $account->password);
            LoginLog::record($blocked ? 'inactive' : 'failed', $request, $account, $email);
            // Never log the password.
            Log::channel('security')->notice('Login failed', ['email' => Str::limit($request->input('email'), 100), 'ip' => $request->ip(), 'agent' => Str::limit((string) $request->userAgent(), 150)]);

            throw ValidationException::withMessages([
                'email' => 'These credentials do not match our records.',
            ]);
        }

        RateLimiter::clear($throttleKey);
        $request->session()->regenerate();
        Log::channel('security')->info('Login succeeded', ['user_id' => $request->user()->id, 'ip' => $request->ip()]);
        LoginLog::record('success', $request, $request->user());

        $request->user()->forceFill(['last_login_at' => now()])->save();

        if ($request->boolean('remember')) {
            $request->session()->put(PinController::SETUP_PENDING, true);

            return redirect()->route('pin.setup');
        }

        return redirect()->intended(route('dashboard'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        if ($request->user()) {
            LoginLog::record('logout', $request, $request->user());
        }
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
