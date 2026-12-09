<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Internal Audit: the yearly audit programme the EC approves; audits (engagements) of units, from
 * the programme or special; audit queries to units with a date to reply by; findings with the
 * unit's response and agreed action, followed up until Internal Audit closes them; and, when the
 * setting is on, Internal Audit's check of payment vouchers before Finance pays them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('internal_audit_programmes', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('year')->unique();
            $table->string('title');
            $table->text('notes')->nullable();
            $table->string('status', 20)->default('draft'); // draft, submitted, approved
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users');
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();
        });

        Schema::create('internal_audit_engagements', function (Blueprint $table) {
            $table->id();
            $table->string('number', 60)->unique();
            $table->foreignId('audit_programme_id')->nullable()->constrained('internal_audit_programmes')->nullOnDelete();
            $table->string('kind', 20);
            $table->string('title');
            $table->foreignId('directorate_id')->constrained(); // the unit audited
            $table->unsignedTinyInteger('quarter')->nullable();
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->text('objectives');
            $table->foreignId('lead_id')->nullable()->constrained('users')->nullOnDelete();
            $table->json('team_ids')->nullable();
            $table->string('status', 20)->default('planned'); // planned, fieldwork, reported, closed, cancelled
            $table->timestamp('started_at')->nullable();
            $table->text('report_summary')->nullable();
            $table->timestamp('reported_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->text('closing_note')->nullable();
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();
            $table->index(['status', 'directorate_id']);
        });

        Schema::create('internal_audit_queries', function (Blueprint $table) {
            $table->id();
            $table->string('number', 60)->unique();
            $table->foreignId('audit_engagement_id')->nullable()->constrained('internal_audit_engagements')->nullOnDelete();
            $table->foreignId('document_id')->nullable()->constrained()->nullOnDelete(); // a voucher queried before payment
            $table->foreignId('directorate_id')->constrained(); // the unit queried
            $table->foreignId('addressed_to')->constrained('users');
            $table->string('subject');
            $table->text('details');
            $table->date('due_on');
            $table->string('status', 20)->default('issued'); // issued, replied, escalated, closed
            $table->text('reply')->nullable();
            $table->timestamp('replied_at')->nullable();
            $table->foreignId('replied_by')->nullable()->constrained('users');
            $table->string('outcome', 20)->nullable(); // satisfactory, unsatisfactory
            $table->timestamp('closed_at')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users');
            $table->foreignId('raised_by')->constrained('users');
            $table->timestamps();
            $table->index(['status', 'due_on']);
        });

        Schema::create('internal_audit_findings', function (Blueprint $table) {
            $table->id();
            $table->string('number', 60)->unique();
            $table->foreignId('audit_engagement_id')->nullable()->constrained('internal_audit_engagements')->nullOnDelete();
            $table->foreignId('audit_query_id')->nullable()->constrained('internal_audit_queries')->nullOnDelete();
            $table->foreignId('directorate_id')->constrained(); // the unit that must act
            $table->string('title');
            $table->text('observation');
            $table->string('risk', 10); // high, medium, low
            $table->text('recommendation');
            $table->decimal('amount_involved', 15, 2)->nullable();
            $table->string('status', 20)->default('open'); // open, responded, implemented, closed, risk_accepted
            $table->text('management_response')->nullable();
            $table->text('agreed_action')->nullable();
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete(); // who carries out the action
            $table->date('target_on')->nullable();
            $table->date('response_due_on');
            $table->timestamp('responded_at')->nullable();
            $table->timestamp('implemented_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users');
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();
            $table->index(['status', 'directorate_id']);
        });

        Schema::create('voucher_audit_checks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('document_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('status', 12)->default('pending'); // pending, passed, queried
            $table->text('note')->nullable();
            $table->foreignId('audit_query_id')->nullable()->constrained('internal_audit_queries')->nullOnDelete();
            $table->foreignId('checked_by')->nullable()->constrained('users');
            $table->timestamp('checked_at')->nullable();
            $table->timestamps();
            $table->index('status');
        });

        // The history of each programme, audit, query and finding: who did what, and messages between Audit and the unit
        Schema::create('internal_audit_events', function (Blueprint $table) {
            $table->id();
            $table->morphs('subject');
            $table->foreignId('user_id')->constrained();
            $table->string('kind', 20); // status, comment
            $table->text('body');
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('internal_audit_events');
        Schema::dropIfExists('voucher_audit_checks');
        Schema::dropIfExists('internal_audit_findings');
        Schema::dropIfExists('internal_audit_queries');
        Schema::dropIfExists('internal_audit_engagements');
        Schema::dropIfExists('internal_audit_programmes');
    }
};
