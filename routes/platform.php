<?php

use App\Http\Controllers\Account\MfaController;
use App\Http\Controllers\Account\SecurityController;
use App\Http\Controllers\Account\SessionController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\MfaChallengeController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\Platform\AuditController;
use App\Http\Controllers\Platform\BillingSettingsController;
use App\Http\Controllers\Platform\InvoiceController;
use App\Http\Controllers\Platform\PlanController;
use App\Http\Controllers\Platform\SubscriptionController;
use App\Http\Controllers\Platform\DashboardController;
use App\Http\Controllers\Platform\IndustryController;
use App\Http\Controllers\Platform\OnboardingController;
use App\Http\Controllers\Platform\StaffController;
use App\Http\Controllers\Platform\SupportAccessController;
use App\Http\Controllers\Platform\TenantBrandingController;
use App\Http\Controllers\Platform\TenantController;
use App\Http\Controllers\Platform\TenantDomainController;
use App\Http\Controllers\Platform\TenantModuleController;
use App\Http\Controllers\Platform\SystemController;
use Illuminate\Support\Facades\Route;

/*
| Master Super Admin panel: /platform/…  (guard "platform")
|
| Only reachable on central hosts — on a tenant domain the path is rewritten
| into the tenant route space and 404s. Every authenticated route runs with
| mandatory MFA and an explicit cross-tenant context (platform.context);
| child resources use scopeBindings() so they must belong to {tenant}.
*/

