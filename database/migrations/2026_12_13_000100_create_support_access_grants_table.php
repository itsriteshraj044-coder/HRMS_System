<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 3: time-boxed support access (replaces impersonation).
 *
 * A platform staff member requests read-only access to one workspace with a
 * documented reason and duration; a company administrator must approve it;
 * the grant expires automatically and can be revoked at any time. Every
 * support view is audited.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('support_access_grants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('platform_admin_id')->constrained()->cascadeOnDelete();
            $table->string('reason', 500);
            $table->unsignedSmallInteger('duration_minutes');
            // pending | approved | denied | revoked
            $table->string('status', 20)->default('pending');
            $table->foreignId('decided_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'status']);
            $table->index(['platform_admin_id', 'status', 'expires_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('support_access_grants');
    }
};
