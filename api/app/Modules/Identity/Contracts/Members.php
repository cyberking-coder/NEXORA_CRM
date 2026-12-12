<?php

declare(strict_types=1);

namespace App\Modules\Identity\Contracts;

/** Lookups of the current tenant's members for other modules (no Identity models leak out). */
interface Members
{
    /** The internal id of an active member of the current tenant, or null. */
    public function idOf(string $ulid): ?int;

    /**
     * Public id and name for each internal user id.
     *
     * @param  iterable<int|null>  $ids
     * @return array<int, array{id: string, name: string, email: string}>
     */
    public function describe(iterable $ids): array;

    /**
     * Active members of the current tenant.
     *
     * @return list<array{internal_id: int, id: string, name: string, email: string, role: ?string}>
     */
    public function active(): array;
}
