<?php

declare(strict_types=1);

namespace App\Modules\Identity\Support;

use App\Modules\Identity\Contracts\Viewer;
use App\Modules\Identity\Models\Membership;
use App\Modules\Identity\Models\User;
use App\Support\Http\ProblemException;

/** Viewer for the authenticated user in the current tenant (scoped per request). */
final class CurrentViewer implements Viewer
{
    private ?User $user = null;

    /** @var list<int>|null */
    private ?array $owners = null;

    private ?string $visibility = null;

    public function __construct(private readonly Roles $roles) {}

    public function id(): int
    {
        return (int) $this->user()->getKey();
    }

    public function ulid(): string
    {
        return $this->user()->ulid;
    }

    public function name(): string
    {
        return $this->user()->name;
    }

    public function visibility(): string
    {
        return $this->visibility ??= $this->roles->visibilityOf($this->user()->roleName());
    }

    public function visibleOwnerIds(): array
    {
        if ($this->owners !== null) {
            return $this->owners;
        }

        $me = $this->id();
        $this->owners = match ($this->visibility()) {
            'all' => [],
            'team' => $this->teamIds($me),
            default => [$me],
        };

        return $this->owners;
    }

    public function can(string $permission): bool
    {
        return $this->user()->allows($permission);
    }

    /** @return list<int> */
    private function teamIds(int $me): array
    {
        $teamId = $this->user()->membership()?->team_id;
        if ($teamId === null) {
            return [$me];
        }

        $ids = Membership::query()->where('team_id', $teamId)->where('status', Membership::STATUS_ACTIVE)->pluck('user_id')
            ->map(fn ($id) => (int) $id)->push($me)->unique()->values()->all();

        return array_values($ids);
    }

    private function user(): User
    {
        if ($this->user !== null) {
            return $this->user;
        }
        $user = auth()->user();
        if (! $user instanceof User) {
            throw new ProblemException(401, 'auth.unauthenticated', 'You need to sign in.');
        }

        return $this->user = $user;
    }
}
