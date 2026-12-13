<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Rating scales per cycle, 360° feedback requests and performance improvement plans. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('review_cycles', function (Blueprint $table) {
            $table->json('rating_scale')->nullable(); // list of labels; value = position (1-based)
            $table->boolean('feedback_enabled')->default(false);
            $table->boolean('feedback_anonymous')->default(true);
        });

        Schema::create('review_feedback', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('performance_review_id')->constrained()->cascadeOnDelete();
            $table->foreignId('reviewer_employee_id')->constrained('employees')->cascadeOnDelete();
            $table->string('relationship', 20); // peer | direct_report | manager | other
            $table->string('status', 20)->default('pending'); // pending | submitted | declined
            $table->unsignedTinyInteger('rating')->nullable();
            $table->text('strengths')->nullable();
            $table->text('improvements')->nullable();
            $table->foreignId('requested_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamps();
            $table->unique(['performance_review_id', 'reviewer_employee_id']);
        });

        Schema::create('improvement_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->foreignId('owner_employee_id')->nullable()->constrained('employees')->nullOnDelete();
            $table->string('title');
            $table->text('reason');
            $table->date('start_date');
            $table->date('end_date');
            $table->string('status', 20)->default('draft'); // draft | active | extended | succeeded | not_met | cancelled
            $table->text('outcome')->nullable();
            $table->boolean('shared_with_employee')->default(false);
            $table->timestamp('employee_acknowledged_at')->nullable();
            $table->text('employee_comments')->nullable();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('improvement_plan_objectives', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('improvement_plan_id')->constrained()->cascadeOnDelete();
            $table->string('objective');
            $table->text('success_criteria')->nullable();
            $table->date('due_date')->nullable();
            $table->string('status', 20)->default('open'); // open | met | not_met
            $table->timestamps();
        });

        Schema::create('improvement_plan_checkins', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('improvement_plan_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->date('checkin_date');
            $table->text('notes');
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        foreach (['improvement_plan_checkins', 'improvement_plan_objectives', 'improvement_plans', 'review_feedback'] as $t) {
            Schema::dropIfExists($t);
        }
        Schema::table('review_cycles', fn (Blueprint $table) => $table->dropColumn(['rating_scale', 'feedback_enabled', 'feedback_anonymous']));
    }
};
