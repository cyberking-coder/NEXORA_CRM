<?php

declare(strict_types=1);

namespace App\Modules\Crm\Http\Controllers;

use App\Modules\Crm\Http\Presenters\CrmPresenter;
use App\Modules\Crm\Models\UserNotification;
use App\Modules\Identity\Contracts\Viewer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The bell: the signed-in member's own notifications in this business. */
final class NotificationController
{
    public function __construct(private readonly Viewer $viewer, private readonly CrmPresenter $present) {}

    public function index(Request $request): JsonResponse
    {
        $query = UserNotification::query()->where('user_id', $this->viewer->id());
        if ($request->boolean('unread')) {
            $query->whereNull('read_at');
        }
        $items = $query->orderByDesc('created_at')->orderByDesc('id')->limit(50)->get();

        return new JsonResponse([
            'data' => $items->map(fn (UserNotification $n) => $this->present->notification($n))->values(),
            'meta' => ['unread' => UserNotification::query()->where('user_id', $this->viewer->id())->whereNull('read_at')->count()],
        ]);
    }

    /** Mark some (ids) or all as read. */
    public function read(Request $request): JsonResponse
    {
        $data = $request->validate(['ids' => ['nullable', 'array', 'max:200'], 'ids.*' => ['string', 'size:26']]);
        $query = UserNotification::query()->where('user_id', $this->viewer->id())->whereNull('read_at');
        if (! empty($data['ids'])) {
            $query->whereIn('ulid', $data['ids']);
        }
        $count = $query->update(['read_at' => now()]);

        return new JsonResponse(['data' => ['marked' => $count]]);
    }
}
