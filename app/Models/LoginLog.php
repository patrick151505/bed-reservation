<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** One sign-in related event: who (or which email), what happened, from where. */
class LoginLog extends Model
{
    use MassPrunable;

    public const UPDATED_AT = null;

    /** event => [label, badge colour, is it a problem?] */
    public const EVENTS = [
        'success' => ['Signed in', 'green', false],
        'remember' => ['Signed in (remembered)', 'green', false],
        'pin' => ['Signed in with PIN', 'green', false],
        'pin_failed' => ['Wrong PIN', 'red', true],
        'pin_locked' => ['PIN blocked: too many tries', 'amber', true],
        'lock_out' => ['Logged out: wrong unlock tries', 'amber', true],
        'invited' => ['Joined by invite link', 'green', false],
        'logout' => ['Signed out', 'gray', false],
        'failed' => ['Failed login', 'red', true],
        'locked' => ['Locked out', 'amber', true],
        'inactive' => ['Blocked: deactivated', 'red', true],
        'kicked' => ['Signed out: deactivated', 'gray', false],
        'throttled' => ['Too many requests', 'amber', true],
    ];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function record(string $event, Request $request, ?User $user = null, ?string $email = null): void
    {
        static::create([
            'user_id' => $user?->id,
            'email' => Str::limit(Str::lower(trim((string) ($email ?? $user?->email))), 250, '') ?: null,
            'event' => $event,
            'ip' => $request->ip(),
            'user_agent' => Str::limit((string) $request->userAgent(), 250, '') ?: null,
            'created_at' => now(),
        ]);
    }

    /** Entries older than the retention period are removed by `php artisan model:prune`. */
    public function prunable(): Builder
    {
        return static::where('created_at', '<', now()->subDays((int) config('security.login_log_days', 365)));
    }

    public function label(): string
    {
        return self::EVENTS[$this->event][0] ?? $this->event;
    }

    public function color(): string
    {
        return self::EVENTS[$this->event][1] ?? 'gray';
    }

    /** "Chrome on Windows" from the user agent; good enough to spot an unfamiliar device. */
    public function device(): string
    {
        $ua = (string) $this->user_agent;
        if ($ua === '') {
            return 'Unknown device';
        }
        $browser = match (true) {
            str_contains($ua, 'Edg/') => 'Edge',
            str_contains($ua, 'OPR/') || str_contains($ua, 'Opera') => 'Opera',
            str_contains($ua, 'Firefox/') => 'Firefox',
            str_contains($ua, 'Chrome/') || str_contains($ua, 'CriOS/') => 'Chrome',
            str_contains($ua, 'Safari/') => 'Safari',
            str_contains(Str::lower($ua), 'curl') || str_contains(Str::lower($ua), 'python') || str_contains(Str::lower($ua), 'bot') => 'Script / bot',
            default => 'Browser',
        };
        $os = match (true) {
            str_contains($ua, 'iPhone') => 'iPhone',
            str_contains($ua, 'iPad') => 'iPad',
            str_contains($ua, 'Android') => 'Android',
            str_contains($ua, 'Windows') => 'Windows',
            str_contains($ua, 'Mac OS X') || str_contains($ua, 'Macintosh') => 'Mac',
            str_contains($ua, 'Linux') => 'Linux',
            default => null,
        };

        return $os ? "{$browser} on {$os}" : $browser;
    }
}
