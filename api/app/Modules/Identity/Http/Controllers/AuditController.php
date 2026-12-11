<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Controllers;

use App\Modules\Identity\Models\User;
use App\Modules\Tenancy\Support\Tenancy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Spatie\Activitylog\Models\Activity;

/** Security audit trail of the current business (sign-ins, role changes, tokens, settings). */
final class AuditController
{
    public function __construct(private readonly Tenancy $tenancy) {}

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'event' => ['nullable', 'string', 'max:60'],
            'cursor' => ['nullable', 'string', 'max:200'],
        ]);

        $query = Activity::query()->with('causer')
            ->where('tenant_id', $this->tenancy->id())
            ->where('log_name', 'security')
            ->orderByDesc('id');
        if (filled($data['event'] ?? null)) {
            $query->where('event', $data['event']);
        }

        $page = $query->cursorPaginate(50);
        $rows = [];
        foreach ($page->items() as $activity) {
            $causer = $activity->causer;
            $rows[] = [
                'id' => $activity->id,
                'event' => $activity->event,
                'actor' => $causer instanceof User ? $causer->name : null,
                'details' => $activity->properties?->toArray() ?? [],
                'ip_address' => $activity->getAttribute('ip_address'),
                'at' => $activity->created_at?->toIso8601String(),
            ];
        }

        return new JsonResponse(['data' => $rows, 'meta' => ['next_cursor' => $page->nextCursor()?->encode()]]);
    }
}
