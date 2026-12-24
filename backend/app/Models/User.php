<?php

namespace App\Models;

use App\Enums\Role;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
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
 * @property \Illuminate\Support\Carbon|null $locked_until
 * @property \Illuminate\Support\Carbon|null $last_login_at
 */
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasRoles, Notifiable;

    /**
     * Only profile fields are mass assignable. Role, status and lockout
     * fields are changed explicitly by services.
     *
     * @var list<string>
     */
    protected $fillable = ['name', 'email', 'phone', 'password'];

    /** @var list<string> */
    protected $hidden = ['password', 'remember_token'];

    /** Keeps every phone number in one form (see App\Support\Phone). */
    protected function phone(): \Illuminate\Database\Eloquent\Casts\Attribute
    {
        return \Illuminate\Database\Eloquent\Casts\Attribute::make(set: fn (?string $value) => \App\Support\Phone::normalize($value));
    }

    /** The account for an email address or a phone number, whichever was typed. */
    public static function findForLogin(string $login): ?self
    {
        $login = trim($login);
        if (str_contains($login, '@')) {
            return static::query()->where('email', mb_strtolower($login))->first();
        }
        $phone = \App\Support\Phone::normalize($login);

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
        return ! $this->is_active && $this->last_login_at === null && $this->removed_at === null;
    }

    public function isLocked(): bool
    {
        return $this->locked_until !== null && $this->locked_until->isFuture();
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
