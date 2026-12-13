<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 6 — holidays, shifts, attendance and leave.
 * Leave quantities are decimals in days (half days allowed).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('holiday_calendars', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('country_code', 2)->nullable();
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('is_default')->default(false);
            $table->timestamps();
        });

        Schema::create('holidays', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('holiday_calendar_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->string('name');
            $table->boolean('is_optional')->default(false);
            $table->timestamps();
            $table->unique(['holiday_calendar_id', 'date']);
            $table->index(['tenant_id', 'date']);
        });

        Schema::create('shifts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('code', 32);
            $table->time('start_time');
            $table->time('end_time');
            $table->boolean('crosses_midnight')->default(false);
            $table->unsignedSmallInteger('break_minutes')->default(0);
            $table->unsignedSmallInteger('grace_minutes')->default(0);
            $table->unsignedSmallInteger('full_day_minutes')->default(480);
            $table->unsignedSmallInteger('half_day_minutes')->default(240);
            $table->boolean('flexible')->default(false);
            $table->time('core_start')->nullable();
            $table->time('core_end')->nullable();
            $table->json('weekly_off'); // ISO weekday numbers 1 (Mon) … 7 (Sun)
            $table->boolean('overtime_enabled')->default(false);
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['tenant_id', 'code']);
        });

        Schema::create('shift_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->foreignId('shift_id')->constrained()->cascadeOnDelete();
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'employee_id', 'effective_from']);
        });

        Schema::create('attendance_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->date('work_date');
            $table->foreignId('shift_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('check_in_at')->nullable();
            $table->timestamp('check_out_at')->nullable();
            $table->unsignedSmallInteger('worked_minutes')->default(0);
            $table->unsignedSmallInteger('late_minutes')->default(0);
            $table->unsignedSmallInteger('early_exit_minutes')->default(0);
            $table->unsignedSmallInteger('overtime_minutes')->default(0);
            // present | half_day | absent | on_leave | holiday | weekly_off | incomplete
            $table->string('status', 20)->default('incomplete');
            $table->string('source', 20)->default('web'); // web | manual | regularized | system
            $table->string('check_in_ip', 45)->nullable();
            $table->string('check_out_ip', 45)->nullable();
            $table->string('notes', 500)->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'employee_id', 'work_date']);
            $table->index(['tenant_id', 'work_date']);
        });

        Schema::create('attendance_regularizations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->date('work_date');
            $table->time('check_in');
            $table->time('check_out');
            $table->string('reason', 500);
            $table->string('status', 20)->default('pending'); // pending | approved | rejected | cancelled
            $table->foreignId('decided_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note', 500)->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'status']);
        });

        Schema::create('leave_types', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('key', 40);
            $table->string('name');
            $table->string('color', 7)->default('#4F46E5');
            $table->boolean('is_paid')->default(true);
            $table->decimal('annual_quota', 6, 1)->nullable(); // null = unlimited (e.g. unpaid)
            $table->string('accrual', 10)->default('yearly'); // yearly | monthly
            $table->boolean('prorate_joiners')->default(true);
            $table->boolean('carry_forward')->default(false);
            $table->decimal('max_carry_forward', 6, 1)->nullable();
            $table->boolean('allow_half_day')->default(true);
            $table->boolean('allow_negative')->default(false);
            $table->unsignedSmallInteger('min_notice_days')->default(0);
            $table->unsignedSmallInteger('max_consecutive_days')->nullable();
            $table->string('gender', 20)->nullable(); // restrict to a gender (e.g. maternity)
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['tenant_id', 'key']);
        });

        Schema::create('leave_balances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->foreignId('leave_type_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('year'); // leave year (starts at the tenant's financial-year month)
            $table->decimal('entitled', 6, 1)->default(0);
            $table->decimal('carried_forward', 6, 1)->default(0);
            $table->decimal('adjusted', 6, 1)->default(0);
            $table->decimal('used', 6, 1)->default(0);
            $table->timestamps();
            $table->unique(['tenant_id', 'employee_id', 'leave_type_id', 'year']);
        });

        Schema::create('leave_requests', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->foreignId('leave_type_id')->constrained()->restrictOnDelete();
            $table->date('start_date');
            $table->date('end_date');
            $table->boolean('start_half')->default(false); // starts in the afternoon
            $table->boolean('end_half')->default(false);   // ends at midday
            $table->decimal('days', 6, 1);
            $table->unsignedSmallInteger('balance_year');
            $table->string('reason', 1000)->nullable();
            $table->string('status', 20)->default('pending'); // pending | approved | rejected | cancelled
            $table->foreignId('approver_employee_id')->nullable()->constrained('employees')->nullOnDelete();
            $table->foreignId('decided_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note', 500)->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'employee_id', 'start_date']);
            $table->index(['tenant_id', 'status']);
        });
    }

    public function down(): void
    {
        foreach (['leave_requests', 'leave_balances', 'leave_types', 'attendance_regularizations', 'attendance_records', 'shift_assignments', 'shifts', 'holidays', 'holiday_calendars'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
