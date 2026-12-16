<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * A one-time sign-up link for a new user. No email is sent: the admin copies the link
 * and shares it (chat, SMS…). The link works once, until it expires.
 */
class UserInvitation extends Model
{
    use MassPrunable;

    protected $guarded = [];

    protected $hidden = ['token', 'token_hash'];

    protected function casts(): array
    {
        return [
            'token' => 'encrypted',
            'expires_at' => 'datetime',
            'accepted_at' => 'datetime',
        ];
    }

    public function inviter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Give the invite a fresh secret token and expiry (also used to renew a link). */
    public function issueToken(?int $days = null): static
    {
        $token = Str::random(48);
        $this->forceFill([
            'token' => $token,
            'token_hash' => self::hash($token),
            'expires_at' => now()->addDays($days ?? (int) config('security.invite_days', 7)),
        ]);

        return $this;
    }

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    /** The pending invite for this token, or null (unknown, used or expired). */
    public static function findUsable(string $token): ?self
    {
        if (strlen($token) !== 48 || ! ctype_alnum($token)) {
            return null;
        }
        $invite = static::where('token_hash', self::hash($token))->first();

        return $invite && $invite->isUsable() ? $invite : null;
    }

    public function isUsable(): bool
    {
        return $this->accepted_at === null && $this->expires_at->isFuture();
    }

    public function isExpired(): bool
    {
        return $this->accepted_at === null && ! $this->expires_at->isFuture();
    }

    public function link(): string
    {
        return route('invite.show', $this->token);
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->whereNull('accepted_at');
    }

    public function roleLabel(): string
    {
        return User::ROLES[$this->role][0] ?? ucfirst($this->role);
    }

    public function roleColor(): string
    {
        return User::ROLES[$this->role][1] ?? 'gray';
    }

    /** Used and expired invites are removed after a while by `php artisan model:prune`. */
    public function prunable(): Builder
    {
        $before = now()->subDays((int) config('security.invite_keep_days', 90));

        return static::where(fn ($q) => $q->where('accepted_at', '<', $before)
            ->orWhere(fn ($q) => $q->whereNull('accepted_at')->where('expires_at', '<', $before)));
    }
}
