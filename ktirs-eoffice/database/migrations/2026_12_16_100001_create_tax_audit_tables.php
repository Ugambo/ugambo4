<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tax Audit & Compliance: the yearly audit plan, a case file for each taxpayer
 * audited (team, documents requested, findings, the taxpayer's response, what
 * has been collected), compliance visits and enforcement, and the employers'
 * annual returns tracker. Taxpayers are typed in (the TMS is not connected);
 * no money is handled here.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_plans', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('year');
            $table->string('title');
            $table->string('status', 20)->default('draft'); // draft, submitted, approved, returned
            $table->text('notes')->nullable();
            $table->foreignId('prepared_by')->constrained('users');
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->text('return_note')->nullable();
            $table->timestamps();
            $table->index(['year', 'status']);
        });

        Schema::create('audit_cases', function (Blueprint $table) {
            $table->id();
            $table->string('number', 60)->unique();
            $table->foreignId('audit_plan_id')->nullable()->constrained()->nullOnDelete();
            $table->string('taxpayer_name');
            $table->string('tin', 30)->nullable();
            $table->string('taxpayer_type', 20);           // individual, business, employer, mda
            $table->string('address')->nullable();
            $table->string('phone', 30)->nullable();
            $table->foreignId('revenue_centre_id')->nullable()->constrained()->nullOnDelete(); // tax office
            $table->text('selection_reason');
            $table->string('audit_type', 10);              // desk, field
            $table->json('tax_head_ids')->nullable();
            $table->date('period_from');
            $table->date('period_to');
            $table->string('status', 20)->default('planned');
            $table->string('outcome', 20)->nullable();     // when closed: settled, nil, withdrawn
            $table->foreignId('lead_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->constrained('users');
            $table->date('notice_issued_on')->nullable();
            $table->date('fieldwork_started_on')->nullable();
            $table->date('findings_issued_on')->nullable();
            $table->date('response_due_on')->nullable();
            $table->string('response', 20)->nullable();    // accepted, objected
            $table->date('responded_on')->nullable();
            $table->text('objection_grounds')->nullable();
            $table->unsignedSmallInteger('instalments')->nullable();
            $table->date('first_instalment_on')->nullable();
            $table->date('referred_on')->nullable();
            $table->date('closed_on')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('closing_note')->nullable();
            $table->timestamps();
            $table->index(['status']);
            $table->index(['tin']);
        });

        Schema::create('audit_case_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('audit_case_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unique(['audit_case_id', 'user_id']);
        });

        // What happened on the case, in order: visits, meetings, letters, responses, decisions
        Schema::create('audit_case_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('audit_case_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 30);
            $table->date('happened_on');
            $table->text('note')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('audit_case_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('audit_case_id')->constrained()->cascadeOnDelete();
            $table->string('description');
            $table->date('requested_on');
            $table->date('due_on')->nullable();
            $table->date('received_on')->nullable();
            $table->string('note')->nullable();
            $table->timestamps();
        });

        Schema::create('audit_findings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('audit_case_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tax_head_id')->nullable()->constrained()->nullOnDelete();
            $table->string('description');                // the period or item, e.g. "PAYE 2024: allowances not taxed"
            $table->decimal('tax_due', 16, 2)->default(0);
            $table->decimal('tax_paid', 16, 2)->default(0);
            $table->decimal('penalty', 16, 2)->default(0);
            $table->decimal('interest', 16, 2)->default(0);
            $table->string('note')->nullable();
            $table->timestamps();
        });

        // Payments of the additional assessment seen on the bank statement or receipts (recorded, not processed)
        Schema::create('audit_collections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('audit_case_id')->constrained()->cascadeOnDelete();
            $table->date('received_on');
            $table->decimal('amount', 16, 2);
            $table->string('reference', 100);
            $table->string('note')->nullable();
            $table->foreignId('recorded_by')->constrained('users');
            $table->timestamps();
        });

        Schema::create('enforcement_cases', function (Blueprint $table) {
            $table->id();
            $table->string('number', 60)->unique();
            $table->string('business_name');
            $table->string('tin', 30)->nullable();
            $table->string('address');
            $table->string('phone', 30)->nullable();
            $table->foreignId('revenue_centre_id')->nullable()->constrained()->nullOnDelete();
            $table->string('finding', 20);                 // unregistered, not_filing, underpaying, not_remitting, other
            $table->string('status', 20)->default('open'); // open, complied, legal, closed
            $table->decimal('amount_demanded', 16, 2)->nullable();
            $table->decimal('amount_paid', 16, 2)->default(0);
            $table->date('visited_on');
            $table->date('follow_up_on')->nullable();
            $table->foreignId('officer_id')->constrained('users');
            $table->foreignId('created_by')->constrained('users');
            $table->date('closed_on')->nullable();
            $table->text('note')->nullable();
            $table->timestamps();
            $table->index(['status', 'follow_up_on']);
        });

        Schema::create('enforcement_actions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('enforcement_case_id')->constrained()->cascadeOnDelete();
            $table->string('action', 20);
            $table->date('done_on');
            $table->decimal('amount', 16, 2)->nullable();
            $table->text('note')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });

        // Employers' annual returns of staff emoluments and PAYE, due by 31 January for the year before
        Schema::create('employer_returns', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('year');
            $table->string('employer_name');
            $table->string('tin', 30)->nullable();
            $table->string('address')->nullable();
            $table->foreignId('revenue_centre_id')->nullable()->constrained()->nullOnDelete();
            $table->date('received_on')->nullable();
            $table->unsignedInteger('staff_count')->nullable();
            $table->decimal('total_emoluments', 18, 2)->nullable();
            $table->decimal('paye_deducted', 16, 2)->nullable();
            $table->date('reminded_on')->nullable();
            $table->unsignedSmallInteger('reminders')->default(0);
            $table->string('note')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['year', 'employer_name']);
        });
    }

    public function down(): void
    {
        foreach (['employer_returns', 'enforcement_actions', 'enforcement_cases', 'audit_collections', 'audit_findings', 'audit_case_documents', 'audit_case_events', 'audit_case_members', 'audit_cases', 'audit_plans'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
