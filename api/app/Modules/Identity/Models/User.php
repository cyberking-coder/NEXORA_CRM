<?php

declare(strict_types=1);

namespace App\Modules\Identity\Models;

use App\Modules\Identity\Notifications\ResetPasswordLink;
use App\Modules\Identity\Support\Roles;
use App\Modules\Tenancy\Concerns\TenantScope;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Support\Tenancy;
use Carbon\CarbonImmutable;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

/**
 * A person. One user can belong to several tenants through memberships; their role is per
 * tenant (spatie teams keyed by tenant_id).
 *
 * @property int $id
 * @property string $ulid
 * @property string $name
 * @property string $email
 * @property string|null $phone
 * @property CarbonImmutable|null $email_verified_at
 * @property string|null $password
 * @property CarbonImmutable|null $password_changed_at
 * @property string|null $google_id
 * @property string|null $two_factor_secret
 * @property list<string>|null $two_factor_recovery_codes
 * @property CarbonImmutable|null $two_factor_confirmed_at
 * @property int|null $last_tenant_id
 * @property CarbonImmutable|null $last_login_at
 * @property CarbonImmutable $created_at
 */
final class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasRoles, HasUlids, Notifiable, SoftDeletes;

    protected string $guard_name = 'web';

    protected $fillable = ['name', 'email', 'phone', 'password', 'email_verified_at', 'google_id'];

    protected $hidden = ['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes', 'google_id'];

    /** @return list<string> */
    public function uniqueIds(): array
    {
        return ['ulid'];
    }

    public function getRouteKeyName(): string
    {
        return 'ulid';
    }

    protected static function newFactory(): UserFactory
    {
        return UserFactory::new();
    }

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'immutable_datetime',
            'password_changed_at' => 'immutable_datetime',
            'two_factor_confirmed_at' => 'immutable_datetime',
            'last_login_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
            'password' => 'hashed',
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'encrypted:array',
        ];
    }

    /** Every membership of this user, across tenants. */
    /** @return HasMany<Membership, $this> */
    public function memberships(): HasMany
    {
        return $this->hasMany(Membership::class)->withoutGlobalScope(TenantScope::class);
    }

    /** @return BelongsTo<Tenant, $this> */
    public function lastTenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'last_tenant_id');
    }

    /** The membership in the current tenant, if any. */
    public function membership(): ?Membership
    {
        $tenantId = app(Tenancy::class)->id();
        if ($tenantId === null) {
            return null;
        }

        /** @var Membership|null */
        return $this->memberships()->where('tenant_id', $tenantId)->first();
    }

    /** The user's role in the current tenant. */
    public function roleName(): ?string
    {
        return app(Roles::class)->roleOf($this);
    }

    public function hasTwoFactor(): bool
    {
        return $this->two_factor_confirmed_at !== null && $this->two_factor_secret !== null;
    }

    /**
     * The effective check for every action (D-038): the user's role in the current tenant must
     * grant the permission, and when the request uses an API token, the token must carry it too.
     */
    public function allows(string $permission): bool
    {
        if (! app(Tenancy::class)->check()) {
            return false;
        }

        $token = $this->currentAccessToken();
        if ($token instanceof PersonalAccessToken && ! $token->can($permission)) {
            return false;
        }

        return app(Roles::class)->roleGrants($this->roleName(), $permission);
    }

    /** @return HasMany<PersonalAccessToken, $this> */
    public function apiTokens(): HasMany
    {
        return $this->hasMany(PersonalAccessToken::class, 'tokenable_id')
            ->where('tokenable_type', $this->getMorphClass());
    }

    /** Password reset links point at the web app, not the API. */
    public function sendPasswordResetNotification(#[\SensitiveParameter] $token): void
    {
        $this->notify(new ResetPasswordLink($token, $this->email));
    }
}
