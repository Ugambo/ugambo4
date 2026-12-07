<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Legal Services: matters (suits to recover tax, appeals at the Tax Appeal Tribunal, prosecutions,
 * suits against the Service, staff and contract disputes) with their court diary of hearings and a
 * history, opened from scratch or on a case referred by Tax Audit; requests for legal advice
 * from any department (opinions, reviews of contracts and letters) with the advice given; and
 * the register of the Service's agreements, with renewals and termination.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('legal_matters', function (Blueprint $table) {
            $table->id();
            $table->string('number', 60)->unique();
            $table->string('kind', 20);
            $table->string('our_side', 12); // claimant (KTIRS sues, appeals or prosecutes) or defendant
            $table->string('title');
            $table->string('other_party');
            $table->string('other_party_counsel')->nullable();
            $table->string('tin', 30)->nullable();
            $table->foreignId('taxpayer_id')->nullable()->constrained()->nullOnDelete();
            $table->string('court', 150);
            $table->string('suit_number', 100)->nullable();
            $table->string('judge', 150)->nullable();
            $table->decimal('amount_claimed', 15, 2)->nullable();
            $table->foreignId('directorate_id')->nullable()->constrained()->nullOnDelete(); // the department the matter concerns
            $table->foreignId('audit_case_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('enforcement_case_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('counsel_id')->nullable()->constrained('users')->nullOnDelete(); // the legal officer in charge
            $table->string('external_counsel')->nullable();
            $table->decimal('fee_agreed', 15, 2)->nullable();
            $table->text('summary');
            $table->string('status', 20)->default('preparing');
            $table->date('filed_on')->nullable();
            $table->date('next_hearing_on')->nullable();
            $table->date('judgment_on')->nullable();
            $table->string('judgment_result', 12)->nullable(); // for, against, part
            $table->decimal('judgment_amount', 15, 2)->nullable();
            $table->text('judgment_summary')->nullable();
            $table->decimal('amount_recovered', 15, 2)->default(0);
            $table->string('outcome', 20)->nullable();
            $table->date('closed_on')->nullable();
            $table->text('closing_note')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users');
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();
            $table->index(['status', 'kind']);
            $table->index('next_hearing_on');
        });

        Schema::create('legal_hearings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('legal_matter_id')->constrained()->cascadeOnDelete();
            $table->date('sits_on');
            $table->string('business', 150); // mention, hearing, adoption of addresses, judgment…
            $table->text('outcome')->nullable(); // what happened, recorded after the sitting
            $table->date('adjourned_to')->nullable();
            $table->foreignId('attended_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('recorded_by')->nullable()->constrained('users');
            $table->timestamp('recorded_at')->nullable();
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();
            $table->index(['sits_on', 'recorded_at']);
        });

        Schema::create('legal_matter_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('legal_matter_id')->constrained()->cascadeOnDelete();
            $table->string('action', 20);
            $table->date('happened_on');
            $table->text('note')->nullable();
            $table->decimal('amount', 15, 2)->nullable();
            $table->foreignId('user_id')->constrained('users');
            $table->timestamps();
        });

        Schema::create('legal_advice_requests', function (Blueprint $table) {
            $table->id();
            $table->string('number', 60)->unique();
            $table->string('kind', 20);
            $table->string('subject');
            $table->text('details');
            $table->foreignId('requester_id')->constrained('users');
            $table->foreignId('directorate_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('urgent')->default(false);
            $table->date('due_on');
            $table->string('status', 20)->default('open');
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->text('advice')->nullable();
            $table->timestamp('answered_at')->nullable();
            $table->foreignId('answered_by')->nullable()->constrained('users');
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();
            $table->index(['status', 'due_on']);
        });

        Schema::create('legal_advice_comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('legal_advice_request_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users');
            $table->string('kind', 12)->default('comment'); // comment, status, assigned
            $table->text('body');
            $table->boolean('internal')->default(false); // a note among Legal staff only
            $table->timestamps();
        });

        Schema::create('legal_agreements', function (Blueprint $table) {
            $table->id();
            $table->string('number', 60)->unique();
            $table->string('title');
            $table->string('kind', 20);
            $table->string('counterparty');
            $table->foreignId('directorate_id')->nullable()->constrained()->nullOnDelete(); // the department responsible
            $table->decimal('value', 15, 2)->nullable();
            $table->date('signed_on')->nullable();
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable(); // none: open-ended
            $table->string('status', 12)->default('active'); // active or terminated
            $table->date('terminated_on')->nullable();
            $table->text('termination_reason')->nullable();
            $table->foreignId('legal_advice_request_id')->nullable()->constrained()->nullOnDelete(); // the review of the draft
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();
            $table->index(['status', 'ends_on']);
        });

        Schema::create('legal_agreement_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('legal_agreement_id')->constrained()->cascadeOnDelete();
            $table->string('action', 20);
            $table->text('note')->nullable();
            $table->date('previous_end')->nullable();
            $table->date('new_end')->nullable();
            $table->foreignId('user_id')->constrained('users');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('legal_agreement_events');
        Schema::dropIfExists('legal_agreements');
        Schema::dropIfExists('legal_advice_comments');
        Schema::dropIfExists('legal_advice_requests');
        Schema::dropIfExists('legal_matter_events');
        Schema::dropIfExists('legal_hearings');
        Schema::dropIfExists('legal_matters');
    }
};
