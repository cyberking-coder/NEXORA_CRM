<?php

declare(strict_types=1);

namespace App\Modules\Identity\Support;

use App\Modules\Identity\Models\User;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;

/**
 * TOTP two-factor authentication (RFC 6238, 30-second steps, ±1 step tolerance).
 * A code is accepted once: replays inside its validity window are refused.
 */
final class TwoFactor
{
    public const RECOVERY_CODES = 8;

    public function __construct(private readonly Google2FA $engine) {}

    public function newSecret(): string
    {
        return $this->engine->generateSecretKey(32);
    }

    public function otpauthUrl(User $user, string $secret): string
    {
        return $this->engine->getQRCodeUrl((string) config('app.name'), $user->email, $secret);
    }

    public function qrSvg(string $otpauthUrl): string
    {
        $writer = new Writer(new ImageRenderer(new RendererStyle(192, 1), new SvgImageBackEnd));

        return $writer->writeString($otpauthUrl);
    }

    /** Verifies a code against a secret, refusing a code already used by this user. */
    public function verify(User $user, string $secret, string $code): bool
    {
        return $this->verifySecret('user:'.$user->getKey(), $secret, $code);
    }

    /** As verify(), for any holder of a secret; $holder keys the replay protection. */
    public function verifySecret(string $holder, string $secret, string $code): bool
    {
        $code = preg_replace('/\s+/', '', $code) ?? '';
        if (preg_match('/^\d{6}$/', $code) !== 1) {
            return false;
        }

        $cacheKey = '2fa-last-step:'.$holder;
        /** @var int|null $last */
        $last = Cache::get($cacheKey);
        $step = $this->engine->verifyKeyNewer($secret, $code, $last ?? 0, 1);
        if ($step === false || $step === true) {
            return false;
        }

        Cache::put($cacheKey, $step, now()->addMinutes(5));

        return true;
    }

    /** @return list<string> */
    public function newRecoveryCodes(): array
    {
        return array_map(
            fn () => Str::lower(Str::random(5).'-'.Str::random(5)),
            range(1, self::RECOVERY_CODES),
        );
    }

    /** Uses up a recovery code; true if it was valid. */
    public function useRecoveryCode(User $user, string $code): bool
    {
        $code = Str::lower(trim($code));
        $codes = $user->two_factor_recovery_codes ?? [];
        foreach ($codes as $i => $stored) {
            if (hash_equals($stored, $code)) {
                unset($codes[$i]);
                $user->forceFill(['two_factor_recovery_codes' => array_values($codes)])->save();

                return true;
            }
        }

        return false;
    }
}
