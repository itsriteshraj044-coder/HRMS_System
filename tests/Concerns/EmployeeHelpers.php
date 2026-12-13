<?php

namespace Tests\Concerns;

use App\Models\Employee;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Hr\EmployeeService;

trait EmployeeHelpers
{
    protected function employee(Tenant $tenant, array $data = [], ?User $user = null): Employee
    {
        return $this->asTenant($tenant, function () use ($data, $user) {
            $e = app(EmployeeService::class)->create(array_merge([
                'first_name' => 'Emp'.random_int(1000, 9999),
                'last_name' => 'Test',
                'date_of_joining' => now()->subYear()->toDateString(),
                'employment_type' => 'full_time',
                'status' => 'active',
            ], $data));
            if ($user) {
                $e->forceFill(['user_id' => $user->id])->save();
            }

            return $e->fresh();
        });
    }
}
