<?php

declare(strict_types=1);

namespace App\Modules\Identity\Support;

use App\Modules\Identity\Models\User;
use App\Modules\Identity\Models\UserSession;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Session\Session;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Session as SessionFacade;
use Illuminate\Support\Str;

/**
 * Keeps user_sessions in step with the session store so people can see and revoke their
 * signed-in devices, and enforces the 30-day absolute session limit (D-034).
 */
final class SessionRegistry
{
    public const STARTED_KEY = 'auth.started_at';

    public const ABSOLUTE_DAYS = 30;

    /** Records a fresh sign-in. Call after the session id was regenerated. */
    public function start(Request $request, User $user, ?int $tenantId): void
    {
        $session = $request->session();
        $now = CarbonImmutable::now();
        $session->put(self::STARTED_KEY, $now->getTimestamp());

        $this->persist($session, $request, $user, $tenantId, $now, $now);
    }

    /** Moves the registry row to a new session id (after regenerate, e.g. a tenant switch). */
    public function rotate(Request $request, string $oldSessionId, User $user, ?int $tenantId): void
    {
        $row = UserSession::query()->find(UserSession::keyFor($oldSessionId));
        $startedAt = $row !== null ? $row->authenticated_at : CarbonImmutable::now();
        $row?->delete();

        $this->persist($request->session(), $request, $user, $tenantId, $startedAt, CarbonImmutable::now());
    }

    /** Updates last activity at most once a minute; returns false if the session must end. */
    public function touch(Request $request, User $user): bool
    {
        $session = $request->session();
        $started = $session->get(self::STARTED_KEY);
        if (! is_int($started) || CarbonImmutable::createFromTimestamp($started)->addDays(self::ABSOLUTE_DAYS)->isPast()) {
            return false;
        }

        $id = UserSession::keyFor($session->getId());
        $row = UserSession::query()->find($id);
        if ($row === null || $row->user_id !== $user->getKey()) {
            // The row was revoked from another device.
            return false;
        }

        if ($row->last_active_at->lt(CarbonImmutable::now()->subMinute())) {
            $row->forceFill(['last_active_at' => CarbonImmutable::now(), 'ip_address' => $request->ip()])->save();
        }

        return true;
    }

    public function forget(Request $request): void
    {
        UserSession::query()->whereKey(UserSession::keyFor($request->session()->getId()))->delete();
    }

    public function revoke(UserSession $row): void
    {
        SessionFacade::getHandler()->destroy($row->session_ref);
        $row->delete();
    }

    /** Ends every session of the user, optionally keeping one and/or only in one tenant. */
    public function revokeAll(User $user, ?string $exceptSessionId = null, ?int $tenantId = null): int
    {
        $query = UserSession::query()->where('user_id', $user->getKey());
        if ($exceptSessionId !== null) {
            $query->whereKeyNot(UserSession::keyFor($exceptSessionId));
        }
        if ($tenantId !== null) {
            $query->where('tenant_id', $tenantId);
        }

        $count = 0;
        foreach ($query->get() as $row) {
            $this->revoke($row);
            $count++;
        }

        return $count;
    }

    public function isCurrent(UserSession $row, Request $request): bool
    {
        return $request->hasSession() && hash_equals($row->id, UserSession::keyFor($request->session()->getId()));
    }

    private function persist(Session $session, Request $request, User $user, ?int $tenantId, CarbonImmutable $startedAt, CarbonImmutable $now): void
    {
        UserSession::query()->updateOrCreate(['id' => UserSession::keyFor($session->getId())], [
            'user_id' => $user->getKey(),
            'tenant_id' => $tenantId,
            'session_ref' => $session->getId(),
            'ip_address' => $request->ip(),
            'user_agent' => Str::limit((string) $request->userAgent(), 500, ''),
            'authenticated_at' => $startedAt,
            'last_active_at' => $now,
        ]);
    }
}
