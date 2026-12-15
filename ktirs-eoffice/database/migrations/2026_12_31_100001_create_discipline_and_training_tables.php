<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * HR discipline and training.
 *
 * Discipline: a query is issued to an officer by their head, their ED, the EC or a discipline officer
 * of Human Capital Management; the officer replies by a date. The case is closed, sent for a decision,
 * or referred to a disciplinary panel that hears the officer and recommends. Minor penalties are decided
 * by the head of Human Capital Management, the others by the EC. The officer may appeal to the EC. The
 * outcome goes on the officer's HR record and the letter into their personal file. Access is restricted.
 *
 * Training: HR drafts the year's training plan of programmes and the EC approves it. Heads nominate
 * their staff, or staff ask and their head recommends; HR approves within the places. HR records
 * attendance; each participant reports back with the certificate, and the training goes on the record.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('disciplinary_cases', function (Blueprint $table) {
            $table->id();
            $table->string('number')->unique();
            $table->foreignId('staff_record_id')->constrained();
            $table->foreignId('user_id')->nullable()->constrained(); // the officer's login, when they have one
            $table->foreignId('directorate_id')->nullable()->constrained();
            $table->foreignId('department_id')->nullable()->constrained();
            $table->string('category', 30);
            $table->string('subject');
            $table->text('allegation');
            $table->string('status', 20)->index();
            $table->foreignId('issued_by')->constrained('users');
            $table->date('reply_due_on');
            $table->text('reply')->nullable();
            $table->timestamp('replied_at')->nullable();
            $table->foreignId('reply_recorded_by')->nullable()->constrained('users');
            $table->text('consideration')->nullable();
            $table->foreignId('considered_by')->nullable()->constrained('users');
            $table->timestamp('considered_at')->nullable();
            $table->foreignId('panel_chair_id')->nullable()->constrained('users');
            $table->date('hearing_on')->nullable();
            $table->string('hearing_time', 10)->nullable();
            $table->string('hearing_venue')->nullable();
            $table->text('panel_report')->nullable();
            $table->foreignId('panel_reported_by')->nullable()->constrained('users');
            $table->timestamp('panel_reported_at')->nullable();
            $table->string('recommended_penalty', 30)->nullable();
            $table->string('decision_level', 10)->nullable(); // hcm or ec
            $table->string('penalty', 30)->nullable();
            $table->text('decision')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users');
            $table->timestamp('decided_at')->nullable();
            $table->date('appeal_due_on')->nullable();
            $table->text('appeal')->nullable();
            $table->timestamp('appealed_at')->nullable();
            $table->string('appeal_outcome', 20)->nullable(); // upheld, varied, set_aside
            $table->string('appeal_penalty', 30)->nullable();
            $table->text('appeal_decision')->nullable();
            $table->foreignId('appeal_decided_by')->nullable()->constrained('users');
            $table->timestamp('appeal_decided_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('disciplinary_panel_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('disciplinary_case_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained();
            $table->unique(['disciplinary_case_id', 'user_id']);
        });

        Schema::create('discipline_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('disciplinary_case_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained();
            $table->string('kind', 20)->default('status');
            $table->boolean('internal')->default(false); // not shown to the officer
            $table->text('body');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('training_plans', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('year')->unique();
            $table->string('status', 20);
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->constrained('users');
            $table->foreignId('submitted_by')->nullable()->constrained('users');
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users');
            $table->timestamp('approved_at')->nullable();
            $table->text('return_note')->nullable();
            $table->timestamps();
        });

        Schema::create('training_programmes', function (Blueprint $table) {
            $table->id();
            $table->string('number')->unique();
            $table->foreignId('training_plan_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->string('kind', 20);
            $table->string('provider')->nullable();
            $table->string('venue')->nullable();
            $table->date('starts_on');
            $table->date('ends_on');
            $table->unsignedSmallInteger('places')->nullable();
            $table->decimal('cost_per_head', 15, 2)->nullable();
            $table->string('target')->nullable(); // who it is for, e.g. tax auditors GL 8-12
            $table->text('objectives')->nullable();
            $table->string('status', 20)->index();
            $table->boolean('added_after_approval')->default(false);
            $table->foreignId('coordinator_id')->nullable()->constrained('users');
            $table->text('cancel_note')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();
        });

        Schema::create('training_nominations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('training_programme_id')->constrained()->cascadeOnDelete();
            $table->foreignId('staff_record_id')->constrained();
            $table->foreignId('user_id')->nullable()->constrained();
            $table->string('status', 20)->index();
            $table->text('reason')->nullable();
            $table->foreignId('requested_by')->constrained('users');
            $table->foreignId('recommender_id')->nullable()->constrained('users'); // head asked to recommend a request
            $table->foreignId('recommended_by')->nullable()->constrained('users');
            $table->timestamp('recommended_at')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users');
            $table->timestamp('decided_at')->nullable();
            $table->text('decision_note')->nullable();
            $table->foreignId('attendance_by')->nullable()->constrained('users');
            $table->date('report_due_on')->nullable();
            $table->text('report')->nullable();
            $table->timestamp('reported_at')->nullable();
            $table->foreignId('report_accepted_by')->nullable()->constrained('users');
            $table->timestamp('report_accepted_at')->nullable();
            $table->timestamps();
            $table->unique(['training_programme_id', 'staff_record_id'], 'training_nominations_programme_staff_unique');
        });

        Schema::create('training_events', function (Blueprint $table) {
            $table->id();
            $table->morphs('subject');
            $table->foreignId('user_id')->nullable()->constrained();
            $table->string('kind', 20)->default('status');
            $table->text('body');
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('training_events');
        Schema::dropIfExists('training_nominations');
        Schema::dropIfExists('training_programmes');
        Schema::dropIfExists('training_plans');
        Schema::dropIfExists('discipline_events');
        Schema::dropIfExists('disciplinary_panel_members');
        Schema::dropIfExists('disciplinary_cases');
    }
};