Route::prefix('platform')->name('platform.')->group(function () {
    Route::middleware('area.guest')->group(function () {
        Route::get('login', [LoginController::class, 'create'])->name('login');
        Route::post('login', [LoginController::class, 'store'])->middleware('throttle:auth')->name('login.store');
        Route::get('mfa', [MfaChallengeController::class, 'create'])->name('mfa.challenge');
        Route::post('mfa', [MfaChallengeController::class, 'store'])->middleware('throttle:auth')->name('mfa.verify');
        Route::get('forgot-password', [PasswordResetLinkController::class, 'create'])->name('password.request');
        Route::post('forgot-password', [PasswordResetLinkController::class, 'store'])->middleware('throttle:auth-email')->name('password.email');
        Route::get('reset-password/{token}', [NewPasswordController::class, 'create'])->name('password.reset');
        Route::post('reset-password', [NewPasswordController::class, 'store'])->middleware('throttle:auth-email')->name('password.update');
    });

    Route::middleware(['auth:platform', 'platform.mfa', 'platform.context'])->group(function () {
        Route::post('logout', [LoginController::class, 'destroy'])->name('logout');

        Route::get('/', DashboardController::class)->middleware('can:platform.dashboard.view')->name('home');

        // My account
        Route::get('account/security', [SecurityController::class, 'show'])->name('account.security');
        Route::put('account/password', [SecurityController::class, 'updatePassword'])->middleware('throttle:auth')->name('account.password');
        Route::get('account/mfa', [MfaController::class, 'create'])->name('account.mfa.create');
        Route::post('account/mfa', [MfaController::class, 'store'])->middleware('throttle:auth')->name('account.mfa.store');
        Route::delete('account/mfa', [MfaController::class, 'destroy'])->middleware('throttle:auth')->name('account.mfa.destroy');
        Route::post('account/mfa/recovery-codes', [MfaController::class, 'regenerate'])->middleware('throttle:auth')->name('account.mfa.recovery');
        Route::delete('account/sessions/others', [SessionController::class, 'destroyOthers'])->middleware('throttle:auth')->name('account.sessions.others');
        Route::delete('account/sessions/{session}', [SessionController::class, 'destroy'])->name('account.sessions.destroy');

        // Client onboarding wizard (10 steps)
        Route::middleware('can:tenants.create')->group(function () {
            Route::get('tenants/create', [OnboardingController::class, 'start'])->name('onboarding.start');
            Route::get('tenants/create/{step}', [OnboardingController::class, 'show'])->whereNumber('step')->name('onboarding.show');
            Route::post('tenants/create/{step}', [OnboardingController::class, 'store'])->whereNumber('step')->name('onboarding.store');
            Route::post('tenants/create-cancel', [OnboardingController::class, 'cancel'])->name('onboarding.cancel');
        });

        // Client workspaces
        Route::get('tenants', [TenantController::class, 'index'])->middleware('can:tenants.view')->name('tenants.index');
        Route::get('tenants/{tenant}', [TenantController::class, 'show'])->middleware('can:tenants.view')->name('tenants.show');
        Route::get('tenants/{tenant}/edit', [TenantController::class, 'edit'])->middleware('can:tenants.update')->name('tenants.edit');
        Route::put('tenants/{tenant}', [TenantController::class, 'update'])->middleware('can:tenants.update')->name('tenants.update');
        Route::post('tenants/{tenant}/suspend', [TenantController::class, 'suspend'])->middleware('can:tenants.suspend')->name('tenants.suspend');
        Route::post('tenants/{tenant}/reactivate', [TenantController::class, 'reactivate'])->middleware('can:tenants.suspend')->name('tenants.reactivate');
        Route::post('tenants/{tenant}/archive', [TenantController::class, 'archive'])->middleware('can:tenants.archive')->name('tenants.archive');
        Route::post('tenants/{tenant}/restore', [TenantController::class, 'restore'])->middleware('can:tenants.archive')->name('tenants.restore');
        Route::delete('tenants/{tenant}', [TenantController::class, 'destroy'])->middleware(['can:tenants.delete', 'throttle:auth'])->name('tenants.destroy');
        Route::get('tenants/{tenant}/export', [TenantController::class, 'export'])->middleware('can:tenants.export')->name('tenants.export');
        Route::post('tenants/{tenant}/ownership', [TenantController::class, 'transferOwnership'])->middleware('can:tenants.ownership')->name('tenants.ownership');
        Route::post('tenants/{tenant}/owner-invitation', [TenantController::class, 'resendOwnerInvitation'])->middleware('can:tenants.invitations')->name('tenants.owner-invitation');

        Route::scopeBindings()->group(function () {
            Route::get('tenants/{tenant}/domains', [TenantDomainController::class, 'index'])->middleware('can:tenants.view')->name('tenants.domains.index');
            Route::post('tenants/{tenant}/domains', [TenantDomainController::class, 'store'])->middleware('can:tenants.domains')->name('tenants.domains.store');
            Route::post('tenants/{tenant}/domains/{domain}/verify', [TenantDomainController::class, 'verify'])->middleware(['can:tenants.domains', 'throttle:auth'])->name('tenants.domains.verify');
            Route::post('tenants/{tenant}/domains/{domain}/activate', [TenantDomainController::class, 'activate'])->middleware('can:tenants.domains')->name('tenants.domains.activate');
            Route::post('tenants/{tenant}/domains/{domain}/disable', [TenantDomainController::class, 'disable'])->middleware('can:tenants.domains')->name('tenants.domains.disable');
            Route::post('tenants/{tenant}/domains/{domain}/primary', [TenantDomainController::class, 'primary'])->middleware('can:tenants.domains')->name('tenants.domains.primary');
            Route::delete('tenants/{tenant}/domains/{domain}', [TenantDomainController::class, 'destroy'])->middleware('can:tenants.domains')->name('tenants.domains.destroy');
        });

        Route::get('tenants/{tenant}/branding', [TenantBrandingController::class, 'edit'])->middleware('can:tenants.branding')->name('tenants.branding.edit');
        Route::put('tenants/{tenant}/branding', [TenantBrandingController::class, 'update'])->middleware('can:tenants.branding')->name('tenants.branding.update');

        Route::get('tenants/{tenant}/modules', [TenantModuleController::class, 'edit'])->middleware('can:tenants.view')->name('tenants.modules.edit');
        Route::put('tenants/{tenant}/modules', [TenantModuleController::class, 'update'])->middleware('can:tenants.modules')->name('tenants.modules.update');

        // Time-boxed, client-approved, read-only support access
        Route::post('tenants/{tenant}/support-access', [SupportAccessController::class, 'store'])->middleware('can:support_access.request')->name('tenants.support.request');
        Route::get('tenants/{tenant}/support', [SupportAccessController::class, 'show'])->middleware('can:support_access.request')->name('tenants.support.show');
        Route::delete('tenants/{tenant}/support-access', [SupportAccessController::class, 'destroy'])->middleware('can:support_access.request')->name('tenants.support.revoke');

        // Industry templates
        Route::get('industries', [IndustryController::class, 'index'])->middleware('can:industries.view')->name('industries.index');
        Route::get('industries/create', [IndustryController::class, 'create'])->middleware('can:industries.manage')->name('industries.create');
        Route::post('industries', [IndustryController::class, 'store'])->middleware('can:industries.manage')->name('industries.store');
        Route::get('industries/{industry}/edit', [IndustryController::class, 'edit'])->middleware('can:industries.view')->name('industries.edit');
        Route::put('industries/{industry}', [IndustryController::class, 'update'])->middleware('can:industries.manage')->name('industries.update');
        Route::post('industries/{industry}/duplicate', [IndustryController::class, 'duplicate'])->middleware('can:industries.manage')->name('industries.duplicate');
        Route::delete('industries/{industry}', [IndustryController::class, 'destroy'])->middleware('can:industries.manage')->name('industries.destroy');

        // Platform staff
        Route::get('staff', [StaffController::class, 'index'])->middleware('can:platform_admins.view')->name('staff.index');
        Route::post('staff', [StaffController::class, 'store'])->middleware('can:platform_admins.manage')->name('staff.store');
        Route::put('staff/{admin}/role', [StaffController::class, 'updateRole'])->middleware('can:platform_admins.manage')->name('staff.role');
        Route::post('staff/{admin}/deactivate', [StaffController::class, 'deactivate'])->middleware('can:platform_admins.manage')->name('staff.deactivate');
        Route::post('staff/{admin}/reactivate', [StaffController::class, 'reactivate'])->middleware('can:platform_admins.manage')->name('staff.reactivate');
        Route::post('staff/{admin}/resend', [StaffController::class, 'resend'])->middleware('can:platform_admins.manage')->name('staff.resend');

        // Commercial: plans, subscriptions, invoices, payments
        Route::get('plans', [PlanController::class, 'index'])->middleware('can:plans.view')->name('plans.index');
        Route::get('plans/create', [PlanController::class, 'create'])->middleware('can:plans.manage')->name('plans.create');
        Route::post('plans', [PlanController::class, 'store'])->middleware('can:plans.manage')->name('plans.store');
        Route::get('plans/{plan}/edit', [PlanController::class, 'edit'])->middleware('can:plans.manage')->name('plans.edit');
        Route::put('plans/{plan}', [PlanController::class, 'update'])->middleware('can:plans.manage')->name('plans.update');
        Route::delete('plans/{plan}', [PlanController::class, 'destroy'])->middleware('can:plans.manage')->name('plans.destroy');

        Route::get('billing/settings', [BillingSettingsController::class, 'index'])->middleware('can:billing.view')->name('billing.settings');
        Route::post('billing/coupons', [BillingSettingsController::class, 'storeCoupon'])->middleware('can:billing.manage')->name('billing.coupons.store');
        Route::post('billing/coupons/{coupon}/toggle', [BillingSettingsController::class, 'toggleCoupon'])->middleware('can:billing.manage')->name('billing.coupons.toggle');
        Route::delete('billing/coupons/{coupon}', [BillingSettingsController::class, 'destroyCoupon'])->middleware('can:billing.manage')->name('billing.coupons.destroy');
        Route::post('billing/tax-rates', [BillingSettingsController::class, 'storeTax'])->middleware('can:billing.manage')->name('billing.tax.store');
        Route::post('billing/tax-rates/{taxRate}/toggle', [BillingSettingsController::class, 'toggleTax'])->middleware('can:billing.manage')->name('billing.tax.toggle');
        Route::delete('billing/tax-rates/{taxRate}', [BillingSettingsController::class, 'destroyTax'])->middleware('can:billing.manage')->name('billing.tax.destroy');
        Route::get('billing/events', [InvoiceController::class, 'events'])->middleware('can:billing.view')->name('billing.events');

        Route::get('invoices', [InvoiceController::class, 'index'])->middleware('can:billing.view')->name('invoices.index');
        Route::get('invoices/{invoice}', [InvoiceController::class, 'show'])->middleware('can:billing.view')->name('invoices.show');
        Route::get('invoices/{invoice}/pdf', [InvoiceController::class, 'pdf'])->middleware('can:billing.view')->name('invoices.pdf');
        Route::post('invoices/{invoice}/issue', [InvoiceController::class, 'issue'])->middleware('can:billing.manage')->name('invoices.issue');
        Route::post('invoices/{invoice}/void', [InvoiceController::class, 'void'])->middleware('can:billing.manage')->name('invoices.void');
        Route::post('invoices/{invoice}/payments', [InvoiceController::class, 'recordPayment'])->middleware(['can:billing.manage', 'throttle:auth'])->name('invoices.payments.store');
        Route::get('tenants/{tenant}/invoices/create', [InvoiceController::class, 'create'])->middleware('can:billing.manage')->name('tenants.invoices.create');
        Route::post('tenants/{tenant}/invoices', [InvoiceController::class, 'store'])->middleware('can:billing.manage')->name('tenants.invoices.store');

        Route::get('tenants/{tenant}/subscription', [SubscriptionController::class, 'show'])->middleware('can:tenants.view')->name('tenants.subscription');
        Route::post('tenants/{tenant}/subscription', [SubscriptionController::class, 'store'])->middleware('can:subscriptions.manage')->name('tenants.subscription.store');
        Route::put('tenants/{tenant}/subscription/plan', [SubscriptionController::class, 'change'])->middleware('can:subscriptions.manage')->name('tenants.subscription.change');
        Route::post('tenants/{tenant}/subscription/cancel', [SubscriptionController::class, 'cancel'])->middleware('can:subscriptions.manage')->name('tenants.subscription.cancel');
        Route::post('tenants/{tenant}/subscription/resume', [SubscriptionController::class, 'resume'])->middleware('can:subscriptions.manage')->name('tenants.subscription.resume');
        Route::post('tenants/{tenant}/subscription/extend-trial', [SubscriptionController::class, 'extendTrial'])->middleware('can:subscriptions.manage')->name('tenants.subscription.extend');
        Route::post('tenants/{tenant}/subscription/auto-renew', [SubscriptionController::class, 'toggleAutoRenew'])->middleware('can:subscriptions.manage')->name('tenants.subscription.auto-renew');

        // Audit
        Route::get('audit', AuditController::class)->middleware('can:audit.view')->name('audit.index');

        // System health & backups
        Route::get('system', [SystemController::class, 'index'])->middleware('can:system.health')->name('system.index');
        Route::post('system/backups', [SystemController::class, 'backup'])->middleware(['can:system.backups', 'throttle:5,10'])->name('system.backups.store');
        Route::get('system/backups/{name}', [SystemController::class, 'download'])->where('name', 'hrms-(db|files)-[0-9]{8}-[0-9]{6}\.(sql\.gz|zip)(\.enc)?')->middleware('can:system.backups')->name('system.backups.download');
        Route::delete('system/backups/{name}', [SystemController::class, 'destroy'])->where('name', 'hrms-(db|files)-[0-9]{8}-[0-9]{6}\.(sql\.gz|zip)(\.enc)?')->middleware('can:system.backups')->name('system.backups.destroy');
    });
});
