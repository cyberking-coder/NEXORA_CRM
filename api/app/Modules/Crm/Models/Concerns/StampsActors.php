<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models\Concerns;

use Illuminate\Database\Eloquent\Model;

/**
 * Fills created_by / updated_by from the signed-in user (spec §5).
 *
 * @mixin Model
 */
trait StampsActors
{
    public static function bootStampsActors(): void
    {
        static::saving(function (Model $model): void {
            $user = auth()->id();
            if ($user === null) {
                return;
            }
            if (! $model->exists && $model->getAttribute('created_by') === null) {
                $model->setAttribute('created_by', $user);
            }
            $model->setAttribute('updated_by', $user);
        });
    }
}
