<?php

namespace App\Services\Time;

use App\Models\AttendanceSite;
use App\Models\Employee;
use App\Models\TenantSetting;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * Where and how employees may punch.
 *
 * Modes: "open" (anywhere), "site" (at an attendance site: matching
 * office IP range, inside a geofence, or by scanning the site's rotating
 * QR code), "qr" (QR scan only). Overtime rules: minimum minutes before
 * overtime counts and rounding (down / nearest / up) to a block size.
 */
class AttendancePolicy
{
    public const MODES = ['open', 'site', 'qr'];

    public const QR_WINDOW = 30; // seconds per QR code

    /** Accuracy worse than this (metres) is not accepted for geofencing. */
    public const MAX_ACCURACY = 200;

    /** @return array{mode:string, ot_min_minutes:int, ot_round_minutes:int, ot_round_mode:string} */
    public function settings(): array
    {
        $stored = (array) (TenantSetting::query()->where('group', 'attendance')->where('key', 'policy')->value('value') ?? []);

        return [
            'mode' => in_array($stored['mode'] ?? null, self::MODES, true) ? $stored['mode'] : 'open',
            'ot_min_minutes' => max(0, (int) ($stored['ot_min_minutes'] ?? 0)),
            'ot_round_minutes' => max(0, (int) ($stored['ot_round_minutes'] ?? 0)),
            'ot_round_mode' => in_array($stored['ot_round_mode'] ?? null, ['down', 'nearest', 'up'], true) ? $stored['ot_round_mode'] : 'down',
        ];
    }

    public function save(array $values): void
    {
        $row = TenantSetting::query()->firstOrNew(['group' => 'attendance', 'key' => 'policy']);
        $row->value = array_merge($this->settings(), $values);
        $row->save();
    }

    /** Apply the overtime threshold and rounding. */
    public function overtime(int $rawMinutes): int
    {
        $s = $this->settings();
        if ($rawMinutes <= 0 || $rawMinutes < $s['ot_min_minutes']) {
            return 0;
        }
        $block = $s['ot_round_minutes'];
        if ($block <= 1) {
            return $rawMinutes;
        }

        return match ($s['ot_round_mode']) {
            'up' => (int) (ceil($rawMinutes / $block) * $block),
            'nearest' => (int) (round($rawMinutes / $block) * $block),
            default => (int) (floor($rawMinutes / $block) * $block),
        };
    }

    /** @return Collection<int, AttendanceSite> active sites this employee may use */
    public function sitesFor(Employee $employee): Collection
    {
        return AttendanceSite::query()->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('branch_id')->orWhere('branch_id', $employee->branch_id))->get();
    }

    /**
     * Decide whether this punch is allowed.
     *
     * @param  array{ip?:?string, lat?:?float, lng?:?float, accuracy?:?float, qr_site?:?int, qr_code?:?string}  $ctx
     * @return array{method:string, site_id:?int, lat:?float, lng:?float}
     */
    public function authorize(Employee $employee, array $ctx): array
    {
        $mode = $this->settings()['mode'];
        $lat = isset($ctx['lat']) ? (float) $ctx['lat'] : null;
        $lng = isset($ctx['lng']) ? (float) $ctx['lng'] : null;
        $sites = $mode === 'open' && empty($ctx['qr_code']) ? collect() : $this->sitesFor($employee);

        // QR always wins when presented (and is the only option in "qr" mode).
        if (! empty($ctx['qr_code'])) {
            $site = $sites->firstWhere('id', (int) ($ctx['qr_site'] ?? 0));
            if (! $site || ! $site->qr_enabled || ! $this->checkQr($site, (string) $ctx['qr_code'])) {
                throw ValidationException::withMessages(['action' => __('attendance.policy.errors.qr')]);
            }

            return ['method' => 'qr', 'site_id' => $site->id, 'lat' => $lat, 'lng' => $lng];
        }
        if ($mode === 'qr') {
            throw ValidationException::withMessages(['action' => __('attendance.policy.errors.qr_required')]);
        }
        if ($mode === 'open') {
            return ['method' => $lat !== null ? 'geo' : 'web', 'site_id' => null, 'lat' => $lat, 'lng' => $lng];
        }

        // "site" mode: office network or geofence.
        $ip = (string) ($ctx['ip'] ?? '');
        foreach ($sites as $site) {
            if ($ip !== '' && ! empty($site->ip_ranges) && IpUtils::checkIp($ip, $site->ip_ranges)) {
                return ['method' => 'ip', 'site_id' => $site->id, 'lat' => $lat, 'lng' => $lng];
            }
        }
        if ($lat !== null && $lng !== null) {
            $accuracy = (float) ($ctx['accuracy'] ?? 0);
            if ($accuracy > self::MAX_ACCURACY) {
                throw ValidationException::withMessages(['action' => __('attendance.policy.errors.accuracy', ['meters' => self::MAX_ACCURACY])]);
            }
            foreach ($sites as $site) {
                if ($site->hasGeofence() && self::distance($lat, $lng, $site->latitude, $site->longitude) - min($accuracy, 50) <= $site->radius_m) {
                    return ['method' => 'geo', 'site_id' => $site->id, 'lat' => $lat, 'lng' => $lng];
                }
            }
        }
        throw ValidationException::withMessages(['action' => __('attendance.policy.errors.outside')]);
    }

    public function qrCode(AttendanceSite $site, ?int $at = null): string
    {
        $window = intdiv($at ?? now()->getTimestamp(), self::QR_WINDOW);

        return substr(hash_hmac('sha256', $site->id.':'.$window, $site->qr_secret), 0, 16);
    }

    /** Accept the current and the previous code (scan-to-submit delay). */
    public function checkQr(AttendanceSite $site, string $code): bool
    {
        $now = now()->getTimestamp();

        return hash_equals($this->qrCode($site, $now), $code) || hash_equals($this->qrCode($site, $now - self::QR_WINDOW), $code);
    }

    /** Great-circle distance in metres (haversine). */
    public static function distance(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $r = 6371000;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return 2 * $r * asin(min(1, sqrt($a)));
    }
}
