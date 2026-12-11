<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Controllers;

use App\Modules\Identity\Models\Invitation;
use App\Modules\Identity\Models\Membership;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Notifications\InvitationSent;
use App\Modules\Identity\Support\Roles;
use App\Modules\Identity\Support\SignIn;
use App\Modules\Tenancy\Models\Team;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Support\PlanLimits;
use App\Modules\Tenancy\Support\Tenancy;
use App\Support\Audit\Audit;
use App\Support\Http\ProblemException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password as PasswordRule;

/** Inviting people into the current business, and accepting an invitation (public). */
final class InvitationController
{
    public function __construct(
        private readonly Roles $roles,
        private readonly Tenancy $tenancy,
        private readonly PlanLimits $limits,
        private readonly SignIn $signIn,
    ) {}

    public function index(): JsonResponse
    {
        $rows = Invitation::query()->with(['inviter', 'team'])
            ->whereNull('accepted_at')->whereNull('revoked_at')
            ->orderByDesc('created_at')->get();

        return new JsonResponse(['data' => $rows->map(fn (Invitation $i) => $this->present($i))->values()]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'string', 'email:rfc', 'max:191'],
            'role' => ['required', 'string', Rule::in($this->roles->names())],
            'team' => ['nullable', 'string', 'size:26'],
        ]);
        /** @var User $actor */
        $actor = $request->user();
        $tenant = $this->tenancy->require();
        $email = mb_strtolower($data['email']);

        if ($this->roles->isPrivileged($data['role']) && ! $actor->allows('roles.assign_admin')) {
            throw new ProblemException(403, 'auth.forbidden', 'Only an Owner can invite Owners and Admins.');
        }

        $alreadyMember = Membership::query()->whereHas('user', fn ($q) => $q->where('email', $email))->exists();
        if ($alreadyMember) {
            throw new ProblemException(409, 'invitations.already_member', 'This person is already a member.', null, ['email' => ['This person is already a member of this business.']]);
        }

        $teamId = null;
        if (filled($data['team'] ?? null)) {
            $teamId = Team::query()->where('ulid', $data['team'])->value('id')
                ?? throw new ProblemException(422, 'validation.failed', 'That team doesn’t exist.', null, ['team' => ['That team doesn’t exist.']]);
        }

        $token = Str::random(48);
        $invitation = DB::transaction(function () use ($tenant, $email, $data, $teamId, $token, $actor): Invitation {
            Tenant::query()->whereKey($tenant->id)->lockForUpdate()->first();
            // Re-inviting replaces an open invitation for the same email.
            Invitation::query()->where('email', $email)->whereNull('accepted_at')->whereNull('revoked_at')->update(['revoked_at' => now()]);
            $this->limits->assertWithin($tenant, 'users');

            return Invitation::query()->create([
                'email' => $email,
                'role' => $data['role'],
                'team_id' => $teamId,
                'token_hash' => Invitation::hashToken($token),
                'invited_by' => $actor->id,
                'expires_at' => now()->addDays((int) config('identity.invitation_days')),
            ]);
        });

        $this->send($invitation, $token, $tenant, $actor);
        Audit::record('invitations.created', $invitation, ['email' => $email, 'role' => $data['role']]);

        return new JsonResponse($this->present($invitation->load(['inviter', 'team'])), 201);
    }

    public function resend(Request $request, Invitation $invitation): JsonResponse
    {
        if ($invitation->accepted_at !== null || $invitation->revoked_at !== null) {
            throw new ProblemException(409, 'invitations.closed', 'This invitation was already '.$invitation->status().'.');
        }
        /** @var User $actor */
        $actor = $request->user();
        $token = Str::random(48);
        $invitation->forceFill([
            'token_hash' => Invitation::hashToken($token),
            'expires_at' => now()->addDays((int) config('identity.invitation_days')),
        ])->save();
        $this->send($invitation, $token, $this->tenancy->require(), $actor);
        Audit::record('invitations.resent', $invitation);

        return new JsonResponse($this->present($invitation->load(['inviter', 'team'])));
    }

    public function destroy(Invitation $invitation): Response
    {
        if ($invitation->accepted_at === null && $invitation->revoked_at === null) {
            $invitation->forceFill(['revoked_at' => now()])->save();
            Audit::record('invitations.revoked', $invitation);
        }

        return response()->noContent();
    }

    /** Public: what the invitation page shows before accepting. */
    public function preview(Request $request): JsonResponse
    {
        $invitation = $this->findOpen((string) $request->query('token', ''));
        $tenant = Tenant::query()->findOrFail($invitation->tenant_id);

        return new JsonResponse([
            'business' => $tenant->name,
            'email' => $invitation->email,
            'role' => $invitation->role,
            'invited_by' => $invitation->inviter->name,
            'expires_at' => $invitation->expires_at->toIso8601String(),
            'account_exists' => User::query()->where('email', $invitation->email)->exists(),
        ]);
    }

    /**
     * Public: accept. A new person sets their name and password here; someone with an account
     * must be signed in as the invited email.
     */
    public function accept(Request $request): JsonResponse
    {
        $data = $request->validate(['token' => ['required', 'string', 'max:100']]);
        $invitation = $this->findOpen($data['token']);
        $tenant = Tenant::query()->with('plan')->findOrFail($invitation->tenant_id);
        $existing = User::query()->where('email', $invitation->email)->first();
        $current = Auth::guard('web')->user();

        if ($existing instanceof User) {
            if (! $current instanceof User) {
                throw new ProblemException(409, 'invitations.sign_in_required', 'Sign in to accept this invitation.', 'You already have a NEXORA account with '.$invitation->email.'.');
            }
            if ($current->id !== $existing->id) {
                throw new ProblemException(403, 'invitations.email_mismatch', 'This invitation is for a different email.', 'Sign out and sign in as '.$invitation->email.'.');
            }
            $user = $existing;
            $fields = [];
        } else {
            $fields = $request->validate([
                'name' => ['required', 'string', 'max:120'],
                'password' => ['required', 'confirmed', PasswordRule::defaults()],
            ]);
            $user = null;
        }

        $user = DB::transaction(function () use ($invitation, $tenant, $user, $fields): User {
            Tenant::query()->whereKey($tenant->id)->lockForUpdate()->first();
            $fresh = Invitation::withoutGlobalScopes()->lockForUpdate()->findOrFail($invitation->id);
            if ($fresh->accepted_at !== null || $fresh->revoked_at !== null) {
                throw new ProblemException(409, 'invitations.closed', 'This invitation was already used.');
            }

            if ($user === null) {
                $user = User::query()->create([
                    'name' => $fields['name'],
                    'email' => $invitation->email,
                    'password' => $fields['password'],
                    'email_verified_at' => now(),
                ]);
                $user->forceFill(['password_changed_at' => now()])->save();
            } elseif ($user->email_verified_at === null) {
                $user->forceFill(['email_verified_at' => now()])->save();
            }

            $this->tenancy->run($tenant, function () use ($user, $invitation): void {
                Membership::query()->create([
                    'user_id' => $user->id,
                    'team_id' => $invitation->team_id,
                    'status' => Membership::STATUS_ACTIVE,
                    'invited_by' => $invitation->invited_by,
                    'joined_at' => now(),
                ]);
            });
            $this->roles->assign($user, $tenant, $invitation->role);
            $fresh->forceFill(['accepted_at' => now()])->save();

            return $user;
        });

        Audit::record('invitations.accepted', $invitation, ['role' => $invitation->role], $user, $tenant->id);

        if ($current instanceof User) {
            return new JsonResponse(['status' => 'accepted', 'tenant' => $tenant->ulid]);
        }

        // A new person is signed straight in (they proved the email by opening the link).
        $user->forceFill(['last_tenant_id' => $tenant->id])->save();
        $this->signIn->complete($request, $user, 'invitation');

        return new JsonResponse(['status' => 'accepted', 'tenant' => $tenant->ulid], 201);
    }

    private function findOpen(string $token): Invitation
    {
        /** @var Invitation|null $invitation */
        $invitation = $token === '' ? null : $this->tenancy->withoutTenancy(
            fn () => Invitation::query()->with('inviter')->where('token_hash', Invitation::hashToken($token))->first(),
        );

        if ($invitation === null || $invitation->status() !== 'pending') {
            throw new ProblemException(404, 'invitations.invalid', 'This invitation isn’t valid any more.', 'It may have expired, been used or been cancelled. Ask for a new one.');
        }

        return $invitation;
    }

    private function send(Invitation $invitation, string $token, Tenant $tenant, User $actor): void
    {
        Notification::route('mail', $invitation->email)
            ->notify(new InvitationSent($token, $tenant->name, $actor->name, $invitation->role));
    }

    /** @return array<string, mixed> */
    private function present(Invitation $i): array
    {
        return [
            'id' => $i->ulid,
            'email' => $i->email,
            'role' => $i->role,
            'team' => $i->team === null ? null : ['id' => $i->team->ulid, 'name' => $i->team->name],
            'status' => $i->status(),
            'invited_by' => $i->inviter->name,
            'expires_at' => $i->expires_at->toIso8601String(),
            'created_at' => $i->created_at->toIso8601String(),
        ];
    }
}
