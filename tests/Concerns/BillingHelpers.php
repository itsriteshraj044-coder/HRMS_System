<?php

namespace Tests\Concerns;

use App\Models\Plan;

trait BillingHelpers
{
    protected function plan(array $overrides = []): Plan
    {
        static $n = 0;
        $n++;

        return Plan::create(array_merge([
            'key' => 'plan_'.$n.'_'.uniqid(),
            'name' => 'Plan '.$n,
            'billing_model' => 'fixed',
            'billing_interval' => 'monthly',
            'currency' => 'INR',
            'price_minor' => 100000,
            'trial_days' => 14,
            'grace_days' => 7,
            'modules' => ['attendance', 'leave'],
            'features' => ['api_access' => false, 'custom_domain' => true, 'white_label' => true, 'data_export' => true, 'priority_support' => false],
        ], $overrides));
    }
}
