<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 8 — recruitment (ATS), onboarding and offboarding.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('job_requisitions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('designation_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedSmallInteger('openings')->default(1);
            $table->string('employment_type', 20)->default('full_time');
            $table->text('justification')->nullable();
            $table->string('status', 20)->default('pending'); // pending | approved | rejected | closed
            $table->foreignId('requested_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('decided_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
        });

        Schema::create('job_openings', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('job_requisition_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title');
            $table->string('slug', 120);
            $table->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('designation_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->string('location')->nullable();
            $table->string('employment_type', 20)->default('full_time');
            $table->text('description');
            $table->text('requirements')->nullable();
            $table->string('currency', 3)->nullable();
            $table->unsignedBigInteger('salary_min_minor')->nullable();
            $table->unsignedBigInteger('salary_max_minor')->nullable();
            $table->boolean('show_salary')->default(false);
            $table->unsignedSmallInteger('openings')->default(1);
            $table->string('status', 20)->default('draft'); // draft | open | closed
            $table->boolean('is_public')->default(true);
            $table->timestamp('published_at')->nullable();
            $table->date('closes_on')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'slug']);
        });

        Schema::create('candidates', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('first_name', 100);
            $table->string('last_name', 100)->nullable();
            $table->string('email');
            $table->string('phone', 32)->nullable();
            $table->string('source', 20)->default('career_page');
            $table->string('current_company')->nullable();
            $table->string('linkedin_url')->nullable();
            $table->string('resume_path')->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('consent_at')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'email']);
        });

        Schema::create('job_applications', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('job_opening_id')->constrained()->cascadeOnDelete();
            $table->foreignId('candidate_id')->constrained()->cascadeOnDelete();
            // applied | screening | interview | offer | hired | rejected | withdrawn
            $table->string('stage', 20)->default('applied');
            $table->unsignedTinyInteger('rating')->nullable();
            $table->text('cover_letter')->nullable();
            $table->string('rejection_reason', 500)->nullable();
            $table->foreignId('employee_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->unique(['job_opening_id', 'candidate_id']);
            $table->index(['tenant_id', 'stage']);
        });

        Schema::create('application_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('job_application_id')->constrained()->cascadeOnDelete();
            $table->string('type', 30); // applied | stage | note | interview | offer | hired
            $table->json('data')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('interviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('job_application_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->timestamp('scheduled_at');
            $table->unsignedSmallInteger('duration_minutes')->default(60);
            $table->string('mode', 20)->default('video'); // onsite | phone | video
            $table->string('location')->nullable();
            $table->json('interviewer_ids')->nullable(); // employee ids
            $table->string('status', 20)->default('scheduled'); // scheduled | completed | cancelled
            $table->unsignedTinyInteger('rating')->nullable();
            $table->string('recommendation', 20)->nullable(); // hire | no_hire | maybe
            $table->text('feedback')->nullable();
            $table->timestamps();
        });

        Schema::create('job_offers', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('job_application_id')->constrained()->cascadeOnDelete();
            $table->foreignId('designation_id')->nullable()->constrained()->nullOnDelete();
            $table->string('currency', 3);
            $table->unsignedBigInteger('annual_salary_minor');
            $table->date('joining_date');
            $table->date('expires_on');
            $table->text('terms')->nullable();
            $table->string('status', 20)->default('draft'); // draft | sent | accepted | declined | withdrawn | expired
            $table->string('token_hash', 64)->nullable()->unique();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('responded_at')->nullable();
            $table->timestamps();
        });

        Schema::create('checklist_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20); // onboarding | offboarding
            $table->string('name');
            $table->boolean('is_default')->default(false);
            $table->timestamps();
        });

        Schema::create('checklist_template_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('checklist_template_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('assignee', 20)->default('hr'); // hr | manager | employee | it | finance
            $table->smallInteger('due_offset_days')->default(0);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('employee_checklists', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->foreignId('checklist_template_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 20);
            $table->string('name');
            $table->date('reference_date');
            $table->string('status', 20)->default('in_progress'); // in_progress | completed
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('employee_checklist_tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_checklist_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('assignee', 20)->default('hr');
            $table->date('due_date')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->foreignId('completed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('notes', 500)->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('resignations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->date('submitted_on');
            $table->date('requested_last_day');
            $table->date('approved_last_day')->nullable();
            $table->text('reason');
            $table->string('status', 20)->default('pending'); // pending | accepted | rejected | withdrawn
            $table->foreignId('decided_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note', 500)->nullable();
            $table->timestamps();
        });

        Schema::create('exit_interviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->date('conducted_on');
            $table->foreignId('interviewer_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('primary_reason', 40);
            $table->boolean('would_rejoin')->nullable();
            $table->json('ratings')->nullable(); // manager, growth, compensation, culture, workload: 1–5
            $table->text('feedback')->nullable();
            $table->timestamps();
        });

        Schema::create('final_settlements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->date('last_working_day');
            $table->string('currency', 3);
            $table->json('items'); // [{label, type: earning|deduction, amount_minor}]
            $table->bigInteger('net_minor');
            $table->string('status', 20)->default('draft'); // draft | approved | paid
            $table->foreignId('approved_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->string('notes', 1000)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['final_settlements', 'exit_interviews', 'resignations', 'employee_checklist_tasks', 'employee_checklists', 'checklist_template_items', 'checklist_templates', 'job_offers', 'interviews', 'application_events', 'job_applications', 'candidates', 'job_openings', 'job_requisitions'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
