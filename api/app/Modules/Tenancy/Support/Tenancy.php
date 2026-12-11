<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Support;

use App\Modules\Tenancy\Exceptions\MissingTenantContext;
use App\Modules\Tenancy\Models\Tenant;
use Closure;
use Spatie\Permission\PermissionRegistrar;

/**
 * The tenant the current request, job or command acts for (D-040, G1).
 *
 * Set once per request by the ResolveTenant middleware, or explicitly with run() in jobs and
 * commands. Every tenant-owned model reads it through the BelongsToTenant scope, which fails
 * closed: querying a tenant-owned table with no tenant set throws instead of returning rows
 * from every tenant.
 */
final class Tenancy
{
    private ?Tenant $tenant = null;

    private int $bypassDepth = 0;

    /** @var list<Tenant|null> */
    private array $jobStack = [];

    public function set(?Tenant $tenant): void
    {
        $this->tenant = $tenant;
        app(PermissionRegistrar::class)->setPermissionsTeamId($tenant?->getKey());
    }

    public function current(): ?Tenant
    {
        return $this->tenant;
    }

    public function id(): ?int
    {
        $key = $this->tenant?->getKey();

        return $key === null ? null : (int) $key;
    }

    public function check(): bool
    {
        return $this->tenant !== null;
    }

    /** The current tenant, or an exception: for code that must never run without one. */
    public function require(): Tenant
    {
        return $this->tenant ?? throw new MissingTenantContext('No tenant is set for this operation.');
    }

    /**
     * Runs the callback as the given tenant and restores the previous tenant afterwards.
     *
     * @template T
     *
     * @param  Closure(Tenant): T  $callback
     * @return T
     */
    public function run(Tenant $tenant, Closure $callback): mixed
    {
        $previous = $this->tenant;
        $this->set($tenant);
        try {
            return $callback($tenant);
        } finally {
            $this->set($previous);
        }
    }

    /**
     * Runs the callback with tenant scoping switched off. Only for platform code that works
     * across tenants on purpose (super-admin panel, a user's list of businesses, schedulers
     * that fan out per tenant). Every call site is reviewed: grep for `withoutTenancy`.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function withoutTenancy(Closure $callback): mixed
    {
        $this->bypassDepth++;
        try {
            return $callback();
        } finally {
            $this->bypassDepth--;
        }
    }

    /** Queue hook: switches to the tenant a job was dispatched in. */
    public function enterJob(?Tenant $tenant): void
    {
        $this->jobStack[] = $this->tenant;
        $this->set($tenant);
    }

    public function leaveJob(): void
    {
        $this->set($this->jobStack === [] ? null : array_pop($this->jobStack));
    }

    public function bypassed(): bool
    {
        return $this->bypassDepth > 0;
    }
}
