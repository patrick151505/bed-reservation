<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * A browser where the user ticked "Keep me logged in" and set a 6-digit PIN.
 * Next time the login page asks only for that PIN. Wrong PINs, a password change or
 * deactivation remove the device, and then the full password is needed again.
 */
class TrustedDevice extends Model
{
    use MassPrunable;

    public const COOKIE = 'ikf_device';
    public const MAX_ATTEMPTS = 5;

    protected $guarded = [];

    protected $hidden = ['token_hash', 'pin_hash'];

    protected function casts(): array
    {
        return ['last_used_at' => 'datetime', 'expires_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Days a device stays remembered (config/security.php). */
    public static function days(): int
    {
        return (int) config('security.pin_device_days', 30);
    }

    /** Create a device for this browser with the given PIN and queue its cookie. Replaces this browser's old one. */
    public static function register(User $user, string $pin, Request $request): self
    {
        static::fromRequest($request)?->delete();

        $token = Str::random(64);
        $device = static::create([
            'user_id' => $user->id,
            'token_hash' => hash('sha256', $token),
            'pin_hash' => Hash::make($pin),
            'user_agent' => Str::limit((string) $request->userAgent(), 250, '') ?: null,
            'ip' => $request->ip(),
            'expires_at' => now()->addDays(static::days()),
        ]);

        Cookie::queue(Cookie::make(static::COOKIE, $device->id.'|'.$token, static::days() * 24 * 60, null, null, null, true, false, 'lax'));

        return $device;
    }

    /** The remembered, unexpired device of this browser (with an active user), if any. */
    public static function fromRequest(Request $request): ?self
    {
        $value = (string) $request->cookie(static::COOKIE);
        if (! preg_match('/^(\d+)\|([A-Za-z0-9]{64})$/', $value, $m)) {
            return null;
        }

        $device = static::with('user')->find((int) $m[1]);
        if (! $device || ! hash_equals($device->token_hash, hash('sha256', $m[2]))) {
            return null;
        }
        if ($device->expires_at->isPast() || ! $device->user?->is_active) {
            $device->delete();

            return null;
        }

        return $device;
    }

    public static function forgetCookie(): void
    {
        Cookie::queue(Cookie::forget(static::COOKIE));
    }

    /** Rules for a new PIN: exactly 6 digits, not all the same, not 123456 / 654321. */
    public static function pinRules(): array
    {
        return ['required', 'digits:6', 'confirmed', function (string $attribute, mixed $value, \Closure $fail) {
            $pin = (string) $value;
            if (preg_match('/^(\d)\1{5}$/', $pin) || str_contains('0123456789', $pin) || str_contains('9876543210', $pin)) {
                $fail('That PIN is too easy to guess. Avoid repeated or consecutive numbers.');
            }
        }];
    }

    /** Expired devices are removed by `php artisan model:prune` (daily). */
    public function prunable(): Builder
    {
        return static::where('expires_at', '<', now());
    }

    /** "Chrome on Windows". */
    public function device(): string
    {
        return (new LoginLog(['user_agent' => $this->user_agent]))->device();
    }
}
