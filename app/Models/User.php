<?php

namespace App\Models;

use App\Services\MediaCleanup;
use App\Services\NotificationService;
use App\Services\WalletService;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory;

    protected $fillable = [
        'name', 'first_name', 'last_name', 'username', 'email', 'phone', 'telegram_id', 'telegram_username',
        'password', 'status', 'identity_status',
        'suspension_reason', 'two_factor_enabled', 'two_factor_secret', 'two_factor_code',
        'two_factor_expires_at', 'two_factor_confirmed_at', 'email_verified_at',
        'phone_verified_at', 'last_login_at',
    ];

    protected $hidden = [
        'password', 'remember_token', 'two_factor_secret', 'two_factor_code',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'phone_verified_at' => 'datetime',
            'two_factor_confirmed_at' => 'datetime',
            'two_factor_expires_at' => 'datetime',
            'last_login_at' => 'datetime',
            'bonus_reset_at' => 'datetime',
            'admin_permissions' => 'array',
            'two_factor_enabled' => 'boolean',
            'password' => 'hashed',
        ];
    }

    protected static function booted(): void
    {
        static::created(function (User $user): void {
            app(WalletService::class)->provision($user);
        });

        static::deleting(function (User $user): void {
            app(MediaCleanup::class)->purgeUser($user);
        });
    }

    public function sendPasswordResetNotification($token): void
    {
        app(NotificationService::class)->send(
            $this,
            'password_reset',
            'Reset your YeneBid password',
            'Use the link in this email to choose a new password. If you did not request a reset, you can ignore this message.',
            url(route('password.reset', ['token' => $token, 'email' => $this->email], false)),
        );
    }

    public function profile(): HasOne
    {
        return $this->hasOne(UserProfile::class);
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class);
    }

    public function wallet(): HasOne
    {
        return $this->hasOne(Wallet::class);
    }

    public function platformNotifications(): HasMany
    {
        return $this->hasMany(PlatformNotification::class);
    }

    public function webPushSubscriptions(): HasMany
    {
        return $this->hasMany(WebPushSubscription::class);
    }

    public function bids(): HasMany
    {
        return $this->hasMany(Bid::class);
    }

    public function participations(): HasMany
    {
        return $this->hasMany(AuctionParticipant::class);
    }

    public function activities(): HasMany
    {
        return $this->hasMany(AccountActivity::class);
    }

    public function isAdmin(): bool
    {
        if ($this->relationLoaded('roles')) {
            return $this->roles->contains('slug', 'admin');
        }

        return $this->roles()->where('slug', 'admin')->exists();
    }

    public function hasPermission(string $slug): bool
    {
        if ($this->admin_permissions !== null) {
            if (! $this->isStaff() || $this->status !== 'active') {
                return false;
            }
            if (in_array($slug, \App\Support\AdminPermissions::slugs(), true)) {
                return \App\Support\AdminPermissions::allows($this, $slug);
            }
            if ($slug === 'roles.manage') {
                return $this->canAdmin('admins.permissions');
            }
            if ($slug === 'tickets.manage') {
                return $this->canAdmin('tickets.update');
            }
            // Old "manage" checks must not treat read-only access as write access.
            $legacy = collect(\App\Support\AdminPermissions::catalog())->filter(fn ($group) => $group['legacy'] === $slug);
            return $legacy->keys()->contains(fn ($module) => $this->canAdmin($module.'.update'));
        }
        if ($this->isAdmin()) {
            return true;
        }

        return $this->roles()->whereHas('permissions', fn ($query) => $query->where('slug', $slug))->exists();
    }

    public function isStaff(): bool
    {
        $this->loadMissing('roles.permissions');
        return $this->roles->contains(fn ($role) => in_array($role->slug, ['admin', 'finance', 'support'], true));
    }

    public function hasFullAdminAccess(): bool
    {
        return $this->isAdmin() && $this->admin_permissions === null;
    }

    public function canAdmin(string $permission): bool
    {
        return $this->status === 'active' && $this->isStaff() && \App\Support\AdminPermissions::allows($this, $permission);
    }

    public function eligibilityErrors(): array
    {
        $errors = [];
        $am = app()->getLocale() === 'am';

        if ($this->status !== 'active') {
            $errors[] = $am ? 'በጨረታ ለመሳተፍ መለያዎ ንቁ መሆን አለበት።' : 'Your account must be active before you can participate.';
        }

        if ($this->phone_verified_at === null) {
            $errors[] = $am ? 'ጨረታ ከማቅረብዎ በፊት የሞባይል ስልክ ቁጥርዎን በOTP ያረጋግጡ።' : 'Verify your mobile number with OTP before you can place a bid.';
        }

        if (SystemSetting::flag('require_identity_verification') && $this->identity_status !== 'verified') {
            $errors[] = $am ? 'በጨረታ ከመሳተፍዎ በፊት የማንነት ማረጋገጫውን ያጠናቅቁ።' : 'Complete identity verification before you can participate.';
        }

        return $errors;
    }

    public function isEligible(): bool
    {
        return $this->eligibilityErrors() === [];
    }

    public function permissionSlugs(): Collection
    {
        if ($this->admin_permissions !== null) {
            return collect($this->admin_permissions)->intersect(\App\Support\AdminPermissions::slugs())->values();
        }
        return $this->roles()->with('permissions')->get()->flatMap->permissions->pluck('slug')->unique()->values();
    }

    public function syncDisplayName(?string $firstName = null, ?string $lastName = null): void
    {
        $first = trim((string) ($firstName ?? $this->first_name ?? ''));
        $last = trim((string) ($lastName ?? $this->last_name ?? ''));
        $this->first_name = $first !== '' ? $first : null;
        $this->last_name = $last !== '' ? $last : null;
        $this->name = trim($first.' '.$last) ?: ($this->name ?: 'Participant');
    }

    public function initials(): string
    {
        $first = trim((string) ($this->first_name ?: explode(' ', (string) $this->name)[0] ?? 'U'));
        $last = trim((string) ($this->last_name ?: ''));

        return strtoupper(substr($first, 0, 1).($last !== '' ? substr($last, 0, 1) : ''));
    }

    public function avatarUrl(): ?string
    {
        $path = $this->profile?->avatar_path;

        if (! $path) {
            return null;
        }

        return Storage::disk('public')->url($path);
    }
}
