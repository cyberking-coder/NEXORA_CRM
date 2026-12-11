<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Modules\Crm\Models\Concerns\CrmRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * A stored object in the private bucket (D-027). Usable only once `status` is ready.
 *
 * @property int $id
 * @property string $ulid
 * @property int $tenant_id
 * @property string $purpose
 * @property string $disk
 * @property string $path
 * @property string $name
 * @property string $declared_mime
 * @property string|null $detected_mime
 * @property int $size
 * @property string|null $sha256
 * @property string $status pending | verifying | ready | rejected
 * @property string|null $reject_reason
 * @property string|null $scan_status
 * @property int|null $uploaded_by
 * @property Carbon|null $confirmed_at
 * @property Carbon|null $expires_at
 * @property Carbon $created_at
 */
final class File extends Model
{
    use CrmRecord, SoftDeletes;

    protected $fillable = ['purpose', 'disk', 'path', 'name', 'declared_mime', 'detected_mime', 'size', 'sha256', 'status', 'reject_reason', 'scan_status', 'uploaded_by', 'confirmed_at', 'expires_at'];

    public function isReady(): bool
    {
        return $this->status === 'ready';
    }

    protected function casts(): array
    {
        return ['size' => 'integer', 'confirmed_at' => 'datetime', 'expires_at' => 'datetime'];
    }
}
