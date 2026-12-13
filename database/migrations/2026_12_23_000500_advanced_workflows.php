<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Workflow engine v2: parallel steps (steps sharing a position all need an
 * approval), conditional steps, escalation timers, approval delegation and
 * the request context conditions are evaluated against.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workflow_steps', function (Blueprint $table) {
            $table->json('condition')->nullable(); // {field, operator, value}
            $table->unsignedSmallInteger('escalate_after_hours')->nullable();
            $table->string('escalate_to_role_key', 64)->nullable(); // null = members with workflows.manage
        });

        Schema::table('workflow_instances', function (Blueprint $table) {
            $table->json('context')->nullable();
            $table->timestamp('step_started_at')->nullable();
            $table->timestamp('escalated_at')->nullable();
        });

        Schema::table('workflow_actions', function (Blueprint $table) {
            $table->foreignId('workflow_step_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('on_behalf_of_user_id')->nullable()->constrained('users')->nullOnDelete();
        });

        Schema::create('approval_delegations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('delegate_user_id')->constrained('users')->cascadeOnDelete();
            $table->date('starts_on');
            $table->date('ends_on');
            $table->string('reason', 255)->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'user_id', 'ends_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('approval_delegations');
        Schema::table('workflow_actions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('workflow_step_id');
            $table->dropConstrainedForeignId('on_behalf_of_user_id');
        });
        Schema::table('workflow_instances', fn (Blueprint $table) => $table->dropColumn(['context', 'step_started_at', 'escalated_at']));
        Schema::table('workflow_steps', fn (Blueprint $table) => $table->dropColumn(['condition', 'escalate_after_hours', 'escalate_to_role_key']));
    }
};
