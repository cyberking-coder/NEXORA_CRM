<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Controllers;

use App\Modules\Identity\Models\Membership;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Support\Roles;
use App\Modules\Identity\Support\SessionRegistry;
use App\Modules\Tenancy\Models\Team;
use App\Modules\Tenancy\Support\Tenancy;
use App\Support\Audit\Audit;
use App\Support\Http\ProblemException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Members of the current business: list, change role/team/status, remove. */
final class MemberController
{
    public function __construct(
        private readonly Roles $roles,
        private readonly Tenancy $tenancy,
        private readonly SessionRegistry $sessions,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $query = Membership::query()->with(['user', 'team'])
            ->join('users', 'users.id', '=', 'memberships.user_id')
            ->whereNull('users.deleted_at')
            ->select('memberships.*')
            ->orderBy('users.name');

        if (filled($data['search'] ?? null)) {
            $term = '%'.addcslashes((string) $data['search'], '%_\\').'%';
            $query->where(fn ($q) => $q->where('users.name', 'like', $term)->orWhere('users.email', 'like', $term));
        }

        $page = $query->paginate((int) ($data['per_page'] ?? 25));

        return new JsonResponse([
            'data' => collect($page->items())->map(fn (Membership $m) => $this->present($m))->values(),
            'meta' => ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
        ]);
    }

    public function update(Request $request, string $member): JsonResponse
    {
        $membership = $this->find($member);
        $data = $request->validate([
            'lock_version' => ['required', 'integer'],
            'role' => ['sometimes', 'string', Rule::in($this->roles->names())],
            'team' => ['sometimes', 'nullable', 'string', 'size:26'],
            'status' => ['sometimes', Rule::in([Membership::STATUS_ACTIVE, Membership::STATUS_SUSPENDED])],
        ]);

        /** @var User $actor */
        $actor = $request->user();
        $tenant = $this->tenancy->require();
        $currentRole = $this->roles->roleIn($membership->user, $tenant->id);
        $newRole = $data['role'] ?? $currentRole;
        $isSelf = $membership->user_id === $actor->id;

        if ($isSelf && ($newRole !== $currentRole || ($data['status'] ?? null) === Membership::STATUS_SUSPENDED)) {
            throw new ProblemException(409, 'members.self_change', 'You can’t change your own role or suspend yourself.', 'Ask another Owner to do it.');
        }

        // Only roles with roles.assign_admin can give or take away Owner/Admin.
        $touchesPrivileged = ($newRole !== null && $this->roles->isPrivileged($newRole)) || ($currentRole !== null && $this->roles->isPrivileged($currentRole));
        if ($touchesPrivileged && ($newRole !== $currentRole || isset($data['status'])) && ! $actor->allows('roles.assign_admin')) {
            throw new ProblemException(403, 'auth.forbidden', 'Only an Owner can change Owners and Admins.');
        }

        $teamId = $membership->team_id;
        if (array_key_exists('team', $data)) {
            $teamId = $data['team'] === null ? null : Team::query()->where('ulid', $data['team'])->value('id');
            if ($data['team'] !== null && $teamId === null) {
                throw new ProblemException(422, 'validation.failed', 'That team doesn’t exist.', null, ['team' => ['That team doesn’t exist.']]);
            }
        }

        DB::transaction(function () use ($membership, $data, $tenant, $currentRole, $newRole, $teamId): void {
            $leavesOwner = $currentRole === 'Owner' && ($newRole !== 'Owner' || ($data['status'] ?? null) === Membership::STATUS_SUSPENDED);
            if ($leavesOwner) {
                $this->assertAnotherOwner($membership);
            }

            $membership->updateLocked((int) $data['lock_version'], [
                'team_id' => $teamId,
                'status' => $data['status'] ?? $membership->status,
            ]);

            if ($newRole !== null && $newRole !== $currentRole) {
                $this->roles->assign($membership->user, $tenant, $newRole);
            }
        });

        $roleChanged = $newRole !== $currentRole;
        $suspended = ($data['status'] ?? null) === Membership::STATUS_SUSPENDED;
        if ($roleChanged || $suspended) {
            // Their open sessions in this business end so the new access applies at once.
            $this->sessions->revokeAll($membership->user, null, $tenant->id);
        }
        if ($suspended) {
            $membership->user->tokens()->where('tenant_id', $tenant->id)->delete();
        }
        if ($roleChanged) {
            Audit::record('members.role_changed', $membership->user, ['from' => $currentRole, 'to' => $newRole]);
        }
        if (isset($data['status'])) {
            Audit::record('members.status_changed', $membership->user, ['status' => $data['status']]);
        }

        return new JsonResponse($this->present($membership->refresh()->load(['user', 'team'])));
    }

    public function destroy(Request $request, string $member): Response
    {
        $membership = $this->find($member);
        /** @var User $actor */
        $actor = $request->user();
        $tenant = $this->tenancy->require();
        $role = $this->roles->roleIn($membership->user, $tenant->id);

        if ($membership->user_id === $actor->id) {
            throw new ProblemException(409, 'members.self_change', 'You can’t remove yourself.', 'Ask another Owner to remove you.');
        }
        if ($role !== null && $this->roles->isPrivileged($role) && ! $actor->allows('roles.assign_admin')) {
            throw new ProblemException(403, 'auth.forbidden', 'Only an Owner can remove Owners and Admins.');
        }

        DB::transaction(function () use ($membership, $role, $tenant): void {
            if ($role === 'Owner') {
                $this->assertAnotherOwner($membership);
            }
            $this->roles->revoke($membership->user, $tenant);
            $membership->delete();
        });

        $this->sessions->revokeAll($membership->user, null, $tenant->id);
        $membership->user->tokens()->where('tenant_id', $tenant->id)->delete();
        Audit::record('members.removed', $membership->user, ['role' => $role]);

        return response()->noContent();
    }

    /** @return array<string, mixed> */
    private function present(Membership $m): array
    {
        $role = $this->roles->roleIn($m->user, $m->tenant_id);

        return [
            'id' => $m->user->ulid,
            'membership_id' => $m->ulid,
            'name' => $m->user->name,
            'email' => $m->user->email,
            'phone' => $m->user->phone,
            'role' => $role,
            'team' => $m->team === null ? null : ['id' => $m->team->ulid, 'name' => $m->team->name],
            'status' => $m->status,
            'two_factor_enabled' => $m->user->hasTwoFactor(),
            'joined_at' => $m->joined_at?->toIso8601String(),
            'last_login_at' => $m->user->last_login_at?->toIso8601String(),
            'lock_version' => $m->lock_version,
        ];
    }

    private function find(string $userUlid): Membership
    {
        /** @var Membership */
        return Membership::query()->with(['user', 'team'])
            ->whereHas('user', fn ($q) => $q->where('ulid', $userUlid))
            ->firstOrFail();
    }

    private function assertAnotherOwner(Membership $membership): void
    {
        $owners = DB::table('model_has_roles')
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->join('memberships', function ($join) {
                $join->on('memberships.user_id', '=', 'model_has_roles.model_id')
                    ->on('memberships.tenant_id', '=', 'model_has_roles.tenant_id');
            })
            ->where('roles.name', 'Owner')
            ->where('model_has_roles.tenant_id', $membership->tenant_id)
            ->where('memberships.status', Membership::STATUS_ACTIVE)
            ->where('model_has_roles.model_id', '!=', $membership->user_id)
            ->lockForUpdate()
            ->count();

        if ($owners === 0) {
            throw new ProblemException(409, 'members.last_owner', 'A business needs at least one Owner.', 'Make someone else an Owner first.');
        }
    }
}
