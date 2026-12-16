<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 27: Internal Audit's risk register, working papers on internal and tax audits, and HR's
 * confirmation of appointment at the end of probation.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_risks', function (Blueprint $table) {
            $table->id();
            $table->string('number')->unique();
            $table->string('title');
            $table->text('description');
            $table->string('category', 30)->index();
            $table->foreignId('directorate_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedTinyInteger('likelihood');
            $table->unsignedTinyInteger('impact');
            $table->unsignedTinyInteger('score')->index();
            $table->text('controls')->nullable();
            $table->string('control_rating', 20)->nullable();
            $table->text('mitigation')->nullable();
            $table->date('target_on')->nullable();
            $table->unsignedTinyInteger('residual_likelihood')->nullable();
            $table->unsignedTinyInteger('residual_impact')->nullable();
            $table->string('status', 20)->default('open')->index();
            $table->date('review_on')->nullable()->index();
            $table->timestamp('last_reviewed_at')->nullable();
            $table->text('closing_note')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('audit_risk_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('audit_risk_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind', 20);
            $table->unsignedTinyInteger('likelihood')->nullable();
            $table->unsignedTinyInteger('impact')->nullable();
            $table->text('body');
            $table->timestamps();
        });

        Schema::create('audit_engagement_risk', function (Blueprint $table) {
            $table->foreignId('audit_engagement_id')->constrained('internal_audit_engagements')->cascadeOnDelete();
            $table->foreignId('audit_risk_id')->constrained()->cascadeOnDelete();
            $table->primary(['audit_engagement_id', 'audit_risk_id']);
        });

        Schema::table('internal_audit_findings', function (Blueprint $table) {
            $table->foreignId('audit_risk_id')->nullable()->after('audit_query_id')->constrained()->nullOnDelete();
        });

        Schema::create('working_papers', function (Blueprint $table) {
            $table->id();
            $table->morphs('workable');
            $table->string('reference', 20);
            $table->string('title');
            $table->text('objective')->nullable();
            $table->text('work_done');
            $table->text('results')->nullable();
            $table->text('conclusion')->nullable();
            $table->string('status', 20)->default('draft')->index();
            $table->foreignId('prepared_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_note')->nullable();
            $table->timestamps();
            $table->unique(['workable_type', 'workable_id', 'reference']);
        });

        Schema::create('confirmations', function (Blueprint $table) {
            $table->id();
            $table->string('number')->unique();
            $table->foreignId('staff_record_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->date('appointed_on');
            $table->date('due_on')->index();
            $table->string('status', 20)->default('due')->index();
            $table->foreignId('reporter_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('report_requested_at')->nullable();
            $table->date('report_due_on')->nullable();
            $table->json('scores')->nullable();
            $table->text('report')->nullable();
            $table->string('head_recommendation', 20)->nullable();
            $table->timestamp('reported_at')->nullable();
            $table->string('hr_recommendation', 20)->nullable();
            $table->text('hr_note')->nullable();
            $table->unsignedTinyInteger('extend_months')->nullable();
            $table->foreignId('recommended_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('recommended_at')->nullable();
            $table->string('decision', 20)->nullable();
            $table->text('decision_note')->nullable();
            $table->date('effective_on')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('letter_number')->nullable()->unique();
            $table->unsignedTinyInteger('extensions')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('confirmation_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('confirmation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->text('body');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('confirmation_events');
        Schema::dropIfExists('confirmations');
        Schema::dropIfExists('working_papers');
        Schema::table('internal_audit_findings', function (Blueprint $table) {
            $table->dropConstrainedForeignId('audit_risk_id');
        });
        Schema::dropIfExists('audit_engagement_risk');
        Schema::dropIfExists('audit_risk_events');
        Schema::dropIfExists('audit_risks');
    }
};
