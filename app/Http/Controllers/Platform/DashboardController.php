<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Services\Platform\PlatformMetrics;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(PlatformMetrics $metrics): View
    {
        return view('platform.dashboard', [
            'summary' => $metrics->summary(),
            'industries' => $metrics->industryDistribution(),
            'growth' => $metrics->growth(),
            'activity' => $metrics->recentActivity(),
            'recentTenants' => $metrics->recentTenants(),
            'health' => $metrics->health(),
            'commercial' => auth('platform')->user()->can('billing.view') ? $metrics->commercial() : null,
        ]);
    }
}
