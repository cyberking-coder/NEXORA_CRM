<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models\Concerns;

use App\Modules\Crm\Models\Tag;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphToMany;

/**
 * Polymorphic tags (spec §7). Tag names are unique per tenant, at most 40 characters.
 *
 * @mixin Model
 */
trait HasTags
{
    /** @return MorphToMany<Tag, $this> */
    public function tags(): MorphToMany
    {
        return $this->morphToMany(Tag::class, 'taggable');
    }

    /** @param list<string> $names */
    public function syncTagNames(array $names): void
    {
        $ids = Tag::idsFor($names);
        $this->tags()->sync($ids);
    }

    public function addTagName(string $name): void
    {
        $this->tags()->syncWithoutDetaching(Tag::idsFor([$name]));
    }
}
