<?php

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Controllers\Api\V1\ApiExtensionsController;
use Illuminate\Support\Facades\Route;

/*
| REST API v1: /api/v1/t/{tenant}/...
| Bearer token (Sanctum personal access token bound to the workspace).
| "api.token" checks workspace binding, membership, api.access and the
| token ability (read / write). Rate limited per token.
*/

// Token sign-in for apps (no bearer token yet): strictly rate limited.
Route::prefix('api/v1/'.config('hrms.tenant_path_prefix').'/{tenant}')
    ->middleware(['tenant', 'throttle:10,1'])
    ->name('api.v1.')
    ->group(function () {
        Route::post('auth/token', [ApiExtensionsController::class, 'issueToken'])->name('auth.token');
    });

Route::prefix('api/v1/'.config('hrms.tenant_path_prefix').'/{tenant}')
    ->middleware(['tenant', 'auth:sanctum', 'throttle:api'])
    ->name('api.v1.')
    ->group(function () {
        Route::middleware('api.token:read')->group(function () {
            Route::get('me', [ApiController::class, 'me_'])->name('me');
            Route::get('employees', [ApiController::class, 'employees'])->name('employees');
            Route::get('employees/{employee}', [ApiController::class, 'employee'])->name('employees.show');
            Route::get('leave/balances', [ApiController::class, 'leaveBalances'])->name('leave.balances');
            Route::get('leave/requests', [ApiController::class, 'leaveRequests'])->name('leave.requests');
            Route::get('attendance/today', [ApiController::class, 'attendanceToday'])->name('attendance.today');
            Route::get('payslips', [ApiController::class, 'payslips'])->name('payslips');
            Route::get('announcements', [ApiController::class, 'announcements'])->name('announcements');
            Route::get('notifications', [ApiController::class, 'notifications'])->name('notifications');
            Route::get('approvals', [ApiController::class, 'approvals'])->name('approvals');
            Route::delete('auth/token', [ApiExtensionsController::class, 'revokeToken'])->name('auth.revoke');
            Route::post('devices', [ApiExtensionsController::class, 'registerDevice'])->name('devices.store');
            Route::delete('devices', [ApiExtensionsController::class, 'removeDevice'])->name('devices.destroy');
            Route::get('expense-categories', [ApiExtensionsController::class, 'expenseCategories'])->name('expenses.categories');
            Route::get('expenses', [ApiExtensionsController::class, 'expenses'])->name('expenses');
            Route::get('timesheet', [ApiExtensionsController::class, 'timesheet'])->name('timesheet');
            Route::get('tickets', [ApiExtensionsController::class, 'tickets'])->name('tickets');
            Route::get('documents', [ApiExtensionsController::class, 'documents'])->name('documents');
        });
        Route::middleware('api.token:write')->group(function () {
            Route::post('leave/requests', [ApiController::class, 'applyLeave'])->name('leave.apply');
            Route::post('attendance/punch', [ApiController::class, 'punch'])->name('attendance.punch');
            Route::post('notifications/read', [ApiController::class, 'readNotifications'])->name('notifications.read');
            Route::post('approvals/{id}', [ApiController::class, 'decide'])->whereNumber('id')->name('approvals.decide');
            Route::post('expenses', [ApiExtensionsController::class, 'storeExpense'])->name('expenses.store');
            Route::post('timesheet', [ApiExtensionsController::class, 'saveTimesheet'])->name('timesheet.save');
            Route::post('tickets', [ApiExtensionsController::class, 'storeTicket'])->name('tickets.store');
            Route::post('tickets/{id}/reply', [ApiExtensionsController::class, 'replyTicket'])->name('tickets.reply');
            Route::post('documents', [ApiExtensionsController::class, 'storeDocument'])->name('documents.store');
            Route::post('documents/{id}/acknowledge', [ApiExtensionsController::class, 'acknowledgeDocument'])->name('documents.acknowledge');
        });
    });
