<?php

declare(strict_types=1);

namespace App\Modules\Identity\Contracts;

/**
 * The signed-in member making the current request, as other modules see them: who they are,
 * what they may do, and which records they see (D-038: own / team / all).
 */
interface Viewer
{
    public function id(): int;

    public function ulid(): string;

    public function name(): string;

    /** own | team | all */
    public function visibility(): string;

    /**
     * User ids whose records this viewer sees under "team" visibility (always includes the
     * viewer). Empty under "all".
     *
     * @return list<int>
     */
    public function visibleOwnerIds(): array;

    public function can(string $permission): bool;
}
