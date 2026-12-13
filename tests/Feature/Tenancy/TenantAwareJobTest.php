<?php

namespace Tests\Feature\Tenancy;

use App\Enums\TenantStatus;
use App\Jobs\Concerns\TenantAware;
use App\Models\TenantSetting;
use App\Support\Tenancy\Exceptions\TenantContextMissing;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Queue\InteractsWithQueue;
use Tests\TestCase;

class ProbeTenantJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, TenantAware;

    public static array $seen = [];

    public function handle(): void
    {
        self::$seen[] = TenantSetting::query()->where('group', 'probe')->pluck('value')->all();
    }
}

class TenantAwareJobTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        ProbeTenantJob::$seen = [];
    }

    public function test_job_runs_inside_the_tenant_captured_at_dispatch(): void
    {
        $a = $this->tenant(['slug' => 'alpha']);
        $b = $this->tenant(['slug' => 'bravo']);
        $this->asTenant($a, fn () => TenantSetting::create(['group' => 'probe', 'key' => 'k', 'value' => 'A']));
        $this->asTenant($b, fn () => TenantSetting::create(['group' => 'probe', 'key' => 'k', 'value' => 'B']));

        $this->asTenant($b, fn () => ProbeTenantJob::dispatch()->captureTenant());

        $this->assertSame([['B']], ProbeTenantJob::$seen);
        $this->assertFalse($this->context()->check(), 'Context must not leak after the job');
    }

    public function test_job_dispatched_without_tenant_fails(): void
    {
        $this->expectException(TenantContextMissing::class);
        ProbeTenantJob::dispatch();
    }

    public function test_job_for_suspended_tenant_is_dropped(): void
    {
        $a = $this->tenant(['slug' => 'alpha']);
        $a->update(['status' => TenantStatus::Suspended]);

        ProbeTenantJob::dispatch()->captureTenant($a->id);

        $this->assertSame([], ProbeTenantJob::$seen);
    }
}
