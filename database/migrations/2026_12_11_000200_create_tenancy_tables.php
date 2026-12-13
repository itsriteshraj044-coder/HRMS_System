<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tenancy core: industries, tenants, domains, settings, branding, memberships.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('industries', function (Blueprint $table) {
            $table->id();
            $table->string('key', 64)->unique();
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('icon', 64)->nullable();
            // Template payload: recommended modules, departments, designations,
            // employee categories, leave categories, attendance/shift rules,
            // workflows, custom fields, document requirements, widgets, reports.
            $table->json('config');
            $table->boolean('is_system')->default(false);
            $table->boolean('is_active')->default(true);
            $table->foreignId('cloned_from_id')->nullable()->constrained('industries')->nullOnDelete();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('tenants', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->string('slug', 63)->unique();
            $table->string('name');
            $table->string('legal_name')->nullable();
            $table->foreignId('industry_id')->nullable()->constrained('industries')->nullOnDelete();
            // pending | trial | active | suspended | expired | archived
            $table->string('status', 20)->default('pending')->index();
            $table->string('country_code', 2)->nullable();
            $table->string('timezone', 64)->default('UTC');
            $table->string('locale', 10)->default('en');
            $table->string('currency', 3)->default('USD');
            $table->string('date_format', 20)->default('Y-m-d');
            $table->unsignedTinyInteger('week_starts_on')->default(1); // 0=Sun..6=Sat
            $table->unsignedTinyInteger('financial_year_start_month')->default(1);
            $table->string('email')->nullable();
            $table->string('phone', 32)->nullable();
            $table->string('website')->nullable();
            $table->text('address')->nullable();
            // Limits. NULL = inherit from subscription plan (Phase 4).
            $table->unsignedInteger('max_employees')->nullable();
            $table->unsignedInteger('max_admins')->nullable();
            $table->unsignedInteger('max_branches')->nullable();
            $table->unsignedInteger('storage_limit_mb')->nullable();
            $table->timestamp('trial_ends_at')->nullable();
            $table->timestamp('activated_at')->nullable();
            $table->timestamp('suspended_at')->nullable();
            $table->string('suspension_reason')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();
        });

        Schema::create('tenant_domains', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('domain')->unique(); // lowercase host, no scheme/port
            $table->string('type', 20); // subdomain | custom
            // pending | verified | active | failed | disabled
            $table->string('status', 20)->default('pending');
            $table->boolean('is_primary')->default(false);
            $table->string('verification_token', 64);
            $table->timestamp('verified_at')->nullable();
            $table->timestamp('last_checked_at')->nullable();
            // not_configured | pending | active  — informational only; SSL is
            // issued by the host (e.g. hPanel/cPanel AutoSSL), not by this app.
            $table->string('ssl_status', 20)->default('not_configured');
            $table->timestamps();
            $table->index(['tenant_id', 'status']);
        });

        Schema::create('tenant_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('group', 64);
            $table->string('key', 128);
            $table->json('value')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'group', 'key']);
        });

        Schema::create('tenant_branding', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('product_name')->nullable();
            $table->string('logo_path')->nullable();
            $table->string('logo_secondary_path')->nullable();
            $table->string('logo_dark_path')->nullable();
            $table->string('favicon_path')->nullable();
            $table->string('login_background_path')->nullable();
            $table->string('login_illustration_path')->nullable();
            // Colours are validated #RRGGBB values only (see ThemePalette).
            $table->string('primary_color', 7)->default('#4F46E5');
            $table->string('secondary_color', 7)->default('#0EA5E9');
            $table->string('accent_color', 7)->default('#F59E0B');
            $table->string('sidebar_color', 7)->default('#0F172A');
            $table->string('login_heading')->nullable();
            $table->string('welcome_message', 500)->nullable();
            $table->string('footer_text', 500)->nullable();
            $table->string('copyright_text')->nullable();
            $table->string('support_email')->nullable();
            $table->string('support_phone', 32)->nullable();
            $table->string('support_url')->nullable();
            $table->json('social_links')->nullable();
            $table->boolean('show_powered_by')->default(true);
            // e.g. {"employee":"Associate","department":"Division","branch":"Campus"}
            $table->json('terminology')->nullable();
            // e.g. {"attendance":"Time & Presence"}
            $table->json('module_labels')->nullable();
            // Which of the fields above a Company Admin may edit themselves.
            $table->json('tenant_editable_fields')->nullable();
            $table->timestamps();
        });

        Schema::create('tenant_memberships', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // invited | active | suspended | revoked
            $table->string('status', 20)->default('invited');
            $table->boolean('is_owner')->default(false);
            $table->timestamp('invited_at')->nullable();
            $table->timestamp('joined_at')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'user_id']);
            $table->index(['user_id', 'status']);
        });

        Schema::create('tenant_invitations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('membership_id')->constrained('tenant_memberships')->cascadeOnDelete();
            $table->string('email');
            // SHA-256 of the raw token; the raw token is only ever emailed.
            $table->string('token_hash', 64)->unique();
            $table->timestamp('expires_at');
            $table->timestamp('accepted_at')->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'email']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_invitations');
        Schema::dropIfExists('tenant_memberships');
        Schema::dropIfExists('tenant_branding');
        Schema::dropIfExists('tenant_settings');
        Schema::dropIfExists('tenant_domains');
        Schema::dropIfExists('tenants');
        Schema::dropIfExists('industries');
    }
};
