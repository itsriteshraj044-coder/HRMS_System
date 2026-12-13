<?php

namespace App\Services\Auth;

use App\Contracts\SecuredAccount;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Contracts\Session\Session;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * TOTP enrolment, verification (with replay protection) and recovery codes.
 * Recovery codes are stored only as SHA-256 hashes (inside an encrypted cast).
 */
class MfaManager
{
    public const RECOVERY_CODE_COUNT = 8;

    public function __construct(private readonly Totp $totp) {}

    private function setupKey(SecuredAccount $account): string
    {
        return 'hrms.mfa_setup.'.$account->authGuard();
    }

    /** Pending secret for enrolment, kept in the session until confirmed. */
    public function beginSetup(SecuredAccount $account, Session $session): string
    {
        $secret = $session->get($this->setupKey($account));
        if (! is_string($secret)) {
            $secret = $this->totp->generateSecret();
            $session->put($this->setupKey($account), $secret);
        }

        return $secret;
    }

    public function provisioningUri(SecuredAccount $account, string $secret, string $issuer): string
    {
        return $this->totp->provisioningUri($secret, $account->email, $issuer);
    }

    /** Inline SVG QR code (contains no script; safe under the CSP). */
    public function qrSvg(string $uri): string
    {
        $svg = (new Writer(new ImageRenderer(new RendererStyle(200, 1), new SvgImageBackEnd)))->writeString($uri);

        return trim(preg_replace('/^<\?xml[^>]*\?>/', '', $svg) ?? '');
    }

    /**
     * Confirm enrolment with a code from the authenticator app.
     *
     * @return list<string>|null raw recovery codes (show once), or null when the code is wrong
     */
    public function confirmSetup(SecuredAccount&Model $account, string $code, Session $session): ?array
    {
        $secret = $session->get($this->setupKey($account));
        if (! is_string($secret)) {
            return null;
        }

        $step = $this->totp->verify($secret, $code);
        if ($step === null) {
            return null;
        }

        [$raw, $hashes] = $this->makeRecoveryCodes();
        $account->forceFill([
            'mfa_secret' => $secret,
            'mfa_enabled_at' => now(),
            'mfa_last_used_step' => $step,
            'mfa_recovery_codes' => $hashes,
        ])->save();
        $session->forget($this->setupKey($account));

        return $raw;
    }

    public function disable(SecuredAccount&Model $account): void
    {
        $account->forceFill([
            'mfa_secret' => null,
            'mfa_enabled_at' => null,
            'mfa_last_used_step' => null,
            'mfa_recovery_codes' => null,
        ])->save();
    }

    /** @return list<string> raw codes */
    public function regenerateRecoveryCodes(SecuredAccount&Model $account): array
    {
        [$raw, $hashes] = $this->makeRecoveryCodes();
        $account->forceFill(['mfa_recovery_codes' => $hashes])->save();

        return $raw;
    }

    public function remainingRecoveryCodes(SecuredAccount $account): int
    {
        return count($account->mfa_recovery_codes ?? []);
    }

    /**
     * Verify a sign-in challenge: a TOTP code (replay-protected) or a
     * single-use recovery code. Returns "totp", "recovery" or null.
     */
    public function verifyChallenge(SecuredAccount&Model $account, string $input): ?string
    {
        if (! $account->hasMfaEnabled()) {
            return null;
        }

        $input = trim($input);

        if (preg_match('/^[A-Za-z0-9]{5}-[A-Za-z0-9]{5}$/', $input)) {
            $hash = $this->hashRecoveryCode($input);
            $codes = $account->mfa_recovery_codes ?? [];
            foreach ($codes as $i => $stored) {
                if (hash_equals($stored, $hash)) {
                    unset($codes[$i]);
                    $account->forceFill(['mfa_recovery_codes' => array_values($codes)])->save();

                    return 'recovery';
                }
            }

            return null;
        }

        $step = $this->totp->verify($account->mfa_secret, $input, $account->mfa_last_used_step);
        if ($step === null) {
            return null;
        }
        $account->forceFill(['mfa_last_used_step' => $step])->save();

        return 'totp';
    }

    /** @return array{0:list<string>,1:list<string>} [raw, hashes] */
    private function makeRecoveryCodes(): array
    {
        $raw = [];
        for ($i = 0; $i < self::RECOVERY_CODE_COUNT; $i++) {
            $raw[] = Str::lower(Str::random(5).'-'.Str::random(5));
        }

        return [$raw, array_map(fn ($c) => $this->hashRecoveryCode($c), $raw)];
    }

    private function hashRecoveryCode(string $code): string
    {
        return hash('sha256', Str::lower(trim($code)));
    }
}
