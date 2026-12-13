<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * RBAC + module entitlements + audit log.
 *
 * permissions.guard separates the platform catalogue from the tenant
 * catalogue. Tenant roles may only ever be linked to guard=tenant
 * permissions (enforced in App\Services\Access\RoleManager and tested).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('modules', function (Blueprint $table) {
            $table->id();
            $table->string('key', 64)->unique();
            $table->string('name');
            $table->string('description', 500)->nullable();
            $table->string('category', 64);
            $table->string('icon', 64)->nullable();
            $table->json('dependencies')->nullable(); // module keys
            $table->boolean('is_core')->default(false); // cannot be disabled
            $table->boolean('is_available')->default(false); // implemented in this build
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('tenant_modules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('module_key', 64);
            $table->boolean('is_enabled')->default(true);
            $table->string('source', 20)->default('override'); // plan | override | template
            $table->timestamp('enabled_at')->nullable();
            $table->timestamp('disabled_at')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'module_key']);
            $table->foreign('module_key')->references('key')->on('modules')->cascadeOnUpdate();
        });

        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('key', 128); // e.g. employees.view
            $table->string('guard', 20); // platform | tenant
            $table->string('module_key', 64)->nullable();
            $table->string('group', 64);
            $table->string('label');
            $table->string('description', 500)->nullable();
            $table->boolean('supports_scope')->default(false); // own/team/department/branch/all
            $table->timestamps();
            $table->unique(['guard', 'key']);
        });

        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            // NULL only for guard=platform roles.
            $table->foreignId('tenant_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('guard', 20);
            $table->string('key', 64);
            $table->string('name');
            $table->string('description', 500)->nullable();
            $table->boolean('is_system')->default(false); // seeded; key immutable, not deletable
            // Last time template grants were synced into this role (system roles only).
            $table->timestamp('permissions_synced_at')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'guard', 'key']);
            $table->index(['guard', 'key']);
        });

        Schema::create('role_permissions', function (Blueprint $table) {
            $table->foreignId('role_id')->constrained()->cascadeOnDelete();
            $table->foreignId('permission_id')->constrained()->cascadeOnDelete();
            // own | team | department | branch | all (only meaningful when
            // permission.supports_scope is true; otherwise "all").
            $table->string('scope', 20)->default('all');
            $table->primary(['role_id', 'permission_id']);
        });

        Schema::create('membership_roles', function (Blueprint $table) {
            $table->foreignId('membership_id')->constrained('tenant_memberships')->cascadeOnDelete();
            $table->foreignId('role_id')->constrained()->cascadeOnDelete();
            $table->primary(['membership_id', 'role_id']);
        });

        Schema::create('platform_admin_roles', function (Blueprint $table) {
            $table->foreignId('platform_admin_id')->constrained()->cascadeOnDelete();
            $table->foreignId('role_id')->constrained()->cascadeOnDelete();
            $table->primary(['platform_admin_id', 'role_id']);
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->nullable()->constrained()->nullOnDelete();
            $table->string('actor_type', 20)->nullable(); // user | platform_admin | system
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('event', 128);
            $table->string('auditable_type')->nullable();
            $table->unsignedBigInteger('auditable_id')->nullable();
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->json('metadata')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 500)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['tenant_id', 'created_at']);
            $table->index(['auditable_type', 'auditable_id']);
            $table->index(['actor_type', 'actor_id']);
            $table->index('event');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('platform_admin_roles');
        Schema::dropIfExists('membership_roles');
        Schema::dropIfExists('role_permissions');
        Schema::dropIfExists('roles');
        Schema::dropIfExists('permissions');
        Schema::dropIfExists('tenant_modules');
        Schema::dropIfExists('modules');
    }
};
