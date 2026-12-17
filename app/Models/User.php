<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'is_active',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'last_login_at' => 'datetime',
        ];
    }

    /** Roles and what each may do. label, badge colour, description. */
    public const ROLES = [
        'admin' => ['Admin', 'red', 'Everything, including users and system settings.'],
        'staff' => ['Staff', 'cyan', 'Office work: quotations, clients, payments, pricing, products and reports. No users or settings.'],
        'warehouse' => ['Warehouse', 'amber', 'Dashboard, availability, bed locations, view bookings, and record dispatches and returns.'],
    ];

    /** Roles that do office work (quotations, clients, money, reports). */
    public const OFFICE_ROLES = ['admin', 'staff'];

    // Column default is 'admin'; a model created in code may not have the default loaded yet.
    public function roleKey(): string
    {
        return $this->role ?? 'admin';
    }

    public function isAdmin(): bool
    {
        return $this->roleKey() === 'admin';
    }

    public function isOffice(): bool
    {
        return in_array($this->roleKey(), self::OFFICE_ROLES, true);
    }

    public function roleLabel(): string
    {
        return self::ROLES[$this->roleKey()][0] ?? ucfirst($this->roleKey());
    }

    public function roleColor(): string
    {
        return self::ROLES[$this->roleKey()][1] ?? 'gray';
    }

    /** Active admins other than this user: the last one can't be demoted or deactivated. */
    public static function otherActiveAdmins(?int $exceptId): int
    {
        return static::where('role', 'admin')->where('is_active', true)->when($exceptId, fn ($q) => $q->whereKeyNot($exceptId))->count();
    }

    /** Two-letter initials for the avatar bubble. */
    /** URL of the profile photo (with a version so a new photo isn't cached), or null. */
    /** Browsers where this user set a PIN with "Keep me logged in". */
    public function trustedDevices(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(TrustedDevice::class);
    }

    public function avatarUrl(): ?string
    {
        return $this->avatar_path ? route('users.avatar', $this).'?v='.substr(md5($this->avatar_path), 0, 8) : null;
    }

    public function initials(): string
    {
        return collect(explode(' ', trim($this->name)))
            ->filter()
            ->take(2)
            ->map(fn ($part) => mb_strtoupper(mb_substr($part, 0, 1)))
            ->implode('');
    }
}
