<?php

namespace Tests\Feature\Tenancy;

use App\Models\AuditLog;
use App\Models\Role;
use App\Models\TenantMembership;
use App\Models\TenantModule;
use App\Models\TenantSetting;
use App\Support\Tenancy\Exceptions\CrossTenantWrite;
use App\Support\Tenancy\Exceptions\TenantContextMissing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TenantIsolationTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    public function test_querying_tenant_owned_data_without_context_fails_closed(): void
    {
        $this->tenant();

        $this->expectException(TenantContextMissing::class);
        TenantSetting::query()->get();
    }

    public function test_writing_tenant_owned_data_without_context_fails_closed(): void
    {
        $this->expectException(TenantContextMissing::class);
        TenantSetting::create(['group' => 'x', 'key' => 'y', 'value' => 1]);
    }

    public function test_each_tenant_only_sees_its_own_records(): void
    {
        $a = $this->tenant(['slug' => 'alpha']);
        $b = $this->tenant(['slug' => 'bravo', 'industry_key' => 'hospitals']);

        $this->asTenant($a, fn () => TenantSetting::create(['group' => 'test', 'key' => 'secret', 'value' => 'A-only']));
        $this->asTenant($b, fn () => TenantSetting::create(['group' => 'test', 'key' => 'secret', 'value' => 'B-only']));

        $this->asTenant($a, function () use ($a) {
            $values = TenantSetting::where('group', 'test')->pluck('value')->all();
            $this->assertSame(['A-only'], $values);
            $this->assertTrue(Role::query()->get()->every(fn ($r) => $r->tenant_id === $a->id));
            $this->assertTrue(TenantModule::query()->get()->every(fn ($m) => $m->tenant_id === $a->id));
            $this->assertTrue(TenantMembership::query()->get()->every(fn ($m) => $m->tenant_id === $a->id));
            $this->assertTrue(AuditLog::query()->get()->every(fn ($l) => $l->tenant_id === $a->id));
        });
    }

    public function test_find_by_id_cannot_reach_another_tenants_record(): void
    {
        $a = $this->tenant(['slug' => 'alpha']);
        $b = $this->tenant(['slug' => 'bravo']);

        $bSetting = $this->asTenant($b, fn () => TenantSetting::create(['group' => 'test', 'key' => 'k', 'value' => 'B']));
        $bRole = $this->asTenant($b, fn () => Role::where('key', 'owner')->first());

        $this->asTenant($a, function () use ($bSetting, $bRole) {
            $this->assertNull(TenantSetting::find($bSetting->id));
            $this->assertNull(Role::find($bRole->id));
            $this->assertSame(0, TenantSetting::whereKey($bSetting->id)->update(['value' => 'hacked']));
            $this->assertSame(0, TenantSetting::whereKey($bSetting->id)->delete());
        });

        $this->assertSame('B', $this->asTenant($b, fn () => TenantSetting::find($bSetting->id)->value));
    }

    public function test_create_is_stamped_with_active_tenant(): void
    {
        $a = $this->tenant();
        $setting = $this->asTenant($a, fn () => TenantSetting::create(['group' => 'g', 'key' => 'k', 'value' => 1]));

        $this->assertSame($a->id, $setting->tenant_id);
    }

    public function test_creating_a_record_for_another_tenant_is_rejected(): void
    {
        $a = $this->tenant(['slug' => 'alpha']);
        $b = $this->tenant(['slug' => 'bravo']);

        $this->expectException(CrossTenantWrite::class);
        $this->asTenant($a, function () use ($b) {
            $s = new TenantSetting(['group' => 'g', 'key' => 'k', 'value' => 1]);
            $s->tenant_id = $b->id;
            $s->save();
        });
    }

    public function test_tenant_id_cannot_be_reassigned(): void
    {
        $a = $this->tenant(['slug' => 'alpha']);
        $b = $this->tenant(['slug' => 'bravo']);
        $setting = $this->asTenant($a, fn () => TenantSetting::create(['group' => 'g', 'key' => 'k', 'value' => 1]));

        $this->expectException(CrossTenantWrite::class);
        $this->asTenant($a, function () use ($setting, $b) {
            $setting->tenant_id = $b->id;
            $setting->save();
        });
    }

    public function test_run_as_restores_previous_context_and_bypass_is_explicit(): void
    {
        $a = $this->tenant(['slug' => 'alpha']);
        $b = $this->tenant(['slug' => 'bravo']);

        $this->asTenant($a, function () use ($a, $b) {
            $this->asTenant($b, fn () => $this->assertSame($b->id, $this->context()->id()));
            $this->assertSame($a->id, $this->context()->id());

            $all = $this->context()->bypass(fn () => Role::query()->where('guard', 'tenant')->distinct()->pluck('tenant_id')->sort()->values()->all());
            $this->assertSame([$a->id, $b->id], $all);
            $this->assertFalse($this->context()->isBypassed());
        });

        $this->assertFalse($this->context()->check());
    }

    public function test_run_as_disables_an_outer_bypass(): void
    {
        $a = $this->tenant(['slug' => 'alpha']);
        $this->tenant(['slug' => 'bravo']);

        $this->context()->bypass(function () use ($a) {
            $this->asTenant($a, function () use ($a) {
                $this->assertFalse($this->context()->isBypassed());
                $this->assertSame([$a->id], Role::query()->distinct()->pluck('tenant_id')->all());
            });
            $this->assertTrue($this->context()->isBypassed());
        });
    }
}
