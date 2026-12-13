<?php

namespace App\Support\Dashboard;

use App\Models\Employee;
use App\Services\Access\RecordScope;
use App\Services\Modules\ModuleManager;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Widgets owned by the core modules (employees, organisation). */
final class CoreWidgets
{
    public static function register(): void
    {
        Widgets::register('people', function (Request $request) {
            if (! app(ModuleManager::class)->isUsable('employees') || ! Gate::allows('employees.view')) {
                return null;
            }
            $scope = app(RecordScope::class);
            $visible = $scope->visibleEmployeeIds($request->user(), 'employees.view');
            if ($visible !== null && count($visible) <= 1) {
                return null; // self-service users get their own widgets, not headcount
            }
            $base = fn () => Employee::query()->when($visible !== null, fn ($q) => $q->whereIn('id', $visible ?: [0]));
            $monthStart = now()->startOfMonth()->toDateString();

            return ['view' => 'tenant.widgets.people', 'data' => [
                'headcount' => $base()->current()->count(),
                'probation' => $base()->where('status', 'probation')->count(),
                'notice' => $base()->where('status', 'notice')->count(),
                'joiners' => $base()->whereDate('date_of_joining', '>=', $monthStart)->count(),
                'leavers' => $base()->whereIn('status', Employee::EXITED)->whereDate('exit_date', '>=', $monthStart)->count(),
                'byDepartment' => $base()->current()->with('department:id,name')->get(['id', 'department_id'])
                    ->groupBy(fn ($e) => $e->department?->name ?? __('dashboard.unassigned'))->map->count()->sortDesc()->take(6)->all(),
                'upcomingBirthdays' => $base()->current()->whereNotNull('date_of_birth')->get(['id', 'public_id', 'first_name', 'last_name', 'display_name', 'date_of_birth', 'photo_path'])
                    ->filter(function ($e) {
                        $next = $e->date_of_birth->copy()->year(now()->year);
                        if ($next->lt(now()->startOfDay())) {
                            $next->addYear();
                        }

                        return $next->lte(now()->addDays(14));
                    })->sortBy(fn ($e) => $e->date_of_birth->format('md'))->take(5)->values(),
            ]];
        }, 10);
    }
}
