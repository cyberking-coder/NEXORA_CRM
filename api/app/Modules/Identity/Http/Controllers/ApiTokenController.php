<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Controllers;

use App\Modules\Identity\Models\PersonalAccessToken;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Support\Roles;
use App\Modules\Tenancy\Support\PlanLimits;
use App\Modules\Tenancy\Support\Tenancy;
use App\Support\Audit\Audit;
use App\Support\Http\ProblemException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Personal API tokens for integrations (n8n, scripts). A token works in one business and can
 * only do what its abilities list AND the owner's current role allow (D-038).
 */
final class ApiTokenController
{
    public function __construct(
        private readonly Tenancy $tenancy,
        private readonly Roles $roles,
        private readonly PlanLimits $limits,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $tokens = $this->user($request)->apiTokens()
            ->where('tenant_id', $this->tenancy->id())
            ->orderByDesc('created_at')->get();

        return new JsonResponse(['data' => $tokens->map(fn (PersonalAccessToken $t) => $this->present($t))->values()]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $this->user($request);
        $mine = $this->roles->permissionsOf($user->roleName());
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'abilities' => ['required', 'array', 'min:1'],
            'abilities.*' => ['string', 'distinct', Rule::in($this->roles->catalog())],
            'expires_in_days' => ['nullable', 'integer', 'min:1', 'max:'.(int) config('identity.api_tokens.max_days')],
        ]);

        $beyond = array_values(array_diff($data['abilities'], $mine));
        if ($beyond !== []) {
            throw new ProblemException(422, 'api_tokens.ability_not_allowed', 'A token can’t do more than you can.', null, ['abilities' => ['Your role doesn’t include: '.implode(', ', $beyond).'.']]);
        }

        $tenant = $this->tenancy->require();
        $this->limits->assertWithin($tenant, 'api_tokens');

        $plain = config('sanctum.token_prefix').Str::random(40);
        $days = (int) ($data['expires_in_days'] ?? config('identity.api_tokens.default_days'));

        /** @var PersonalAccessToken $token */
        $token = $user->tokens()->create([
            'name' => $data['name'],
            'token' => hash('sha256', $plain),
            'abilities' => array_values($data['abilities']),
            'expires_at' => now()->addDays($days),
            'tenant_id' => $tenant->id,
        ]);
        Audit::record('api_tokens.created', $token, ['name' => $token->name, 'abilities' => $token->abilities]);

        // Sanctum tokens are "<id>|<secret>"; the plain value is shown once.
        return new JsonResponse($this->present($token) + ['token' => $token->getKey().'|'.$plain], 201);
    }

    public function destroy(Request $request, int $token): Response
    {
        $row = $this->user($request)->apiTokens()->where('tenant_id', $this->tenancy->id())->whereKey($token)->first();
        if (! $row instanceof PersonalAccessToken) {
            throw new ProblemException(404, 'resource.not_found', 'Not found.');
        }
        $row->delete();
        Audit::record('api_tokens.revoked', $row, ['name' => $row->name]);

        return response()->noContent();
    }

    /** @return array<string, mixed> */
    private function present(PersonalAccessToken $t): array
    {
        return [
            'id' => $t->getKey(),
            'name' => $t->name,
            'abilities' => $t->abilities,
            'last_used_at' => $t->last_used_at?->toIso8601String(),
            'expires_at' => $t->expires_at?->toIso8601String(),
            'created_at' => $t->created_at?->toIso8601String(),
        ];
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
