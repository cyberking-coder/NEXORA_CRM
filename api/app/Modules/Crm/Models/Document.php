<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Modules\Crm\Models\Concerns\CrmRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * A file attached to a lead, contact, company, deal or ticket.
 *
 * @property int $id
 * @property string $ulid
 * @property int $tenant_id
 * @property int $file_id
 * @property string $documentable_type
 * @property int $documentable_id
 * @property int|null $uploaded_by
 * @property Carbon $created_at
 * @property-read File $file
 */
final class Document extends Model
{
    use CrmRecord, SoftDeletes;

    protected $fillable = ['file_id', 'documentable_type', 'documentable_id', 'uploaded_by'];

    /** @return BelongsTo<File, $this> */
    public function file(): BelongsTo
    {
        return $this->belongsTo(File::class);
    }
}
