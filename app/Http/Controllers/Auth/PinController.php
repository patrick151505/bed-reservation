<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\LoginLog;
use App\Models\TrustedDevice;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * 6-digit PIN for "Keep me logged in":
 * - after a password login with the box ticked, the user sets a PIN for this browser (setup);
 * - next time the login page asks only for that PIN (unlock).
 */
class PinController extends Controller
{
    public const SETUP_PENDING = 'pin_setup_pending';

    // ---- Set the PIN (signed in, right after a "Keep me logged in" login) ----

    public function setup(Request $request): View|RedirectResponse
    {
        if (! $request->session()->has(self::SETUP_PENDING)) {
            return redirect()->route('dashboard');
        }

        return view('auth.pin-setup', ['user' => $request->user(), 'days' => TrustedDevice::days()]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($request->session()->has(self::SETUP_PENDING), 403);

        $request->validate(['pin' => TrustedDevice::pinRules()], [
            'pin.digits' => 'The PIN must be exactly 6 numbers.',
            'pin.confirmed' => 'The two PINs do not match. Please type the same PIN twice.',
        ]);

        TrustedDevice::register($request->user(), $request->input('pin'), $request);
        $request->session()->forget(self::SETUP_PENDING);

        return redirect()->intended(route('dashboard'))
            ->with('success', 'PIN set. Next time on this device, just enter your 6-digit PIN to log in.');
    }

    public function skip(Request $request): RedirectResponse
    {
        $request->session()->forget(self::SETUP_PENDING);

        return redirect()->intended(route('dashboard'));
    }

    // ---- Log in with the PIN (guest) ----

    public function unlock(Request $request): RedirectResponse
    {
        $request->validate(['pin' => ['required', 'digits:6']], ['pin.digits' => 'Enter your 6-digit PIN.', 'pin.required' => 'Enter your 6-digit PIN.']);

        $device = TrustedDevice::fromRequest($request);
        if (! $device) {
            TrustedDevice::forgetCookie();

            return redirect()->route('login')->withErrors(['email' => 'This device is no longer remembered. Please log in with your password.']);
        }

        // Same per-network limit as password logins, so PINs can't be guessed from many browsers.
        $ipKey = 'login-ip|'.$request->ip();
        $limits = config('security.login');
        if (RateLimiter::tooManyAttempts($ipKey, $limits['per_ip'])) {
            throw ValidationException::withMessages(['pin' => 'Too many attempts. Please try again in '.RateLimiter::availableIn($ipKey).' seconds.']);
        }

        $user = $device->user;
        if (! Hash::check($request->input('pin'), $device->pin_hash)) {
            RateLimiter::hit($ipKey, $limits['ip_decay']);
            $device->increment('failed_attempts');
            Log::channel('security')->notice('Wrong PIN', ['user_id' => $user->id, 'ip' => $request->ip()]);

            if ($device->failed_attempts >= TrustedDevice::MAX_ATTEMPTS) {
                $device->delete();
                TrustedDevice::forgetCookie();
                LoginLog::record('pin_locked', $request, $user);

                return redirect()->route('login')->withErrors(['email' => 'Too many wrong PINs. For your safety, please log in with your password.']);
            }

            LoginLog::record('pin_failed', $request, $user);
            $left = TrustedDevice::MAX_ATTEMPTS - $device->failed_attempts;
            throw ValidationException::withMessages(['pin' => "Wrong PIN. {$left} ".($left === 1 ? 'try' : 'tries').' left.']);
        }

        Auth::login($user);
        $request->session()->regenerate();
        $device->forceFill(['failed_attempts' => 0, 'last_used_at' => now(), 'ip' => $request->ip()])->save();
        $user->forceFill(['last_login_at' => now()])->save();
        LoginLog::record('pin', $request, $user);
        Log::channel('security')->info('Login with PIN', ['user_id' => $user->id, 'ip' => $request->ip()]);

        return redirect()->intended(route('dashboard'));
    }

    /** "Not you?": forget this browser; the password form is shown. */
    public function forget(Request $request): RedirectResponse
    {
        TrustedDevice::fromRequest($request)?->delete();
        TrustedDevice::forgetCookie();

        return redirect()->route('login');
    }

    // ---- Profile: remove a remembered device ----

    public function destroy(Request $request, TrustedDevice $device): RedirectResponse
    {
        abort_unless($device->user_id === $request->user()->id, 404);
        $device->delete();

        return back()->with('success', 'Device removed. It will need the password next time.');
    }
}
