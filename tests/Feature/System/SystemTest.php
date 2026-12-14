<?php

namespace Tests\Feature\System;

use App\Models\PlatformAdmin;
use App\Services\System\BackupService;
use App\Support\Install\EnvWriter;
use App\Support\Install\Installer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class SystemTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private string $tmp;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tmp = sys_get_temp_dir().DIRECTORY_SEPARATOR.'hrms-test-'.bin2hex(random_bytes(4));
        File::ensureDirectoryExists($this->tmp);
        config(['hrms.backups.path' => $this->tmp.'/backups', 'hrms.install.lock' => $this->tmp.'/installed.json', 'hrms.install.env_path' => $this->tmp.'/.env']);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->tmp);
        parent::tearDown();
    }

    public function test_database_and_files_backup_list_and_prune(): void
    {
        $svc = app(BackupService::class);
        $name = $svc->backupDatabase();
        $this->assertMatchesRegularExpression('/^hrms-db-\d{8}-\d{6}\.sql\.gz$/', $name);
        $sql = gzdecode(file_get_contents($svc->path($name)));
        $this->assertStringContainsString('CREATE TABLE', $sql);
        $this->assertMatchesRegularExpression('/INSERT INTO [`"]modules[`"]/', $sql, 'Catalogue rows are dumped');
        $this->assertFileExists($this->tmp.'/backups/.htaccess');

        $files = $svc->backupFiles();
        $this->assertNotNull($files);
        $this->assertCount(2, $svc->list());

        // An old archive is pruned; the newest of each kind is kept.
        $old = $this->tmp.'/backups/hrms-db-20200101-000000.sql.gz';
        file_put_contents($old, gzencode('-- old'));
        touch($old, now()->subDays(60)->timestamp);
        $this->assertSame(1, $svc->prune(14));
        $this->assertFileDoesNotExist($old);
        $this->assertCount(2, $svc->list());

        $this->expectException(\RuntimeException::class);
        $svc->path('../.env');
    }

    public function test_restore_parser_handles_semicolons_and_quotes_in_values(): void
    {
        $svc = app(BackupService::class);
        $dump = "-- test dump\nCREATE TABLE restore_probe (id integer primary key, note text);\nINSERT INTO restore_probe (id, note) VALUES\n(1, 'a; b'),\n(2, 'it''s; fine');\n";
        $name = 'hrms-db-20260101-000000.sql.gz';
        File::ensureDirectoryExists($this->tmp.'/backups');
        file_put_contents($this->tmp.'/backups/'.$name, gzencode($dump));
        $this->assertSame(2, $svc->restoreDatabase($name));
        $this->assertSame(['a; b', "it's; fine"], DB::table('restore_probe')->orderBy('id')->pluck('note')->all());
    }

    public function test_backups_are_encrypted_with_the_backup_key_and_restorable(): void
    {
        config(['hrms.backups.encryption_key' => \App\Services\System\BackupCrypto::generateKey()]);
        $svc = app(\App\Services\System\BackupService::class);
        $name = $svc->backupDatabase();
        $this->assertStringEndsWith('.sql.gz.enc', $name);
        $path = $this->tmp.'/backups/'.$name;
        $this->assertTrue(\App\Services\System\BackupCrypto::isEncrypted($path));
        $this->assertFileDoesNotExist(substr($path, 0, -4), 'Plaintext archive removed');
        $this->assertStringNotContainsString('INSERT INTO', (string) @gzdecode(substr(file_get_contents($path), 32)));

        // Round trip, wrong key and tampering are detected.
        $plain = $this->tmp.'/plain.sql.gz';
        \App\Services\System\BackupCrypto::decryptFile($path, $plain);
        $this->assertStringContainsString('-- HRMS database backup', gzdecode(file_get_contents($plain)));
        try {
            \App\Services\System\BackupCrypto::decryptFile($path, $this->tmp.'/x', sodium_crypto_secretstream_xchacha20poly1305_keygen());
            $this->fail('Wrong key must fail');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('wrong key', $e->getMessage());
        }
        $bytes = file_get_contents($path);
        $bytes[40] = chr(ord($bytes[40]) ^ 1);
        file_put_contents($this->tmp.'/tampered.enc', $bytes);
        $this->expectException(\RuntimeException::class);
        \App\Services\System\BackupCrypto::decryptFile($this->tmp.'/tampered.enc', $this->tmp.'/y');
    }

    public function test_encrypted_backup_restores(): void
    {
        config(['hrms.backups.encryption_key' => \App\Services\System\BackupCrypto::generateKey()]);
        $svc = app(\App\Services\System\BackupService::class);
        $dump = "-- test dump\nCREATE TABLE enc_probe (id integer primary key, note text);\nINSERT INTO enc_probe (id, note) VALUES\n(1, 'secret; value');\n";
        File::ensureDirectoryExists($this->tmp.'/backups');
        $plain = $this->tmp.'/backups/hrms-db-20260101-000000.sql.gz';
        file_put_contents($plain, gzencode($dump));
        \App\Services\System\BackupCrypto::encryptFile($plain, $plain.'.enc');
        unlink($plain);
        $this->assertSame(2, $svc->restoreDatabase('hrms-db-20260101-000000.sql.gz.enc'));
        $this->assertSame('secret; value', DB::table('enc_probe')->value('note'));
        $this->assertSame(['hrms-db-20260101-000000.sql.gz.enc'], array_column($svc->list(), 'name'));
    }

    public function test_platform_system_page_backup_download_and_permissions(): void
    {
        $admin = $this->platformAdmin('super_admin');
        $this->actingAs($admin, 'platform')->get('/platform/system')->assertOk()->assertSee(__('system.checks.database'));
        $this->post('/platform/system/backups')->assertRedirect();
        $list = app(BackupService::class)->list();
        $this->assertNotEmpty($list);
        $this->get('/platform/system/backups/'.$list[0]['name'])->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->get('/platform/system/backups/..%2F.env')->assertNotFound();
        $this->delete('/platform/system/backups/'.$list[0]['name'])->assertRedirect();

        $support = $this->platformAdmin('support_admin');
        $this->actingAs($support, 'platform')->get('/platform/system')->assertOk()->assertDontSee(__('system.backup_now'));
        $this->post('/platform/system/backups')->assertForbidden();
    }

    public function test_doctor_command_reports_checks(): void
    {
        $code = Artisan::call('hrms:doctor');
        $out = Artisan::output();
        $this->assertStringContainsString('database', $out);
        $this->assertStringContainsString('scheduler', $out);
        $this->assertSame(1, $code, 'No cron heartbeat yet, so the doctor reports a problem');
    }

    public function test_package_refuses_dev_dependencies(): void
    {
        if (! is_dir(base_path('vendor/phpunit'))) {
            $this->markTestSkipped('Dev dependencies not installed.');
        }
        if (! is_file(public_path('build/manifest.json'))) {
            $this->assertSame(1, Artisan::call('hrms:package', ['--output' => $this->tmp]));

            return;
        }
        $this->assertSame(1, Artisan::call('hrms:package', ['--output' => $this->tmp]));
        $this->assertStringContainsString('Dev dependencies', Artisan::output());
    }

    public function test_env_writer_quotes_values(): void
    {
        $path = $this->tmp.'/.env';
        file_put_contents($path, "APP_NAME=Old\n# DB_PASSWORD=\n");
        EnvWriter::set($path, ['APP_NAME' => 'My "HR" $App', 'DB_PASSWORD' => 'p@ss word', 'NEW_KEY' => 'x']);
        $env = file_get_contents($path);
        $this->assertStringContainsString('APP_NAME="My \"HR\" \$App"', $env);
        $this->assertStringContainsString('DB_PASSWORD="p@ss word"', $env);
        $this->assertStringContainsString('NEW_KEY=x', $env);
        $this->expectException(\InvalidArgumentException::class);
        EnvWriter::set($path, ['bad key' => 'x']);
    }

    public function test_installer_is_reachable_on_any_host_before_installation(): void
    {
        config(['hrms.installed' => false, 'hrms.install.assume_requirements' => true]);
        // A hosting domain that is not (yet) a central domain must still reach the installer (not 404 / DB lookup).
        $this->get('http://new-site.hostingersite.test/')->assertRedirect('/install');
        $this->get('http://new-site.hostingersite.test/install')->assertOk()->assertSee(__('install.requirements'));
    }

    public function test_web_installer_flow_and_lock(): void
    {
        config(['hrms.installed' => false, 'hrms.install.assume_requirements' => true]);
        $original = config('database.default');
        file_put_contents($this->tmp.'/.env', "APP_KEY=base64:test\nDB_CONNECTION=sqlite\n");

        $this->get('/')->assertRedirect('/install');
        $this->get('/install')->assertOk()->assertSee(__('install.requirements'));
        $this->get('/install/application')->assertRedirect('/install/database');

        $this->post('/install/database', ['driver' => 'mysql', 'host' => '127.0.0.1', 'port' => 1, 'database' => 'nope', 'username' => 'nope'])->assertSessionHasErrors('database');
        $this->post('/install/database', ['driver' => 'sqlite', 'database' => ':memory:'])->assertRedirect('/install/application');
        $this->assertStringContainsString('DB_CONNECTION=sqlite', file_get_contents($this->tmp.'/.env'));

        // The database step switched this app to the freshly migrated + seeded installer database.
        $this->assertSame('installer', config('database.default'));
        $this->post('/install/application', ['app_name' => 'Acme HR', 'app_url' => 'https://hr.acme.test', 'central_domain' => 'hr.acme.test',
            'admin_name' => 'Root', 'admin_email' => 'root@acme.test', 'admin_password' => 'weak', 'admin_password_confirmation' => 'weak'])->assertSessionHasErrors('admin_password');

        $response = $this->post('/install/application', ['app_name' => 'Acme HR', 'app_url' => 'https://hr.acme.test', 'central_domain' => 'hr.acme.test',
            'admin_name' => 'Root', 'admin_email' => 'root@acme.test', 'admin_password' => 'Str0ng!Passw0rd', 'admin_password_confirmation' => 'Str0ng!Passw0rd']);
        $response->assertRedirect('/install/done');
        $this->assertFileExists($this->tmp.'/installed.json');
        $this->assertTrue(PlatformAdmin::query()->where('email', 'root@acme.test')->exists());
        $env = file_get_contents($this->tmp.'/.env');
        $this->assertStringContainsString('APP_URL=https://hr.acme.test', $env);
        $this->assertStringContainsString('APP_DEBUG=false', $env);

        config(['hrms.installed' => null]);
        $this->assertTrue(Installer::isInstalled());
        $this->get('/install')->assertNotFound();
        $this->get('/install/done')->assertOk();

        // Hand the shared in-memory test connection back for the following tests.
        \Illuminate\Support\Facades\DB::purge('installer');
        config(['database.default' => $original]);
    }
}
