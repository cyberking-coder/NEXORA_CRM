<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Controllers;

use App\Modules\Tenancy\Models\Team;
use App\Support\Audit\Audit;
use App\Support\Http\ProblemException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

final class TeamController
{
    public function index(): JsonResponse
    {
        $teams = Team::query()->orderBy('name')->get();
        $counts = DB::table('memberships')->whereIn('team_id', $teams->pluck('id'))->groupBy('team_id')->pluck(DB::raw('count(*)'), 'team_id');

        return new JsonResponse(['data' => $teams->map(fn (Team $t) => $this->present($t, (int) ($counts[$t->id] ?? 0)))->values()]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:80']]);
        try {
            $team = Team::query()->create(['name' => trim($data['name'])]);
        } catch (UniqueConstraintViolationException) {
            throw $this->duplicate();
        }
        Audit::record('teams.created', $team, ['name' => $team->name]);

        return new JsonResponse($this->present($team, 0), 201);
    }

    public function update(Request $request, Team $team): JsonResponse
    {
        $data = $request->validate([
            'lock_version' => ['required', 'integer'],
            'name' => ['required', 'string', 'max:80'],
        ]);
        try {
            $team->updateLocked((int) $data['lock_version'], ['name' => trim($data['name'])]);
        } catch (UniqueConstraintViolationException) {
            throw $this->duplicate();
        }

        return new JsonResponse($this->present($team, DB::table('memberships')->where('team_id', $team->id)->count()));
    }

    public function destroy(Team $team): Response
    {
        DB::table('memberships')->where('team_id', $team->id)->update(['team_id' => null]);
        // Hard delete: a team holds no history, and its name can be reused.
        $team->forceDelete();
        Audit::record('teams.deleted', $team, ['name' => $team->name]);

        return response()->noContent();
    }

    /** @return array<string, mixed> */
    private function present(Team $team, int $members): array
    {
        return ['id' => $team->ulid, 'name' => $team->name, 'members' => $members, 'lock_version' => $team->lock_version];
    }

    private function duplicate(): ProblemException
    {
        return new ProblemException(422, 'validation.failed', 'A team with this name already exists.', null, ['name' => ['A team with this name already exists.']]);
    }
}
