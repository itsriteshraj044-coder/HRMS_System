<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 2: authentication security.
 *
 * - sessions: replace the ambiguous `guard` column with an explicit
 *   `platform_admin_id`, so one browser session can carry both a tenant user
 *   (user_id) and a platform admin, and each can be revoked independently.
 * - MFA replay protection: last accepted TOTP time-step per account.
 * - login_events: sign-in history and security events for both guards.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sessions', function (Blueprint $table) {
            $table->dropIndex(['guard']);
        });
        Schema::table('sessions', function (Blueprint $table) {
            $table->dropColumn('guard');
        });
        Schema::table('sessions', function (Blueprint $table) {
            $table->unsignedBigInteger('platform_admin_id')->nullable()->index()->after('user_id');
        });

        foreach (['users', 'platform_admins'] as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->unsignedBigInteger('mfa_last_used_step')->nullable()->after('mfa_enabled_at');
            });
        }

        Schema::create('login_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('guard', 20); // web | platform
            $table->unsignedBigInteger('account_id')->nullable(); // users.id or platform_admins.id
            $table->string('email')->nullable();
            // login_succeeded | login_failed | account_locked | mfa_failed | mfa_succeeded
            // logout | password_reset | password_changed | session_revoked | new_device
            $table->string('event', 40);
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 500)->nullable();
            $table->string('device_hash', 64)->nullable(); // sha256(user agent) for new-device detection
            $table->json('metadata')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['guard', 'account_id', 'created_at']);
            $table->index(['tenant_id', 'created_at']);
            $table->index(['event', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('login_events');

        foreach (['users', 'platform_admins'] as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->dropColumn('mfa_last_used_step'));
        }

        Schema::table('sessions', function (Blueprint $table) {
            $table->dropIndex(['platform_admin_id']);
        });
        Schema::table('sessions', function (Blueprint $table) {
            $table->dropColumn('platform_admin_id');
            $table->string('guard', 20)->nullable()->index();
        });
    }
};
