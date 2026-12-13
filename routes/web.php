<?php

use App\Http\Controllers\BrandingAssetController;
use Illuminate\Support\Facades\Route;

// Web installer (404 once installed).
Route::prefix('install')->name('install.')->middleware('throttle:30,1')->group(function () {
    Route::get('/', [\App\Http\Controllers\InstallController::class, 'welcome'])->name('welcome');
    Route::get('database', [\App\Http\Controllers\InstallController::class, 'database'])->name('database');
    Route::post('database', [\App\Http\Controllers\InstallController::class, 'saveDatabase'])->name('database.save');
    Route::get('application', [\App\Http\Controllers\InstallController::class, 'application'])->name('application');
    Route::post('application', [\App\Http\Controllers\InstallController::class, 'finish'])->name('finish');
    Route::get('done', [\App\Http\Controllers\InstallController::class, 'done'])->name('done');
});

/*
| Central (platform) routes. Only reachable on hosts listed in
| config('hrms.central_domains'); tenant domains are rewritten to
| routes/tenant.php by the MapTenantDomain middleware ("branding" is a
| passthrough path so logos also load on tenant domains).
*/

Route::view('/', 'platform.landing')->name('landing');

// Public branding assets (logos are shown on login pages). Only files
// recorded on that tenant's branding row are served; see controller.
Route::get('branding/{tenant}/{asset}', BrandingAssetController::class)
    ->where(['tenant' => '[0-9A-HJKMNP-TV-Za-hjkmnp-tv-z]{26}', 'asset' => '[a-z_]+'])
    ->middleware('throttle:120,1')
    ->name('branding.asset');

// Payment gateway webhooks (signature-verified, CSRF-exempt, idempotent).
Route::post('webhooks/billing/{gateway}', \App\Http\Controllers\BillingWebhookController::class)
    ->where('gateway', 'razorpay|stripe|paypal')
    ->middleware('throttle:120,1')
    ->name('webhooks.billing');

// Browser CSP violation reports (CSRF-exempt, rate limited, logged only).
Route::post('csp-report', \App\Http\Controllers\CspReportController::class)->middleware('throttle:30,1')->name('csp.report');
