<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * HR appraisal, promotion and ID cards.
 *
 * Appraisal: HR opens the year's appraisal; every officer in service with a login gets an appraisal
 * form. The officer fills in the self-assessment, the reporting officer (their immediate head) scores
 * them, the countersigning officer (the head above) agrees or adjusts, the officer signs it as seen,
 * agreeing or not, and HR completes it (settling any disagreement).
 *
 * Promotion: HR opens the year's promotion exercise, lists the officers due by years on grade, with
 * their appraisal scores and any open disciplinary case, records examination scores where needed and
 * recommends. The EC approves; HR then puts the promotions on the records and issues the letters.
 *
 * ID cards: officers ask for a card (new, renewal or replacement); HR approves, prints and hands it
 * over. A card can be checked by its QR code; lost cards and the cards of officers who have left show
 * as not valid.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('appraisal_cycles', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('year')->unique();
            $table->string('status', 20);
            $table->date('self_due_on');
            $table->date('review_due_on');
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->constrained('users');
            $table->foreignId('opened_by')->nullable()->constrained('users');
            $table->timestamp('opened_at')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users');
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('appraisals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('appraisal_cycle_id')->constrained()->cascadeOnDelete();
            $table->foreignId('staff_record_id')->constrained();
            $table->foreignId('user_id')->nullable()->constrained();
            $table->foreignId('directorate_id')->nullable()->constrained();
            $table->foreignId('department_id')->nullable()->constrained();
            $table->unsignedTinyInteger('grade_level')->nullable();
            $table->string('designation')->nullable();
            $table->string('status', 20)->index();
            $table->foreignId('reporting_officer_id')->nullable()->constrained('users');
            $table->foreignId('countersigning_officer_id')->nullable()->constrained('users');
            // The officer's self-assessment
            $table->text('duties')->nullable();
            $table->text('achievements')->nullable();
            $table->text('difficulties')->nullable();
            $table->text('training_needs')->nullable();
            $table->timestamp('submitted_at')->nullable();
            // The reporting officer
            $table->json('scores')->nullable();
            $table->text('strengths')->nullable();
            $table->text('improvements')->nullable();
            $table->text('reporting_comments')->nullable();
            $table->string('promotability', 20)->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users');
            $table->timestamp('reviewed_at')->nullable();
            // The countersigning officer
            $table->boolean('countersign_agrees')->nullable();
            $table->decimal('countersign_score', 3, 2)->nullable();
            $table->text('countersign_comments')->nullable();
            $table->foreignId('countersigned_by')->nullable()->constrained('users');
            $table->timestamp('countersigned_at')->nullable();
            // The officer, having seen it
            $table->boolean('officer_agrees')->nullable();
            $table->text('officer_comments')->nullable();
            $table->timestamp('acknowledged_at')->nullable();
            $table->date('acknowledge_due_on')->nullable();
            // HR
            $table->decimal('score', 3, 2)->nullable();
            $table->string('rating', 20)->nullable();
            $table->text('hr_note')->nullable();
            $table->foreignId('completed_by')->nullable()->constrained('users');
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->unique(['appraisal_cycle_id', 'staff_record_id']);
        });

        Schema::create('promotion_exercises', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('year')->unique();
            $table->date('effective_on');
            $table->string('status', 20);
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->constrained('users');
            $table->foreignId('submitted_by')->nullable()->constrained('users');
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users');
            $table->timestamp('approved_at')->nullable();
            $table->text('return_note')->nullable();
            $table->foreignId('implemented_by')->nullable()->constrained('users');
            $table->timestamp('implemented_at')->nullable();
            $table->timestamps();
        });

        Schema::create('promotion_candidates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('promotion_exercise_id')->constrained()->cascadeOnDelete();
            $table->foreignId('staff_record_id')->constrained();
            $table->foreignId('user_id')->nullable()->constrained();
            $table->foreignId('directorate_id')->nullable()->constrained();
            $table->foreignId('department_id')->nullable()->constrained();
            $table->string('status', 20)->index();
            // Where the officer stands
            $table->unsignedTinyInteger('from_grade')->nullable();
            $table->unsignedTinyInteger('from_step')->nullable();
            $table->string('from_designation')->nullable();
            $table->string('from_rank', 20)->nullable();
            $table->date('on_grade_since')->nullable();
            $table->decimal('years_on_grade', 4, 1)->nullable();
            $table->decimal('appraisal_score', 3, 2)->nullable();
            $table->unsignedTinyInteger('appraisals_counted')->default(0);
            $table->unsignedTinyInteger('open_cases')->default(0);
            $table->boolean('eligible')->default(false);
            $table->json('shortfalls')->nullable();
            $table->boolean('added_by_hr')->default(false);
            // The examination or interview, where the new grade needs one
            $table->decimal('exam_score', 5, 2)->nullable();
            // Where the officer would go
            $table->unsignedTinyInteger('to_grade')->nullable();
            $table->string('to_designation')->nullable();
            $table->string('to_rank', 20)->nullable();
            $table->text('hr_note')->nullable();
            $table->text('decision_note')->nullable();
            $table->string('letter_number')->nullable()->unique();
            $table->foreignId('staff_history_id')->nullable()->constrained('staff_history')->nullOnDelete();
            $table->timestamp('promoted_at')->nullable();
            $table->timestamps();
            $table->unique(['promotion_exercise_id', 'staff_record_id'], 'promotion_candidates_exercise_staff_unique');
        });

        Schema::create('id_cards', function (Blueprint $table) {
            $table->id();
            $table->string('number')->nullable()->unique();
            $table->string('verification_code', 20)->unique();
            $table->foreignId('staff_record_id')->constrained();
            $table->foreignId('user_id')->nullable()->constrained();
            $table->string('kind', 20); // new, renewal, replacement
            $table->string('reason', 20)->nullable(); // lost, damaged, change of details
            $table->string('status', 20)->index();
            $table->text('request_note')->nullable();
            $table->foreignId('requested_by')->constrained('users');
            $table->foreignId('replaces_id')->nullable()->constrained('id_cards')->nullOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users');
            $table->timestamp('decided_at')->nullable();
            $table->text('decision_note')->nullable();
            $table->json('details')->nullable(); // what the card shows, fixed when it is printed
            $table->foreignId('printed_by')->nullable()->constrained('users');
            $table->timestamp('printed_at')->nullable();
            $table->date('issued_on')->nullable();
            $table->date('expires_on')->nullable();
            $table->foreignId('handed_over_by')->nullable()->constrained('users');
            $table->timestamp('collected_at')->nullable();
            $table->timestamp('ended_at')->nullable(); // returned, reported lost, withdrawn or replaced
            $table->text('end_note')->nullable();
            $table->timestamps();
        });

        Schema::create('hr_events', function (Blueprint $table) {
            $table->id();
            $table->morphs('subject');
            $table->foreignId('user_id')->nullable()->constrained();
            $table->string('kind', 20)->default('status');
            $table->boolean('internal')->default(false); // not shown to the officer
            $table->text('body');
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hr_events');
        Schema::dropIfExists('id_cards');
        Schema::dropIfExists('promotion_candidates');
        Schema::dropIfExists('promotion_exercises');
        Schema::dropIfExists('appraisals');
        Schema::dropIfExists('appraisal_cycles');
    }
};
