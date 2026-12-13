<?php

namespace App\Services\System;

use App\Support\Install\Installer;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Deployment health checks for shared hosting ("hrms:doctor" and the
 * platform System page). Each check: [key, status ok|warn|fail, detail].
 */
class SystemHealth
{
    public const HEARTBEAT_KEY = 'hrms:schedule:heartbeat';

    /** @return list<array{key:string,status:string,detail:string}> */
    public function checks(): array
    {
        $out = [];
        $add = function (string $key, string $status, string $detail = '') use (&$out) {
            $out[] = ['key' => $key, 'status' => $status, 'detail' => $detail];
        };

        $missing = collect(Installer::requirements())->reject(fn ($c) => $c['ok'])->pluck('label')->all();
        $add('requirements', $missing ? 'fail' : 'ok', $missing ? implode(', ', $missing) : PHP_VERSION);
        $add('app_key', config('app.key') ? 'ok' : 'fail');
        $add('debug_off', app()->environment('production') && config('app.debug') ? 'fail' : 'ok', config('app.debug') ? 'APP_DEBUG=true' : 'APP_DEBUG=false');
        $add('https', str_starts_with((string) config('app.url'), 'https://') ? 'ok' : 'warn', (string) config('app.url'));

        try {
            DB::connection()->getPdo();
            $add('database', 'ok', DB::connection()->getDriverName());
        } catch (\Throwable $e) {
            $add('database', 'fail', mb_substr($e->getMessage(), 0, 200));

            return $out;
        }

        try {
            // Read the migrator directly (a nested Artisan call would clobber the caller's output).
            $migrator = app('migrator');
            $files = $migrator->getMigrationFiles(array_merge([database_path('migrations')], $migrator->paths()));
            $ran = $migrator->getRepository()->repositoryExists() ? $migrator->getRepository()->getRan() : [];
            $pending = count(array_diff(array_keys($files), $ran));
            $add('migrations', $pending ? 'fail' : 'ok', $pending ? $pending.' pending' : 'up to date');
        } catch (\Throwable $e) {
            $add('migrations', 'warn', mb_substr($e->getMessage(), 0, 200));
        }

        $beat = Cache::get(self::HEARTBEAT_KEY);
        $add('scheduler', $beat && now()->diffInMinutes($beat, true) <= 10 ? 'ok' : 'fail', $beat ? 'last run '.\Illuminate\Support\Carbon::parse($beat)->diffForHumans() : 'never — add the cron job');

        if (Schema::hasTable('jobs')) {
            $stale = DB::table('jobs')->where('available_at', '<', now()->subMinutes(15)->timestamp)->count();
            $add('queue', $stale ? 'warn' : 'ok', $stale ? $stale.' job(s) waiting > 15 min' : 'no backlog');
        }
        if (Schema::hasTable('failed_jobs')) {
            $failed = DB::table('failed_jobs')->count();
            $add('failed_jobs', $failed ? 'warn' : 'ok', (string) $failed);
        }

        $writable = collect([storage_path('app'), storage_path('framework/cache'), storage_path('framework/sessions'), storage_path('framework/views'), storage_path('logs'), base_path('bootstrap/cache')])
            ->reject(fn ($d) => is_dir($d) && is_writable($d))->values()->all();
        $add('storage', $writable ? 'fail' : 'ok', $writable ? implode(', ', $writable) : 'writable');

        $backups = app(BackupService::class)->list();
        $latest = collect($backups)->firstWhere('type', 'db');
        $add('backups', $latest && $latest['created_at']->gt(now()->subDays(2)) ? 'ok' : 'warn', $latest ? 'latest '.$latest['created_at']->diffForHumans() : 'no database backup yet');
        try {
            $encrypted = BackupCrypto::enabled();
            $add('backup_encryption', $encrypted ? 'ok' : 'warn', $encrypted ? 'archives encrypted (XChaCha20-Poly1305)' : 'HRMS_BACKUP_KEY not set — backups are not encrypted');
        } catch (\RuntimeException $e) {
            $add('backup_encryption', 'fail', $e->getMessage());
        }

        $add('installed', Installer::isInstalled() ? 'ok' : 'warn', Installer::isInstalled() ? 'locked' : 'installer is open');

        return $out;
    }

    public function healthy(): bool
    {
        return collect($this->checks())->every(fn ($c) => $c['status'] !== 'fail');
    }
}
