<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Modules\Crm\Models\Concerns\CrmRecord;
use App\Modules\Crm\Models\Concerns\HasTags;
use App\Modules\Crm\Models\Concerns\StampsActors;
use App\Support\Audit\RecordsHistory;
use App\Support\Database\HasLockVersion;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $ulid
 * @property int $tenant_id
 * @property string $name
 * @property string|null $legal_name
 * @property string|null $gstin
 * @property string|null $industry
 * @property string|null $size
 * @property string|null $website
 * @property string|null $email
 * @property string|null $phone
 * @property string|null $city
 * @property string|null $state
 * @property string|null $state_code
 * @property array<string, string|null>|null $billing_address
 * @property int|null $owner_id
 * @property int|null $import_id
 * @property int $lock_version
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
final class Company extends Model
{
    use CrmRecord, HasLockVersion, HasTags, RecordsHistory, SoftDeletes, StampsActors;

    protected $fillable = ['name', 'legal_name', 'gstin', 'industry', 'size', 'website', 'email', 'phone', 'city', 'state', 'state_code', 'billing_address', 'owner_id', 'import_id'];

    /** @return HasMany<Contact, $this> */
    public function contacts(): HasMany
    {
        return $this->hasMany(Contact::class);
    }

    /** @return HasMany<Deal, $this> */
    public function deals(): HasMany
    {
        return $this->hasMany(Deal::class);
    }

    protected function casts(): array
    {
        return ['billing_address' => 'array', 'lock_version' => 'integer'];
    }
}
