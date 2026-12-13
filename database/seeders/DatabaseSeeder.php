<?php

namespace Database\Seeders;

use App\Services\Catalogue\CatalogueSynchronizer;
use Illuminate\Database\Seeder;

/**
 * Production-safe seed: catalogues only (modules, permissions, industry
 * templates, platform roles). It never creates users or passwords —
 * create the first Super Admin with `php artisan hrms:platform-admin`.
 */
class DatabaseSeeder extends Seeder
{
    public function run(CatalogueSynchronizer $catalogue): void
    {
        $counts = $catalogue->sync();

        $this->command?->info('Catalogue synced: '.json_encode($counts));
    }
}
