<?php

namespace Tests\Feature\System;

use App\Services\System\ReleaseUpdater;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ReleaseUpdaterTest extends TestCase
{
    use RefreshDatabase;

    // Same as the other System tests: the first test in the process decides whether the catalogue is seeded.
    protected bool $seed = true;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = storage_path('framework/testing/release-'.uniqid());
        File::ensureDirectoryExists($this->dir);
        config([
            'hrms.deploy.release_file' => $this->dir.'/release.json',
            'hrms.deploy.state_file' => $this->dir.'/state.json',
            'hrms.deploy.backup' => false,
        ]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    public function test_without_release_file_nothing_happens(): void
    {
        $this->assertSame('no-release-file', app(ReleaseUpdater::class)->run()['status']);
        $this->assertFileDoesNotExist($this->dir.'/state.json');
    }

    public function test_new_release_is_applied_once_and_site_stays_up(): void
    {
        file_put_contents($this->dir.'/release.json', json_encode(['release' => 'abc123']));

        $this->artisan('hrms:post-deploy')->assertExitCode(0);
        $state = json_decode((string) file_get_contents($this->dir.'/state.json'), true);
        $this->assertSame(['abc123', 'done'], [$state['release'], $state['status']]);
        $this->assertFalse(app()->isDownForMaintenance());

        $this->assertSame('up-to-date', app(ReleaseUpdater::class)->run()['status']);

        file_put_contents($this->dir.'/release.json', json_encode(['release' => 'def456']));
        $this->assertSame('updated', app(ReleaseUpdater::class)->run()['status']);
    }

    public function test_gives_up_after_repeated_failures(): void
    {
        file_put_contents($this->dir.'/release.json', json_encode(['release' => 'bad']));
        file_put_contents($this->dir.'/state.json', json_encode([
            'release' => 'bad', 'status' => 'failed', 'attempts' => ReleaseUpdater::MAX_ATTEMPTS, 'error' => 'boom',
        ]));

        $this->assertSame('gave-up', app(ReleaseUpdater::class)->run()['status']);
    }
}
