<?php

declare(strict_types=1);

namespace App\Modules\Identity\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A signed-in browser session, listed in Settings → Security so it can be revoked.
 * id is the SHA-256 of the session id; session_ref is the encrypted session id, used only to
 * destroy the session in the store.
 *
 * @property string $id
 * @property int $user_id
 * @property int|null $tenant_id
 * @property string $session_ref
 * @property string|null $ip_address
 * @property string|null $user_agent
 * @property CarbonImmutable $authenticated_at
 * @property CarbonImmutable $last_active_at
 */
final class UserSession extends Model
{
    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['id', 'user_id', 'tenant_id', 'session_ref', 'ip_address', 'user_agent', 'authenticated_at', 'last_active_at'];

    protected $hidden = ['session_ref'];

    protected function casts(): array
    {
        return [
            'session_ref' => 'encrypted',
            'authenticated_at' => 'immutable_datetime',
            'last_active_at' => 'immutable_datetime',
        ];
    }

    public static function keyFor(string $sessionId): string
    {
        return hash('sha256', $sessionId);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
