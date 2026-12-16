<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Removes email-based flows and verification:
 * - MFA (TOTP + recovery codes) and email verification columns on accounts;
 * - email invitations and password-reset tokens (administrators now set
 *   temporary passwords that must be changed on first sign-in);
 * - DNS TXT verification of tenant domains (domains are ready on add and
 *   activated by the operator).
 */
return new class extends Migration
{
    private const ACCOUNT_COLUMNS = ['email_verified_at', 'mfa_secret', 'mfa_recovery_codes', 'mfa_enabled_at', 'mfa_last_used_step'];

    public function up(): void
    {
        foreach (['users', 'platform_admins'] as $table) {
            $columns = array_values(array_filter(self::ACCOUNT_COLUMNS, fn ($c) => Schema::hasColumn($table, $c)));
            if ($columns !== []) {
                Schema::table($table, fn (Blueprint $t) => $t->dropColumn($columns));
            }
        }

        // Domains that were waiting for (or failed) DNS proof become ready to activate.
        DB::table('tenant_domains')->whereIn('status', ['pending', 'failed'])->update(['status' => 'verified', 'updated_at' => now()]);
        DB::table('tenant_domains')->whereNull('verified_at')->update(['verified_at' => now()]);
        Schema::table('tenant_domains', fn (Blueprint $t) => $t->dropColumn(['verification_token', 'last_checked_at']));

        // Workspace "require MFA" policy no longer exists.
        DB::table('tenant_settings')->where('group', 'security')->where('key', 'require_mfa')->delete();
        DB::table('user_preferences')->where('key', 'notifications.email_off')->delete();

        Schema::dropIfExists('tenant_invitations');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('platform_password_reset_tokens');
    }

    public function down(): void
    {
        foreach (['users', 'platform_admins'] as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->timestamp('email_verified_at')->nullable();
                $t->text('mfa_secret')->nullable();
                $t->text('mfa_recovery_codes')->nullable();
                $t->timestamp('mfa_enabled_at')->nullable();
                $t->unsignedBigInteger('mfa_last_used_step')->nullable();
            });
        }

        Schema::table('tenant_domains', function (Blueprint $t) {
            $t->string('verification_token', 64)->default('');
            $t->timestamp('last_checked_at')->nullable();
        });

        Schema::create('tenant_invitations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('membership_id')->constrained('tenant_memberships')->cascadeOnDelete();
            $table->string('email');
            $table->string('token_hash', 64)->unique();
            $table->timestamp('expires_at');
            $table->timestamp('accepted_at')->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'email']);
        });

        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('platform_password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });
    }
};
