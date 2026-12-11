<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\Auth;

/**
 * NEXORA staff (super-admin panel at /admin). A separate table and guard from customers' users:
 * no customer account can ever reach the panel, and staff have no tenant (D-014).
 *
 * @property int $id
 * @property string $name
 * @property string $email
 * @property string $password
 * @property string $two_factor_secret
 * @property CarbonImmutable|null $last_login_at
 */
final class Admin extends Authenticatable implements FilamentUser
{
    public const TWO_FACTOR_SESSION_KEY = 'admin.two_factor_passed';

    protected $fillable = ['name', 'email', 'password', 'two_factor_secret'];

    protected $hidden = ['password', 'remember_token', 'two_factor_secret'];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'two_factor_secret' => 'encrypted',
            'last_login_at' => 'immutable_datetime',
        ];
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return true;
    }

    /** The staff member signed in to the panel who also passed two-factor, if any. */
    public static function current(): ?self
    {
        $admin = Auth::guard('admin')->user();
        if (! $admin instanceof self || ! request()->hasSession()) {
            return null;
        }

        return request()->session()->get(self::TWO_FACTOR_SESSION_KEY) === $admin->getKey() ? $admin : null;
    }
}
