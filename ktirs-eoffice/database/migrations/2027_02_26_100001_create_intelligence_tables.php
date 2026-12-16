<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Intelligence & Investigation (IIU, in the Executive Chairman's office): information given by staff, restricted
 * case files opened to named people only, evidence with its chain of custody, field reports, findings and
 * escalations, and a history of every action and every opening of a case.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('intel_tips', function (Blueprint $table) {
            $table->id();
            $table->string('number', 60)->unique();
            $table->string('subject', 200);
            $table->text('details');
            $table->string('about', 200)->nullable();                  // the person, business or TIN it concerns
            $table->foreignId('reporter_id')->constrained('users');
            $table->boolean('hide_name')->default(false);              // the name is kept from the investigators
            $table->string('status', 15)->default('received');         // received, case_opened, filed
            $table->unsignedBigInteger('case_id')->nullable();
            $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('handled_at')->nullable();
            $table->string('note', 500)->nullable();
            $table->timestamp('reminded_at')->nullable();
            $table->timestamps();
            $table->index('status');
        });

        Schema::create('intel_cases', function (Blueprint $table) {
            $table->id();
            $table->string('number', 60)->unique();
            $table->string('kind', 30);
            $table->string('title', 200);
            $table->text('summary');
            $table->string('classification', 15)->default('confidential'); // restricted, confidential, secret
            $table->string('subject_name', 200)->nullable();
            $table->string('subject_tin', 40)->nullable();
            $table->string('subject_org', 200)->nullable();
            $table->foreignId('subject_user_id')->nullable()->constrained('users')->nullOnDelete(); // a member of staff
            $table->string('source', 500)->nullable();
            $table->foreignId('tip_id')->nullable()->constrained('intel_tips')->nullOnDelete();
            $table->string('risk', 10)->default('medium');
            $table->string('urgency', 15)->default('normal');
            $table->foreignId('lead_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('opened_by')->constrained('users');
            $table->string('status', 15)->default('open');             // open, investigating, review, shelved, closed
            $table->date('target_on')->nullable();
            $table->string('outcome', 25)->nullable();                 // substantiated, unsubstantiated, referred, no_further_action
            $table->text('outcome_note')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reminded_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'target_on']);
        });

        Schema::create('intel_case_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('intel_case_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained();
            $table->string('level', 12)->default('view');              // view, contribute
            $table->string('reason', 300)->nullable();
            $table->foreignId('granted_by')->constrained('users');
            $table->timestamp('revoked_at')->nullable();
            $table->foreignId('revoked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['intel_case_id', 'user_id']);
        });

        Schema::create('intel_evidence', function (Blueprint $table) {
            $table->id();
            $table->foreignId('intel_case_id')->constrained()->cascadeOnDelete();
            $table->string('number', 20);                              // EV-01 within the case
            $table->string('kind', 20);
            $table->string('title', 200);
            $table->text('description')->nullable();
            $table->string('source', 200)->nullable();
            $table->string('location', 200)->nullable();               // where the physical item is kept
            $table->date('collected_on');
            $table->foreignId('collected_by')->constrained('users');
            $table->foreignId('held_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('held_by_name', 150)->nullable();           // someone outside the Service
            $table->string('status', 15)->default('held');             // held, examined, returned, released, destroyed
            $table->timestamps();
            $table->unique(['intel_case_id', 'number']);
        });

        Schema::create('intel_custody', function (Blueprint $table) {
            $table->id();
            $table->foreignId('intel_evidence_id')->constrained('intel_evidence')->cascadeOnDelete();
            $table->string('action', 15);                              // received, transferred, examined, returned, released, destroyed
            $table->string('from_name', 150)->nullable();
            $table->foreignId('to_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('to_name', 150)->nullable();
            $table->string('note', 500)->nullable();
            $table->foreignId('recorded_by')->constrained('users');
            $table->dateTime('happened_at');
            $table->timestamps();
        });

        Schema::create('intel_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('intel_case_id')->constrained()->cascadeOnDelete();
            $table->string('number', 20);                              // FR-01 within the case
            $table->string('title', 200);
            $table->date('report_on');
            $table->string('location', 200)->nullable();
            $table->text('activity');
            $table->text('observations');
            $table->text('recommendation')->nullable();
            $table->foreignId('prepared_by')->constrained('users');
            $table->string('status', 12)->default('submitted');        // submitted, accepted, returned
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('review_note', 500)->nullable();
            $table->timestamps();
            $table->unique(['intel_case_id', 'number']);
        });

        Schema::create('intel_findings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('intel_case_id')->constrained()->cascadeOnDelete();
            $table->string('title', 200);
            $table->text('description');
            $table->string('severity', 10)->default('medium');
            $table->text('recommendation')->nullable();
            $table->json('evidence_ids')->nullable();
            $table->string('status', 16)->default('open');             // open, substantiated, unsubstantiated
            $table->foreignId('recorded_by')->constrained('users');
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
        });

        Schema::create('intel_escalations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('intel_case_id')->constrained()->cascadeOnDelete();
            $table->foreignId('to_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('to_body', 150)->nullable();                // an agency outside the Service
            $table->text('reason');
            $table->string('reference', 100)->nullable();
            $table->foreignId('escalated_by')->constrained('users');
            $table->string('status', 15)->default('sent');             // sent, acknowledged, actioned
            $table->text('response')->nullable();
            $table->timestamp('acknowledged_at')->nullable();
            $table->timestamp('actioned_at')->nullable();
            $table->timestamp('reminded_at')->nullable();
            $table->timestamps();
        });

        Schema::create('intel_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('intel_case_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained();
            $table->string('action', 30);
            $table->text('body')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamps();
            $table->index(['intel_case_id', 'action']);
        });
    }

    public function down(): void
    {
        foreach (['intel_history', 'intel_escalations', 'intel_findings', 'intel_reports', 'intel_custody', 'intel_evidence', 'intel_case_members', 'intel_cases', 'intel_tips'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
