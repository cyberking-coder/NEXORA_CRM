<?php

declare(strict_types=1);

namespace App\Modules\Crm\Support;

use App\Modules\Identity\Contracts\Members;
use Illuminate\Validation\ValidationException;

/** Turns a member's public id from a request into an internal user id, or a field error. */
final class People
{
    public function __construct(private readonly Members $members) {}

    public function idOrFail(?string $ulid, string $field): ?int
    {
        if ($ulid === null || $ulid === '') {
            return null;
        }
        $id = $this->members->idOf($ulid);
        if ($id === null) {
            throw ValidationException::withMessages([$field => ['Choose an active member of this business.']]);
        }

        return $id;
    }
}
