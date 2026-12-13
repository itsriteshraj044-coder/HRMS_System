<?php

namespace App\Services\Support;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Gap-free, concurrency-safe counters (row lock per scope/period).
 * Must be called inside the caller's transaction so a rolled-back document
 * also rolls back its number.
 */
class NumberSequence
{
    public function next(string $scope, ?int $tenantId = null, string $period = ''): int
    {
        return DB::transaction(function () use ($scope, $tenantId, $period) {
            for ($attempt = 0; $attempt < 3; $attempt++) {
                $row = DB::table('number_sequences')
                    ->where('scope', $scope)->where('period', $period)
                    ->where(fn ($q) => $tenantId === null ? $q->whereNull('tenant_id') : $q->where('tenant_id', $tenantId))
                    ->lockForUpdate()->first();

                if ($row !== null) {
                    DB::table('number_sequences')->where('id', $row->id)->update(['next_value' => $row->next_value + 1, 'updated_at' => now()]);

                    return (int) $row->next_value;
                }

                try {
                    DB::table('number_sequences')->insert([
                        'tenant_id' => $tenantId, 'scope' => $scope, 'period' => $period,
                        'next_value' => 2, 'created_at' => now(), 'updated_at' => now(),
                    ]);

                    return 1;
                } catch (QueryException) {
                    // Another request created the row first; lock and retry.
                }
            }

            throw new \RuntimeException("Could not allocate number for [{$scope}].");
        });
    }

    /** e.g. format('INV', 2026, 42) → INV-2026-000042 */
    public function formatted(string $prefix, string $scope, ?int $tenantId = null, ?string $period = null, int $pad = 6): string
    {
        $period ??= now()->format('Y');
        $n = $this->next($scope, $tenantId, $period);

        return trim($prefix.'-'.($period !== '' ? $period.'-' : '').str_pad((string) $n, $pad, '0', STR_PAD_LEFT), '-');
    }
}
