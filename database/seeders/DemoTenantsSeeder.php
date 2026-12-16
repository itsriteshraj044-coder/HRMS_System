<?php

namespace Database\Seeders;

use App\Models\Tenant;
use App\Services\Tenancy\TenantProvisioner;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * LOCAL DEVELOPMENT ONLY. Creates three workspaces from different industries.
 * Each owner gets a random temporary password (printed once) that must be
 * changed on first sign-in.
 *
 *   php artisan db:seed --class=DemoTenantsSeeder
 */
class DemoTenantsSeeder extends Seeder
{
    public function run(TenantProvisioner $provisioner): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('DemoTenantsSeeder must not run in production.');
        }

        $this->call(DatabaseSeeder::class);

        $demos = [
            ['name' => 'Northwind Software', 'slug' => 'northwind', 'industry_key' => 'software_development', 'owner_name' => 'Northwind Owner', 'owner_email' => 'owner@northwind.test', 'country_code' => 'IN', 'timezone' => 'Asia/Kolkata', 'currency' => 'INR', 'branding' => ['primary_color' => '#2563EB']],
            ['name' => 'Riverside Hospital', 'slug' => 'riverside', 'industry_key' => 'hospitals', 'owner_name' => 'Riverside Owner', 'owner_email' => 'owner@riverside.test', 'country_code' => 'AE', 'timezone' => 'Asia/Dubai', 'currency' => 'AED', 'branding' => ['primary_color' => '#0F766E']],
            ['name' => 'Urban Threads Retail', 'slug' => 'urban-threads', 'industry_key' => 'retail', 'owner_name' => 'Urban Owner', 'owner_email' => 'owner@urbanthreads.test', 'country_code' => 'GB', 'timezone' => 'Europe/London', 'currency' => 'GBP', 'trial_days' => 14, 'branding' => ['primary_color' => '#BE185D']],
        ];

        foreach ($demos as $demo) {
            if (Tenant::query()->where('slug', $demo['slug'])->exists()) {
                $this->command?->warn("Skipping existing tenant {$demo['slug']}");

                continue;
            }
            $password = Str::password(16);
            $result = $provisioner->provision($demo + ['owner_password' => $password]);
            $this->command?->info("{$result->tenant->name} (/t/{$result->tenant->slug}) owner {$result->owner->email} temporary password: {$password}");
        }
    }
}
