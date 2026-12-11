<?php

declare(strict_types=1);

namespace App\Modules\Crm\Support;

use App\Modules\Crm\Models\UserNotification;

/** In-app notifications (bell). Never notifies people about their own actions. */
final class Notifier
{
    /** @param array<string, mixed> $data */
    public static function notify(?int $userId, string $kind, string $text, string $href, array $data = []): void
    {
        if ($userId === null || $userId === auth()->id()) {
            return;
        }
        self::notifyAlways($userId, $kind, $text, $href, $data);
    }

    /**
     * Also when it's about the person's own action (their import finished, their export is ready).
     *
     * @param  array<string, mixed>  $data
     */
    public static function notifyAlways(?int $userId, string $kind, string $text, string $href, array $data = []): void
    {
        if ($userId === null) {
            return;
        }
        UserNotification::query()->create([
            'user_id' => $userId,
            'kind' => $kind,
            'text' => mb_substr($text, 0, 255),
            'href' => $href,
            'data' => $data === [] ? null : $data,
        ]);
    }
}
