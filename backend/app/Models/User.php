<?php

namespace App\Models;

use App\Enums\Role;
use App\Services\ActivityLogger;
use App\Support\Phone;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Contracts\Permission;
use Spatie\Permission\Traits\HasRoles;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property string|null $phone
 * @property Role $role
 * @property bool $is_active
 * @property bool $must_change_password
 * @property int $failed_logins
 * @property Carbon|null $locked_until
 * @property Carbon|null $last_login_at
 */
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    use HasRoles {
        hasPermissionTo as traitHasPermissionTo;
    }

    /**
     * Only profile fields are mass assignable. Role, status and lockout
     * fields are changed explicitly by services.
     *
     * @var list<string>
     */
    protected $fillable = ['name', 'email', 'phone', 'password'];

    /** @var list<string> */
    protected $hidden = ['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'];

    /** Keeps every phone number in one form (see App\Support\Phone). */
    protected function phone(): Attribute
    {
        return Attribute::make(set: fn (?string $value) => Phone::normalize($value));
    }

    /** The account for an email address or a phone number, whichever was typed. */
    public static function findForLogin(string $login): ?self
    {
        $login = trim($login);
        if (str_contains($login, '@')) {
            return static::query()->where('email', mb_strtolower($login))->first();
        }
        $phone = Phone::normalize($login);

        return $phone === null ? null : static::query()->where('phone', $phone)->whereNull('removed_at')->first();
    }

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'locked_until' => 'datetime',
            'last_login_at' => 'datetime',
            'removed_at' => 'datetime',
            'email_prefs' => 'array',
            'blocked_permissions' => 'array',
            'hidden_tabs' => 'array',
            'limits_until' => 'datetime',
            'blocked_until' => 'datetime',
            'referred_by' => 'integer',
            'shop_id' => 'integer',
            'invites_shared' => 'integer',
            'invite_opens' => 'integer',
            'password' => 'hashed',
            'role' => Role::class,
            'is_active' => 'boolean',
            'must_change_password' => 'boolean',
            'failed_logins' => 'integer',
        ];
    }

    /** Signed up but not yet approved by support (never active, never signed in). */
    public function isPending(): bool
    {
        return ! $this->is_active && $this->last_login_at === null && $this->removed_at === null
            && ($this->blocked_until ?? null) === null && ($this->block_reason ?? null) === null; // a block set by support is not a sign-up waiting
    }

    /**
     * Role permissions, minus any button switched off for this person: so
     * every server check (policies, can(), middleware) refuses it as well.
     */
    public function hasPermissionTo($permission, ?string $guardName = null): bool
    {
        $name = match (true) {
            $permission instanceof \BackedEnum => (string) $permission->value,
            $permission instanceof Permission => (string) $permission->name,
            default => (string) $permission,
        };
        if (in_array($name, $this->personallyBlocked(), true)) {
            return false;
        }

        return $this->traitHasPermissionTo($permission, $guardName);
    }

    /** Buttons switched off for this person only. @return list<string> */
    public function personallyBlocked(): array
    {
        return $this->limitsExpired() ? [] : array_values(array_map('strval', (array) ($this->blocked_permissions ?? [])));
    }

    /** Bottom tabs hidden for this one person (on top of any hidden for everyone). @return list<string> */
    public function personallyHiddenTabs(): array
    {
        return $this->limitsExpired() ? [] : array_values(array_map('strval', (array) ($this->hidden_tabs ?? [])));
    }

    /** Switched-off buttons and hidden tabs can be set for a while only. */
    public function limitsExpired(): bool
    {
        $until = $this->limits_until ?? null; // ?? : a model built in memory may not hold the column yet

        return $until !== null && $until->isPast();
    }

    /** A block with an end time that has passed: the account opens again. */
    public function liftExpiredBlock(): bool
    {
        $until = $this->blocked_until ?? null;
        if ($this->is_active || $until === null || $until->isFuture() || $this->removed_at !== null) {
            return false;
        }
        $this->forceFill(['is_active' => true, 'blocked_until' => null, 'block_reason' => null])->save();
        app(ActivityLogger::class)->log('user.block_ended', $this, new: ['reason' => 'time up']);

        return true;
    }

    public function isLocked(): bool
    {
        return $this->locked_until !== null && $this->locked_until->isFuture();
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }

    public function hasRoleType(Role ...$roles): bool
    {
        return in_array($this->role, $roles, true);
    }

    /**
     * Set the role column and the matching spatie role together.
     */
    public function assignAppRole(Role $role): void
    {
        $this->role = $role;
        $this->save();
        $this->syncRoles([$role->value]);
    }

    /** Personal email choices: login_alert, news, stock (all on unless switched off). */
    public const EMAIL_PREFS = ['login_alert' => true, 'news' => true, 'stock' => true];

    /** @return array<string, bool> */
    public function emailPrefs(): array
    {
        return array_merge(self::EMAIL_PREFS, array_intersect_key((array) ($this->email_prefs ?? []), self::EMAIL_PREFS));
    }

    public function wantsEmail(string $kind): bool
    {
        return filled($this->email) && ($this->emailPrefs()[$kind] ?? true);
    }
}
