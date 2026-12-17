<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\LoginLog;
use App\Models\Setting;
use App\Models\TrustedDevice;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;

/**
 * Auto-lock: after a few minutes with no mouse / keyboard / touch activity the screen locks and
 * the user types their PIN (or password, on a device without a PIN) to carry on.
 * The minutes are set on the Settings page (0 = off). The server enforces it (AutoLock middleware).
 */
class LockController extends Controller
{
    public const LOCKED = 'auto_lock.locked';
    public const LAST_ACTIVE = 'auto_lock.last_active';
    public const FAILURES = 'auto_lock.failures';
    public const DEFAULT_MINUTES = 5;
    public const MAX_FAILURES = 5;

    /** Minutes of no activity before the screen locks; 0 = never. */
    public static function minutes(): int
    {
        return max(0, (int) Setting::get('auto_lock_minutes', self::DEFAULT_MINUTES));
    }

    /** This browser's PIN device, if it belongs to the signed-in user. */
    public static function device(Request $request): ?TrustedDevice
    {
        $device = TrustedDevice::fromRequest($request);

        return $device && (int) $device->user_id === (int) $request->user()?->id ? $device : null;
    }

    /** Lock now (sent by the page when the idle time runs out). */
    public function lock(Request $request): Response|RedirectResponse
    {
        if (self::minutes() > 0) {
            $request->session()->put(self::LOCKED, true);
        }

        return $request->expectsJson() ? response()->noContent() : redirect()->route('lock.show');
    }

    /** Activity ping from the page while the user is working (keeps the server's timer in step). */
    public function activity(): Response
    {
        return response()->noContent(); // the AutoLock middleware records the time
    }

    /** Full-page lock screen (after a reload or opening a new tab while locked). */
    public function show(Request $request): View|RedirectResponse
    {
        if (! $request->session()->get(self::LOCKED)) {
            return redirect()->route('dashboard');
        }

        return view('auth.lock', ['user' => $request->user(), 'usesPin' => (bool) self::device($request), 'minutes' => self::minutes()]);
    }

    public function unlock(Request $request): JsonResponse|RedirectResponse
    {
        if (! $request->session()->get(self::LOCKED)) {
            return $this->unlocked($request);
        }

        $user = $request->user();
        $device = self::device($request);
        $request->validate($device ? ['pin' => ['required', 'digits:6']] : ['password' => ['required', 'string']],
            ['pin.required' => 'Enter your 6-digit PIN.', 'pin.digits' => 'Enter your 6-digit PIN.', 'password.required' => 'Enter your password.']);

        $ok = $device
            ? Hash::check($request->input('pin'), $device->pin_hash)
            : Hash::check($request->input('password'), $user->password);

        if (! $ok) {
            LoginLog::record($device ? 'pin_failed' : 'failed', $request, $user);
            Log::channel('security')->notice('Wrong unlock '.($device ? 'PIN' : 'password'), ['user_id' => $user->id, 'ip' => $request->ip()]);
            $failures = $request->session()->increment(self::FAILURES);
            if ($device) {
                $device->increment('failed_attempts');
            }

            if ($failures >= self::MAX_FAILURES || ($device && $device->failed_attempts >= TrustedDevice::MAX_ATTEMPTS)) {
                return $this->signOut($request, $device);
            }

            $left = self::MAX_FAILURES - $failures;
            $message = 'Wrong '.($device ? 'PIN' : 'password').". {$left} ".($left === 1 ? 'try' : 'tries').' left.';

            return $request->expectsJson()
                ? response()->json(['message' => $message], 422)
                : back()->withErrors([$device ? 'pin' : 'password' => $message]);
        }

        $device?->forceFill(['failed_attempts' => 0, 'last_used_at' => now()])->save();

        return $this->unlocked($request);
    }

    private function unlocked(Request $request): JsonResponse|RedirectResponse
    {
        $request->session()->forget([self::LOCKED, self::FAILURES]);
        $request->session()->put(self::LAST_ACTIVE, now()->timestamp);

        return $request->expectsJson() ? response()->json(['ok' => true]) : redirect()->intended(route('dashboard'));
    }

    /** Too many wrong tries: sign out completely; a PIN device is forgotten. */
    private function signOut(Request $request, ?TrustedDevice $device): JsonResponse|RedirectResponse
    {
        LoginLog::record('lock_out', $request, $request->user());
        if ($device) {
            $device->delete();
            TrustedDevice::forgetCookie();
        }
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        $message = 'Too many wrong tries. For your safety you were logged out. Please log in with your password.';
        session()->flash('errors', (new \Illuminate\Support\ViewErrorBag)->put('default', new \Illuminate\Support\MessageBag(['email' => $message])));

        return $request->expectsJson()
            ? response()->json(['message' => $message, 'redirect' => route('login')], 423)
            : redirect()->route('login');
    }
}
