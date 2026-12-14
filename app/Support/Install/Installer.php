<?php

namespace App\Support\Install;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Installation state and helpers for the web installer.
 *
 * "Installed" = the lock file exists (written at the end of installation),
 * or HRMS_INSTALLED=true. Until then every web request is sent to /install,
 * and the installer runs on file sessions/cache (no database needed).
 */
final class Installer
{
    public const REQUIRED_PHP = '8.3.0';

    public const EXTENSIONS = ['bcmath', 'ctype', 'curl', 'dom', 'fileinfo', 'intl', 'mbstring', 'openssl', 'pdo', 'tokenizer', 'xml', 'zip', 'sodium', 'gd'];

    public static function lockPath(): string
    {
        return (string) config('hrms.install.lock', storage_path('app/installed.json'));
    }

    public static function envPath(): string
    {
        return (string) config('hrms.install.env_path', base_path('.env'));
    }

    public static function isInstalled(): bool
    {
        $flag = config('hrms.installed');
        if ($flag !== null && $flag !== '') {
            return filter_var($flag, FILTER_VALIDATE_BOOLEAN);
        }
        if (app()->runningUnitTests()) {
            return true;
        }

        return is_file(self::lockPath());
    }

    /**
     * Prepare a not-yet-installed app so the installer can run: create .env
     * from .env.example with a fresh key, and switch to file session/cache.
     */
    public static function bootstrapForInstall(): void
    {
        $env = self::envPath();
        if (! is_file($env) && is_file(base_path('.env.example'))) {
            $key = 'base64:'.base64_encode(random_bytes(32));
            $content = (string) file_get_contents(base_path('.env.example'));
            // A live server must never start in debug/local mode, not even before installation.
            $content = preg_replace(
                ['/^APP_KEY=.*$/m', '/^APP_ENV=.*$/m', '/^APP_DEBUG=.*$/m'],
                ['APP_KEY='.$key, 'APP_ENV=production', 'APP_DEBUG=false'],
                $content
            );
            @file_put_contents($env, $content);
            config(['app.key' => $key]);
        }
        if (! config('app.key')) {
            config(['app.key' => 'base64:'.base64_encode(random_bytes(32))]);
        }
        // Errors during installation are logged (storage/logs) instead of exposing paths and settings publicly.
        config(['app.debug' => false, 'session.driver' => 'file', 'cache.default' => 'file', 'queue.default' => 'sync']);
    }

    /** @return list<array{label:string, ok:bool, detail:string}> */
    public static function requirements(): array
    {
        $checks = [['label' => 'PHP '.self::REQUIRED_PHP.'+', 'ok' => version_compare(PHP_VERSION, self::REQUIRED_PHP, '>='), 'detail' => PHP_VERSION]];
        foreach (self::EXTENSIONS as $ext) {
            $checks[] = ['label' => 'ext-'.$ext, 'ok' => extension_loaded($ext), 'detail' => extension_loaded($ext) ? 'loaded' : 'missing'];
        }
        $checks[] = ['label' => 'PDO MySQL', 'ok' => extension_loaded('pdo_mysql'), 'detail' => extension_loaded('pdo_mysql') ? 'loaded' : 'missing'];
        foreach ([storage_path(), storage_path('framework'), storage_path('logs'), base_path('bootstrap/cache')] as $dir) {
            $checks[] = ['label' => 'Writable: '.Str::after($dir, base_path().DIRECTORY_SEPARATOR), 'ok' => is_dir($dir) && is_writable($dir), 'detail' => is_writable($dir) ? 'ok' : 'not writable'];
        }
        $envDir = dirname(self::envPath());
        $checks[] = ['label' => 'Writable: .env', 'ok' => is_file(self::envPath()) ? is_writable(self::envPath()) : is_writable($envDir), 'detail' => ''];

        return $checks;
    }

    public static function requirementsMet(): bool
    {
        if (app()->runningUnitTests() && config('hrms.install.assume_requirements')) {
            return true; // test runners may not load every production extension
        }
        // PDO MySQL is optional when another driver is chosen (e.g. testing).
        return collect(self::requirements())->reject(fn ($c) => $c['label'] === 'PDO MySQL')->every(fn ($c) => $c['ok']);
    }

    /** Try a connection with the given settings; returns an error message or null. */
    public static function testConnection(array $db): ?string
    {
        config(['database.connections.install_check' => self::connectionConfig($db)]);
        try {
            DB::purge('install_check');
            DB::connection('install_check')->getPdo();
            DB::connection('install_check')->select('select 1');

            return null;
        } catch (\Throwable $e) {
            return Str::limit(preg_replace('/\s+/', ' ', $e->getMessage()), 300);
        } finally {
            DB::purge('install_check');
        }
    }

    public static function connectionConfig(array $db): array
    {
        if (($db['driver'] ?? 'mysql') === 'sqlite') {
            return ['driver' => 'sqlite', 'database' => $db['database'], 'prefix' => '', 'foreign_key_constraints' => true];
        }

        return [
            'driver' => $db['driver'] ?? 'mysql', 'host' => $db['host'], 'port' => (int) ($db['port'] ?: 3306), 'database' => $db['database'],
            'username' => $db['username'], 'password' => $db['password'] ?? '', 'charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci',
            'prefix' => '', 'strict' => true, 'engine' => null,
        ];
    }

    public static function writeLock(array $info): void
    {
        @mkdir(dirname(self::lockPath()), 0750, true);
        file_put_contents(self::lockPath(), json_encode($info + ['installed_at' => now()->toIso8601String(), 'version' => config('hrms.version')], JSON_PRETTY_PRINT));
    }
}
