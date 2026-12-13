<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 7 — payroll, expenses, reimbursements, loans and benefits.
 * Money is integer minor units; no statutory rule pack is bundled.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('salary_components', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('code', 32);
            $table->string('type', 30); // earning | deduction | employer_contribution
            $table->string('calculation', 30); // fixed | percent_of_basic | percent_of_gross
            $table->unsignedInteger('percent_bp')->default(0); // for percentage calculations
            $table->boolean('is_basic')->default(false);
            $table->boolean('taxable')->default(true);
            $table->boolean('prorate')->default(true);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
            $table->unique(['tenant_id', 'code']);
        });

        Schema::create('employee_salaries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->string('currency', 3);
            $table->unsignedBigInteger('annual_ctc_minor')->default(0);
            $table->date('effective_from');
            $table->json('components'); // [{component_id, code, name, type, monthly_minor}]
            $table->string('remarks', 500)->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'employee_id', 'effective_from']);
        });

        Schema::create('payroll_runs', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('period', 7); // YYYY-MM
            $table->date('period_start');
            $table->date('period_end');
            $table->string('currency', 3);
            // draft | processed | approved | paid | cancelled
            $table->string('status', 20)->default('draft');
            $table->unsignedInteger('employee_count')->default(0);
            $table->unsignedBigInteger('gross_minor')->default(0);
            $table->unsignedBigInteger('deductions_minor')->default(0);
            $table->unsignedBigInteger('net_minor')->default(0);
            $table->unsignedBigInteger('employer_cost_minor')->default(0);
            $table->timestamp('processed_at')->nullable();
            $table->foreignId('approved_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'period', 'currency']);
        });

        Schema::create('payslips', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('payroll_run_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->string('currency', 3);
            $table->decimal('working_days', 5, 1);
            $table->decimal('payable_days', 5, 1);
            $table->decimal('lop_days', 5, 1)->default(0);
            $table->unsignedBigInteger('gross_minor');
            $table->unsignedBigInteger('deductions_minor');
            $table->bigInteger('net_minor');
            $table->unsignedBigInteger('employer_contributions_minor')->default(0);
            $table->json('items');
            $table->json('employee_snapshot');
            $table->timestamp('emailed_at')->nullable();
            $table->timestamps();
            $table->unique(['payroll_run_id', 'employee_id']);
        });

        Schema::create('payroll_adjustments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->string('period', 7);
            $table->string('type', 20); // earning | deduction
            $table->string('label');
            $table->unsignedBigInteger('amount_minor');
            $table->string('source', 20)->default('manual'); // manual | reimbursement
            $table->unsignedBigInteger('source_id')->nullable();
            $table->foreignId('payroll_run_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->index(['tenant_id', 'period']);
        });

        Schema::create('expense_categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('code', 32);
            $table->unsignedBigInteger('max_amount_minor')->nullable();
            $table->boolean('requires_receipt')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['tenant_id', 'code']);
        });

        Schema::create('expense_claims', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->string('currency', 3);
            $table->unsignedBigInteger('total_minor')->default(0);
            // draft | submitted | approved | rejected | reimbursed | cancelled
            $table->string('status', 20)->default('draft');
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('decided_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note', 500)->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'status']);
        });

        Schema::create('expense_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('expense_claim_id')->constrained()->cascadeOnDelete();
            $table->foreignId('expense_category_id')->constrained()->restrictOnDelete();
            $table->date('spent_on');
            $table->string('description');
            $table->unsignedBigInteger('amount_minor');
            $table->string('receipt_path')->nullable();
            $table->timestamps();
        });

        Schema::create('reimbursements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->foreignId('expense_claim_id')->nullable()->constrained()->nullOnDelete();
            $table->string('currency', 3);
            $table->unsignedBigInteger('amount_minor');
            $table->string('status', 20)->default('pending'); // pending | scheduled | paid
            $table->string('method', 20)->nullable(); // payroll | bank_transfer | cash
            $table->string('reference')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'status']);
        });

        Schema::create('loans', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20)->default('loan'); // loan | advance
            $table->string('currency', 3);
            $table->unsignedBigInteger('principal_minor');
            $table->unsignedInteger('interest_bp')->default(0); // flat annual rate
            $table->unsignedSmallInteger('installments');
            $table->unsignedBigInteger('total_payable_minor')->default(0);
            $table->unsignedBigInteger('emi_minor')->default(0);
            $table->unsignedBigInteger('outstanding_minor')->default(0);
            $table->string('start_period', 7)->nullable();
            // requested | approved | rejected | closed | cancelled
            $table->string('status', 20)->default('requested');
            $table->string('reason', 1000)->nullable();
            $table->foreignId('decided_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note', 500)->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'status']);
        });

        Schema::create('loan_repayments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('loan_id')->constrained()->cascadeOnDelete();
            $table->foreignId('payroll_run_id')->nullable()->constrained()->nullOnDelete();
            $table->string('period', 7)->nullable();
            $table->unsignedBigInteger('amount_minor');
            $table->string('method', 20)->default('payroll'); // payroll | manual
            $table->timestamp('paid_at');
            $table->timestamps();
        });

        Schema::create('benefit_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('category', 30); // health | life | meal | transport | wellness | retirement | other
            $table->text('description')->nullable();
            $table->string('currency', 3);
            $table->unsignedBigInteger('employee_contribution_minor')->default(0); // monthly payroll deduction
            $table->unsignedBigInteger('employer_contribution_minor')->default(0); // monthly employer cost
            $table->boolean('self_enroll')->default(true);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('benefit_enrollments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('benefit_plan_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->string('status', 20)->default('enrolled'); // enrolled | ended
            $table->date('start_date');
            $table->date('end_date')->nullable();
            $table->string('notes', 500)->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'employee_id']);
        });
    }

    public function down(): void
    {
        foreach (['benefit_enrollments', 'benefit_plans', 'loan_repayments', 'loans', 'reimbursements', 'expense_items', 'expense_claims', 'expense_categories', 'payroll_adjustments', 'payslips', 'payroll_runs', 'employee_salaries', 'salary_components'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
