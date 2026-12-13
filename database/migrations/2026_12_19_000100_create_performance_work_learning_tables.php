<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 9: performance reviews, goals, projects, tasks, timesheets,
 * learning (courses + assignments) and training sessions.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('review_cycles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->date('period_start');
            $table->date('period_end');
            $table->date('due_on')->nullable();
            $table->boolean('self_review')->default(true);
            $table->string('status', 20)->default('draft'); // draft | active | closed
            $table->timestamp('launched_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('performance_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('review_cycle_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->foreignId('reviewer_employee_id')->nullable()->constrained('employees')->nullOnDelete();
            // self_pending | manager_pending | completed
            $table->string('status', 20)->default('self_pending');
            $table->unsignedTinyInteger('self_rating')->nullable();
            $table->text('self_comments')->nullable();
            $table->timestamp('self_submitted_at')->nullable();
            $table->unsignedTinyInteger('manager_rating')->nullable();
            $table->text('manager_comments')->nullable();
            $table->text('strengths')->nullable();
            $table->text('improvements')->nullable();
            $table->foreignId('reviewed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('manager_submitted_at')->nullable();
            $table->boolean('acknowledged')->default(false);
            $table->timestamp('acknowledged_at')->nullable();
            $table->timestamps();
            $table->unique(['review_cycle_id', 'employee_id']);
        });

        Schema::create('goals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->foreignId('review_cycle_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('parent_goal_id')->nullable()->constrained('goals')->nullOnDelete();
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('metric')->nullable(); // e.g. "Deals closed"
            $table->decimal('start_value', 14, 2)->default(0);
            $table->decimal('target_value', 14, 2)->default(100);
            $table->decimal('current_value', 14, 2)->default(0);
            $table->unsignedTinyInteger('weight')->default(0); // 0–100
            $table->date('due_on')->nullable();
            // not_started | on_track | at_risk | behind | completed | cancelled
            $table->string('status', 20)->default('not_started');
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('goal_check_ins', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('goal_id')->constrained()->cascadeOnDelete();
            $table->decimal('value', 14, 2);
            $table->string('status', 20);
            $table->string('note', 1000)->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('projects', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('code', 30);
            $table->string('client')->nullable();
            $table->text('description')->nullable();
            $table->foreignId('manager_employee_id')->nullable()->constrained('employees')->nullOnDelete();
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->boolean('is_billable')->default(false);
            $table->unsignedInteger('budget_hours')->nullable();
            $table->string('status', 20)->default('active'); // active | on_hold | completed | cancelled
            $table->timestamps();
            $table->unique(['tenant_id', 'code']);
        });

        Schema::create('project_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['project_id', 'employee_id']);
        });

        Schema::create('tasks', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('parent_task_id')->nullable()->constrained('tasks')->cascadeOnDelete();
            $table->string('title');
            $table->text('description')->nullable();
            $table->foreignId('assignee_employee_id')->nullable()->constrained('employees')->nullOnDelete();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('priority', 10)->default('medium'); // low | medium | high | urgent
            $table->string('status', 20)->default('todo'); // todo | in_progress | review | done
            $table->date('due_on')->nullable();
            $table->unsignedInteger('estimate_minutes')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
            $table->index(['tenant_id', 'assignee_employee_id', 'status']);
        });

        Schema::create('task_comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('task_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->text('body');
            $table->timestamps();
        });

        Schema::create('timesheets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->date('week_start');
            $table->string('status', 20)->default('draft'); // draft | submitted | approved | rejected
            $table->unsignedInteger('total_minutes')->default(0);
            $table->unsignedInteger('billable_minutes')->default(0);
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('decided_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note', 500)->nullable();
            $table->timestamps();
            $table->unique(['employee_id', 'week_start']);
        });

        Schema::create('timesheet_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('timesheet_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('task_id')->nullable()->constrained()->nullOnDelete();
            $table->date('work_date');
            $table->unsignedSmallInteger('minutes');
            $table->boolean('is_billable')->default(false);
            $table->string('description', 500)->nullable();
            $table->timestamps();
        });

        Schema::create('courses', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->string('category', 100)->nullable();
            $table->text('description')->nullable();
            $table->longText('content')->nullable();
            $table->string('content_url')->nullable();
            $table->unsignedInteger('duration_minutes')->nullable();
            $table->boolean('is_mandatory')->default(false);
            $table->boolean('self_enroll')->default(true);
            $table->unsignedSmallInteger('validity_months')->nullable(); // certification expiry
            $table->string('status', 20)->default('draft'); // draft | published | archived
            $table->timestamps();
        });

        Schema::create('course_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->foreignId('assigned_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('due_on')->nullable();
            $table->string('status', 20)->default('assigned'); // assigned | in_progress | completed
            $table->unsignedTinyInteger('progress')->default(0);
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->date('expires_on')->nullable();
            $table->unsignedTinyInteger('score')->nullable();
            $table->timestamps();
            $table->unique(['course_id', 'employee_id']);
        });

        Schema::create('training_sessions', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('course_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('trainer')->nullable();
            $table->string('mode', 20)->default('onsite'); // onsite | online
            $table->string('location')->nullable();
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->unsignedSmallInteger('capacity')->nullable();
            $table->boolean('open_registration')->default(true);
            $table->string('status', 20)->default('scheduled'); // scheduled | completed | cancelled
            $table->timestamps();
        });

        Schema::create('training_attendees', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('training_session_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->string('status', 20)->default('registered'); // registered | attended | absent | cancelled
            $table->unsignedTinyInteger('rating')->nullable();
            $table->string('feedback', 1000)->nullable();
            $table->timestamps();
            $table->unique(['training_session_id', 'employee_id']);
        });
    }

    public function down(): void
    {
        foreach (['training_attendees', 'training_sessions', 'course_assignments', 'courses', 'timesheet_entries', 'timesheets', 'task_comments', 'tasks',
            'project_members', 'projects', 'goal_check_ins', 'goals', 'performance_reviews', 'review_cycles'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
