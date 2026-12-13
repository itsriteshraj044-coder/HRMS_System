<?php

namespace App\Services\System;

use App\Support\Install\Installer;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Finishes a deployment that arrived as plain files (hPanel Git pull, FTP upload): the build writes
 * release.json with the commit id; the first scheduler run that sees a new id takes a database
 * backup, runs only new migrations, syncs the catalogue and clears stale caches.
 */
class ReleaseUpdater
{
    public const MAX_ATTEMPTS = 3;

    public function releaseFile(): string
    {
        return (string) config('hrms.deploy.release_file', base_path('release.json'));
    }

    public function stateFile(): string
    {
        return (string) config('hrms.deploy.state_file', storage_path('app/deployed-release.json'));
    }

    /** @return array{status: string, release?: string, message?: string} */
    public function run(bool $force = false): array
    {
        if (! Installer::isInstalled()) {
            return ['status' => 'not-installed'];
        }

        $release = $this->readJson($this->releaseFile());
        $id = (string) ($release['release'] ?? '');
        if ($id === '') {
            return ['status' => 'no-release-file'];
        }

        $state = $this->readJson($this->stateFile());
        $sameRelease = ($state['release'] ?? null) === $id;
        if (! $force && $sameRelease && ($state['status'] ?? null) === 'done') {
            return ['status' => 'up-to-date', 'release' => $id];
        }
        $attempts = $sameRelease ? (int) ($state['attempts'] ?? 0) : 0;
        if (! $force && $attempts >= self::MAX_ATTEMPTS) {
            return ['status' => 'gave-up', 'release' => $id, 'message' => (string) ($state['error'] ?? '')];
        }

        $this->writeState(['release' => $id, 'status' => 'running', 'attempts' => $attempts + 1, 'started_at' => now()->toIso8601String()]);

        $wentDown = false;
        try {
            if (config('hrms.deploy.backup', true)) {
                $this->call('hrms:backup', ['--no-files' => true]);
            }
            $this->call('down', ['--retry' => 60]);
            $wentDown = true;
            $this->call('migrate', ['--force' => true]);
            $this->call('hrms:catalogue');
            $this->call('optimize:clear');
        } catch (Throwable $e) {
            $this->writeState([
                'release' => $id, 'status' => 'failed', 'attempts' => $attempts + 1,
                'error' => mb_substr($e->getMessage(), 0, 1000), 'failed_at' => now()->toIso8601String(),
            ]);
            Log::error('Release update failed', ['release' => $id, 'error' => $e->getMessage()]);

            return ['status' => 'failed', 'release' => $id, 'message' => $e->getMessage()];
        } finally {
            if ($wentDown) {
                Artisan::call('up');
            }
        }

        $this->writeState(['release' => $id, 'status' => 'done', 'attempts' => $attempts + 1, 'finished_at' => now()->toIso8601String()]);
        Log::info('Release updated', ['release' => $id]);

        return ['status' => 'updated', 'release' => $id];
    }

    /** @param array<string, mixed> $params */
    private function call(string $command, array $params = []): void
    {
        $code = Artisan::call($command, $params);
        if ($code !== 0) {
            throw new \RuntimeException("{$command} exited with code {$code}: ".trim(Artisan::output()));
        }
    }

    /** @return array<string, mixed> */
    private function readJson(string $path): array
    {
        if (! is_file($path)) {
            return [];
        }
        $data = json_decode((string) file_get_contents($path), true);

        return is_array($data) ? $data : [];
    }

    /** @param array<string, mixed> $state */
    private function writeState(array $state): void
    {
        $path = $this->stateFile();
        if (! is_dir(dirname($path))) {
            mkdir(dirname($path), 0755, true);
        }
        file_put_contents($path, json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX);
    }
}
