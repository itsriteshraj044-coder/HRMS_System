<?php

namespace Tests\Unit;

use App\Services\Auth\Totp;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class TotpTest extends TestCase
{
    /** RFC 6238 Appendix B secret (ASCII "12345678901234567890") in base32. */
    private const RFC_SECRET = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';

    public static function rfcVectors(): array
    {
        // [unix time, expected 8-digit TOTP (SHA1)]
        return [
            [59, '94287082'],
            [1111111109, '07081804'],
            [1111111111, '14050471'],
            [1234567890, '89005924'],
            [2000000000, '69279037'],
            [20000000000, '65353130'],
        ];
    }

    #[DataProvider('rfcVectors')]
    public function test_matches_rfc6238_test_vectors(int $time, string $expected): void
    {
        $totp = new Totp;

        $this->assertSame($expected, $totp->codeAt(self::RFC_SECRET, $totp->timestep($time), 8));
        $this->assertSame(substr($expected, -6), $totp->codeAt(self::RFC_SECRET, $totp->timestep($time)));
    }

    public function test_base32_round_trip_and_secret_shape(): void
    {
        $totp = new Totp;
        $bytes = random_bytes(20);

        $this->assertSame($bytes, $totp->base32Decode($totp->base32Encode($bytes)));
        $this->assertMatchesRegularExpression('/^[A-Z2-7]{32}$/', $totp->generateSecret());
        $this->assertSame('12345678901234567890', $totp->base32Decode(self::RFC_SECRET));
    }

    public function test_verify_accepts_drift_window_and_rejects_replay(): void
    {
        $totp = new Totp;
        $now = 1_700_000_000;
        $step = $totp->timestep($now);

        $this->assertSame($step, $totp->verify(self::RFC_SECRET, $totp->codeAt(self::RFC_SECRET, $step), null, $now));
        $this->assertSame($step - 1, $totp->verify(self::RFC_SECRET, $totp->codeAt(self::RFC_SECRET, $step - 1), null, $now));
        $this->assertNull($totp->verify(self::RFC_SECRET, $totp->codeAt(self::RFC_SECRET, $step - 2), null, $now));

        // Replay: a code at or before the last accepted step is rejected.
        $this->assertNull($totp->verify(self::RFC_SECRET, $totp->codeAt(self::RFC_SECRET, $step), $step, $now));
        $this->assertNull($totp->verify(self::RFC_SECRET, 'abcdef', null, $now));
        $this->assertNull($totp->verify(self::RFC_SECRET, '12345', null, $now));
    }

    public function test_provisioning_uri_is_well_formed(): void
    {
        $uri = (new Totp)->provisioningUri('ABC', 'jo@acme.test', 'Acme HR');

        $this->assertStringStartsWith('otpauth://totp/Acme%20HR:jo%40acme.test?', $uri);
        $this->assertStringContainsString('secret=ABC', $uri);
        $this->assertStringContainsString('issuer=Acme%20HR', $uri);
    }
}
