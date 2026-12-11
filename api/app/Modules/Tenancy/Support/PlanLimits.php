<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Support;

use App\Modules\Tenancy\Models\Tenant;
use App\Support\Http\ProblemException;
use Closure;

/**
 * Plan limits and usage. Each module registers a counter for the limits it owns
 * (users here; contacts, storage, automations in later phases). A limit of null is unlimited.
 */
final class PlanLimits
{
    /** @var array<string, Closure(Tenant): int> */
    private array $counters = [];

    /** @param  Closure(Tenant): int  $counter */
    public function registerCounter(string $limit, Closure $counter): void
    {
        $this->counters[$limit] = $counter;
    }

    public function used(Tenant $tenant, string $limit): int
    {
        $counter = $this->counters[$limit] ?? null;

        return $counter === null ? 0 : $counter($tenant);
    }

    /** Throws plan.limit_reached when adding $adding more would pass the plan's limit. */
    public function assertWithin(Tenant $tenant, string $limit, int $adding = 1): void
    {
        $max = $tenant->plan->limit($limit);
        if ($max === null) {
            return;
        }

        if ($this->used($tenant, $limit) + $adding > $max) {
            throw new ProblemException(403, 'plan.limit_reached', 'Your plan’s limit is reached.', "The {$tenant->plan->name} plan allows {$max} {$this->label($limit)}. Upgrade the plan or remove some first.");
        }
    }

    /** @return array<string, array{used: int, limit: int|null}> */
    public function usage(Tenant $tenant): array
    {
        $usage = [];
        foreach (array_keys($tenant->plan->limits) as $limit) {
            $usage[$limit] = ['used' => $this->used($tenant, $limit), 'limit' => $tenant->plan->limit($limit)];
        }

        return $usage;
    }

    private function label(string $limit): string
    {
        return match ($limit) {
            'users' => 'users (members and pending invitations)',
            'api_tokens' => 'API tokens',
            'storage_mb' => 'MB of storage',
            default => str_replace('_', ' ', $limit),
        };
    }
}
