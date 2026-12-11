<?php

declare(strict_types=1);

namespace App\Modules\Identity\Support;

use Illuminate\Support\Facades\Cache;

/**
 * Six-digit codes sent by email (sign-in, email verification). Only a hash is cached; a code
 * expires after 10 minutes or 5 wrong attempts and works once.
 */
final class OneTimeCodes
{
    public function issue(string $purpose, string $subject): string
    {
        $code = str_pad((string) random_int(0, 999_999), 6, '0', STR_PAD_LEFT);
        Cache::put($this->key($purpose, $subject), [
            'hash' => hash_hmac('sha256', $code, (string) config('app.key')),
            'attempts' => 0,
        ], now()->addMinutes($this->config('ttl_minutes')));

        return $code;
    }

    public function verify(string $purpose, string $subject, string $code): bool
    {
        $key = $this->key($purpose, $subject);
        /** @var array{hash: string, attempts: int}|null $entry */
        $entry = Cache::get($key);
        if ($entry === null) {
            return false;
        }

        if (hash_equals($entry['hash'], hash_hmac('sha256', trim($code), (string) config('app.key')))) {
            Cache::forget($key);

            return true;
        }

        $entry['attempts']++;
        if ($entry['attempts'] >= $this->config('attempts')) {
            Cache::forget($key);
        } else {
            Cache::put($key, $entry, now()->addMinutes($this->config('ttl_minutes')));
        }

        return false;
    }

    /** True if a code may be sent now (at most one per minute per subject). */
    public function maySend(string $purpose, string $subject): bool
    {
        return Cache::add('otc-sent:'.$this->key($purpose, $subject), true, $this->config('resend_seconds'));
    }

    private function key(string $purpose, string $subject): string
    {
        return 'otc:'.$purpose.':'.hash('sha256', mb_strtolower($subject));
    }

    private function config(string $key): int
    {
        return (int) config('identity.codes.'.$key);
    }
}
