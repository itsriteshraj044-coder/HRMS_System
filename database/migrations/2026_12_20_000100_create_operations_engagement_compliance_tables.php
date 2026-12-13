<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 10: assets, documents, helpdesk, announcements, engagement
 * (recognition + suggestions), surveys, grievances, travel, visitors,
 * compliance, disciplinary, succession and workforce planning.
 */
return new class extends Migration
{
    public function up(): void
    {
        // ---- Assets ----
        Schema::create('assets', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('tag', 50);
            $table->string('name');
            $table->string('category', 100)->nullable();
            $table->string('brand')->nullable();
            $table->string('model')->nullable();
            $table->string('serial_number')->nullable();
            $table->date('purchased_on')->nullable();
            $table->string('currency', 3)->nullable();
            $table->unsignedBigInteger('cost_minor')->nullable();
            $table->date('warranty_until')->nullable();
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 20)->default('available'); // available | assigned | maintenance | retired | lost
            $table->string('condition', 20)->default('good'); // new | good | fair | poor | damaged
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'tag']);
        });

        Schema::create('asset_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('asset_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->date('assigned_on');
            $table->date('expected_return_on')->nullable();
            $table->date('returned_on')->nullable();
            $table->string('condition_out', 20)->nullable();
            $table->string('condition_in', 20)->nullable();
            $table->string('notes', 1000)->nullable();
            $table->boolean('acknowledged')->default(false);
            $table->foreignId('assigned_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // ---- Documents ----
        Schema::create('documents', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->nullable()->constrained()->cascadeOnDelete(); // null = company document
            $table->string('title');
            $table->string('category', 50)->default('general'); // policy | contract | id_proof | certificate | general | other
            $table->text('description')->nullable();
            $table->string('path');
            $table->string('mime', 120);
            $table->unsignedBigInteger('size');
            $table->unsignedSmallInteger('version')->default(1);
            $table->date('expires_on')->nullable();
            $table->boolean('requires_acknowledgement')->default(false);
            $table->boolean('visible_to_employee')->default(true);
            $table->foreignId('uploaded_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('document_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('document_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('version');
            $table->string('path');
            $table->string('mime', 120);
            $table->unsignedBigInteger('size');
            $table->foreignId('uploaded_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('document_acknowledgements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('document_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('version');
            $table->timestamp('acknowledged_at');
            $table->unique(['document_id', 'employee_id', 'version']);
        });

        // ---- Helpdesk ----
        Schema::create('ticket_categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->unsignedSmallInteger('sla_hours')->default(48);
            $table->foreignId('default_assignee_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('tickets', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('number', 30);
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ticket_category_id')->nullable()->constrained()->nullOnDelete();
            $table->string('subject');
            $table->text('description');
            $table->string('priority', 10)->default('normal'); // low | normal | high | urgent
            $table->string('status', 20)->default('open'); // open | in_progress | waiting | resolved | closed
            $table->foreignId('assigned_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('due_at')->nullable();
            $table->timestamp('first_response_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamp('sla_breached_at')->nullable();
            $table->unsignedTinyInteger('satisfaction')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'number']);
            $table->index(['tenant_id', 'status']);
        });

        Schema::create('ticket_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ticket_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->text('body');
            $table->boolean('is_internal')->default(false);
            $table->string('attachment_path')->nullable();
            $table->string('attachment_name')->nullable();
            $table->timestamps();
        });

        // ---- Announcements ----
        Schema::create('announcements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->text('body');
            $table->string('audience', 20)->default('all'); // all | departments | branches
            $table->json('audience_ids')->nullable();
            $table->boolean('is_pinned')->default(false);
            $table->boolean('requires_acknowledgement')->default(false);
            $table->timestamp('publish_at');
            $table->timestamp('expires_at')->nullable();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('announcement_reads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('announcement_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('read_at');
            $table->timestamp('acknowledged_at')->nullable();
            $table->unique(['announcement_id', 'user_id']);
        });

        // ---- Engagement ----
        Schema::create('recognitions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('from_employee_id')->constrained('employees')->cascadeOnDelete();
            $table->foreignId('to_employee_id')->constrained('employees')->cascadeOnDelete();
            $table->string('badge', 30); // thank_you | team_player | innovator | above_beyond | customer_hero | leadership
            $table->string('message', 1000);
            $table->timestamps();
        });

        Schema::create('suggestions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->nullable()->constrained()->nullOnDelete(); // null when anonymous
            $table->string('title');
            $table->text('body');
            $table->string('status', 20)->default('new'); // new | under_review | planned | implemented | declined
            $table->text('response')->nullable();
            $table->timestamps();
        });

        // ---- Surveys ----
        Schema::create('surveys', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->text('description')->nullable();
            $table->boolean('is_anonymous')->default(true);
            $table->string('status', 20)->default('draft'); // draft | open | closed
            $table->date('closes_on')->nullable();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('survey_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('survey_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20); // rating | nps | single | multiple | text
            $table->string('label', 500);
            $table->json('options')->nullable();
            $table->boolean('is_required')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('survey_responses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('survey_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->nullable()->constrained()->nullOnDelete(); // null when anonymous
            $table->string('respondent_hash', 64); // HMAC: one response per person without storing who
            $table->timestamp('created_at')->nullable();
            $table->unique(['survey_id', 'respondent_hash']);
        });

        Schema::create('survey_answers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('survey_response_id')->constrained()->cascadeOnDelete();
            $table->foreignId('survey_question_id')->constrained()->cascadeOnDelete();
            $table->json('value');
        });

        // ---- Grievances ----
        Schema::create('grievances', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('number', 30);
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->string('category', 30); // harassment | discrimination | workplace | pay | manager | policy | other
            $table->string('subject');
            $table->text('description');
            $table->string('against')->nullable();
            $table->date('incident_date')->nullable();
            $table->string('status', 20)->default('submitted'); // submitted | under_review | resolved | closed | rejected
            $table->foreignId('assigned_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('resolution')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'number']);
        });

        Schema::create('grievance_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('grievance_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->text('body');
            $table->boolean('is_internal')->default(true);
            $table->timestamps();
        });

        // ---- Disciplinary ----
        Schema::create('disciplinary_cases', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('number', 30);
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->string('type', 30); // verbal_warning | written_warning | final_warning | suspension | termination | other
            $table->date('incident_date');
            $table->string('title');
            $table->text('description');
            $table->string('status', 20)->default('open'); // open | hearing | action_taken | closed | withdrawn
            $table->timestamp('hearing_at')->nullable();
            $table->text('outcome')->nullable();
            $table->boolean('shared_with_employee')->default(false);
            $table->timestamp('employee_acknowledged_at')->nullable();
            $table->text('employee_response')->nullable();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['tenant_id', 'number']);
        });

        // ---- Travel ----
        Schema::create('travel_requests', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('number', 30);
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->string('purpose');
            $table->string('from_place');
            $table->string('to_place');
            $table->date('depart_on');
            $table->date('return_on');
            $table->string('mode', 20); // flight | train | bus | car | other
            $table->boolean('needs_accommodation')->default(false);
            $table->string('currency', 3);
            $table->unsignedBigInteger('estimated_cost_minor')->default(0);
            $table->unsignedBigInteger('advance_minor')->default(0);
            $table->string('status', 20)->default('submitted'); // submitted | approved | rejected | cancelled | completed
            $table->foreignId('decided_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note', 500)->nullable();
            $table->timestamp('advance_paid_at')->nullable();
            $table->unsignedBigInteger('actual_cost_minor')->nullable();
            $table->string('settlement_note', 1000)->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'number']);
        });

        // ---- Visitors ----
        Schema::create('visitors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('company')->nullable();
            $table->string('email')->nullable();
            $table->string('phone', 32)->nullable();
            $table->foreignId('host_employee_id')->nullable()->constrained('employees')->nullOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->string('purpose');
            $table->timestamp('expected_at');
            $table->timestamp('checked_in_at')->nullable();
            $table->timestamp('checked_out_at')->nullable();
            $table->string('badge_number', 30)->nullable();
            $table->string('status', 20)->default('expected'); // expected | checked_in | checked_out | cancelled
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['tenant_id', 'expected_at']);
        });

        // ---- Compliance ----
        Schema::create('compliance_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->string('category', 30); // statutory_filing | licence | audit | policy_review | training | other
            $table->text('description')->nullable();
            $table->foreignId('owner_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('frequency', 20)->default('once'); // once | monthly | quarterly | half_yearly | yearly
            $table->date('due_on');
            $table->unsignedSmallInteger('remind_days_before')->default(7);
            $table->date('last_completed_on')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamp('reminded_at')->nullable();
            $table->timestamps();
        });

        Schema::create('compliance_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('compliance_item_id')->constrained()->cascadeOnDelete();
            $table->date('period_due_on');
            $table->date('completed_on');
            $table->string('note', 1000)->nullable();
            $table->string('evidence_path')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('created_at')->nullable();
        });

        // ---- Succession ----
        Schema::create('succession_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('role_title');
            $table->foreignId('designation_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('incumbent_employee_id')->nullable()->constrained('employees')->nullOnDelete();
            $table->string('risk_of_loss', 10)->default('medium'); // low | medium | high
            $table->string('impact', 10)->default('high'); // low | medium | high
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('successors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('succession_plan_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->string('readiness', 20); // ready_now | one_two_years | three_plus_years
            $table->string('development_notes', 1000)->nullable();
            $table->timestamps();
            $table->unique(['succession_plan_id', 'employee_id']);
        });

        // ---- Workforce planning ----
        Schema::create('headcount_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('period', 20); // e.g. FY2027 or 2027-Q1
            $table->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('planned_headcount');
            $table->string('currency', 3)->nullable();
            $table->unsignedBigInteger('budget_minor')->nullable();
            $table->string('notes', 1000)->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'period', 'department_id']);
        });
    }

    public function down(): void
    {
        foreach (['headcount_plans', 'successors', 'succession_plans', 'compliance_logs', 'compliance_items', 'visitors', 'travel_requests',
            'disciplinary_cases', 'grievance_notes', 'grievances', 'survey_answers', 'survey_responses', 'survey_questions', 'surveys',
            'suggestions', 'recognitions', 'announcement_reads', 'announcements', 'ticket_messages', 'tickets', 'ticket_categories',
            'document_acknowledgements', 'document_versions', 'documents', 'asset_assignments', 'assets'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
