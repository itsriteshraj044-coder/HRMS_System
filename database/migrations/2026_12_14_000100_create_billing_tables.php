<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 4 — subscriptions, licensing and billing.
 *
 * All money is stored as integer minor units (cents, paise …) with the ISO
 * 4217 currency next to it. Calculations use bcmath; floats never touch money.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Generic gap-free sequences (invoice numbers, receipts, employee codes …).
        Schema::create('number_sequences', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->nullable()->index();
            $table->string('scope', 64);
            $table->string('period', 16)->default('');
            $table->unsignedBigInteger('next_value')->default(1);
            $table->timestamps();
            $table->unique(['tenant_id', 'scope', 'period']);
        });

        Schema::create('plans', function (Blueprint $table) {
            $table->id();
            $table->string('key', 64)->unique();
            $table->string('name');
            $table->text('description')->nullable();
            // fixed | per_employee | module_based | custom | lifetime
            $table->string('billing_model', 20);
            // monthly | quarterly | yearly | lifetime
            $table->string('billing_interval', 20);
            $table->string('currency', 3);
            $table->unsignedBigInteger('price_minor')->default(0);
            $table->unsignedBigInteger('per_employee_minor')->default(0);
            $table->unsignedInteger('included_employees')->default(0);
            $table->unsignedBigInteger('setup_fee_minor')->default(0);
            $table->unsignedSmallInteger('trial_days')->default(0);
            $table->unsignedSmallInteger('grace_days')->default(7);
            $table->unsignedInteger('max_employees')->nullable();
            $table->unsignedInteger('max_admins')->nullable();
            $table->unsignedInteger('max_branches')->nullable();
            $table->unsignedInteger('storage_limit_mb')->nullable();
            $table->json('modules');
            $table->json('module_prices')->nullable();
            $table->json('features');
            $table->boolean('is_public')->default(true);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('tax_rates', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->unsignedInteger('rate_bp'); // basis points: 1800 = 18.00 %
            $table->string('country_code', 2)->nullable();
            $table->boolean('is_inclusive')->default(false);
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('coupons', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('description')->nullable();
            $table->string('type', 10); // percent | fixed
            $table->unsignedBigInteger('value'); // percent: basis points; fixed: minor units
            $table->string('currency', 3)->nullable();
            $table->unsignedInteger('max_redemptions')->nullable();
            $table->unsignedInteger('redeemed_count')->default(0);
            $table->timestamp('valid_from')->nullable();
            $table->timestamp('valid_until')->nullable();
            $table->json('plan_keys')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('plan_id')->constrained()->restrictOnDelete();
            // trialing | active | past_due | grace | expired | cancelled | replaced
            $table->string('status', 20)->index();
            $table->string('billing_interval', 20);
            $table->string('currency', 3);
            $table->unsignedBigInteger('price_minor');
            $table->unsignedBigInteger('per_employee_minor')->default(0);
            $table->unsignedInteger('included_employees')->default(0);
            $table->unsignedInteger('quantity')->default(0); // billed seats
            $table->json('module_keys')->nullable(); // module-based plans: purchased modules
            $table->foreignId('coupon_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('scheduled_plan_id')->nullable()->constrained('plans')->nullOnDelete();
            $table->timestamp('trial_ends_at')->nullable();
            $table->timestamp('current_period_start')->nullable();
            $table->timestamp('current_period_end')->nullable();
            $table->timestamp('grace_ends_at')->nullable();
            $table->boolean('auto_renew')->default(true);
            $table->boolean('cancel_at_period_end')->default(false);
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamp('expired_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->json('reminders_sent')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'ended_at']);
        });

        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subscription_id')->nullable()->constrained()->nullOnDelete();
            $table->string('number', 40)->nullable()->unique();
            // draft | issued | partially_paid | paid | void
            $table->string('status', 20)->default('draft')->index();
            $table->string('kind', 20)->default('manual'); // subscription | renewal | proration | setup | manual
            $table->string('currency', 3);
            $table->date('issue_date')->nullable();
            $table->date('due_date')->nullable();
            $table->date('period_start')->nullable();
            $table->date('period_end')->nullable();
            $table->bigInteger('subtotal_minor')->default(0);
            $table->unsignedBigInteger('discount_minor')->default(0);
            $table->bigInteger('tax_minor')->default(0);
            $table->bigInteger('total_minor')->default(0);
            $table->unsignedBigInteger('amount_paid_minor')->default(0);
            $table->foreignId('coupon_id')->nullable()->constrained()->nullOnDelete();
            $table->string('coupon_code', 40)->nullable();
            $table->string('tax_name', 100)->nullable();
            $table->unsignedInteger('tax_rate_bp')->default(0);
            $table->boolean('tax_inclusive')->default(false);
            $table->json('bill_to')->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('voided_at')->nullable();
            $table->string('void_reason')->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'status']);
        });

        Schema::create('invoice_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            // plan | seats | module | setup | custom | maintenance | proration_credit | proration_charge
            $table->string('type', 30);
            $table->string('description');
            $table->unsignedInteger('quantity')->default(1);
            $table->bigInteger('unit_minor');
            $table->bigInteger('amount_minor');
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->string('receipt_number', 40)->unique();
            // bank_transfer | cash | cheque | upi | card | razorpay | stripe | paypal | other
            $table->string('method', 20);
            $table->string('gateway', 20)->nullable();
            $table->string('gateway_payment_id')->nullable();
            $table->string('reference')->nullable();
            $table->unsignedBigInteger('amount_minor');
            $table->string('currency', 3);
            $table->string('status', 20)->default('succeeded');
            $table->timestamp('paid_at');
            $table->foreignId('recorded_by_admin_id')->nullable()->constrained('platform_admins')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->unique(['gateway', 'gateway_payment_id']);
        });

        // Idempotency + forensic log of every gateway webhook received.
        Schema::create('payment_gateway_events', function (Blueprint $table) {
            $table->id();
            $table->string('gateway', 20);
            $table->string('event_id', 191);
            $table->string('type', 100)->nullable();
            $table->string('status', 20)->default('received'); // received | processed | ignored | failed
            $table->json('payload')->nullable();
            $table->text('error')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
            $table->unique(['gateway', 'event_id']);
        });

        // Checkout sessions / payment links created at a gateway.
        Schema::create('payment_checkouts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->string('gateway', 20);
            $table->string('external_id', 191);
            $table->text('url');
            $table->unsignedBigInteger('amount_minor');
            $table->string('currency', 3);
            $table->string('status', 20)->default('open'); // open | completed | expired
            $table->timestamps();
            $table->unique(['gateway', 'external_id']);
        });
    }

    public function down(): void
    {
        foreach (['payment_checkouts', 'payment_gateway_events', 'payments', 'invoice_items', 'invoices', 'subscriptions', 'coupons', 'tax_rates', 'plans', 'number_sequences'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
