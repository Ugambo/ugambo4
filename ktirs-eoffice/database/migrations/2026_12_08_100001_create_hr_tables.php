<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * HR department module: the personnel record of every staff member (kept by
 * HR), with history, postings and leave. A login account (made by ICT) links
 * to a staff record; HR's record is the source of the person's official details.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('staff_records', function (Blueprint $table) {
            $table->id();
            $table->string('file_number', 40)->unique(); // also the login staff ID
            $table->string('title', 20)->nullable();
            $table->string('surname', 80);
            $table->string('first_name', 80);
            $table->string('other_names', 80)->nullable();
            $table->string('gender', 10);
            $table->date('date_of_birth')->nullable();
            $table->string('marital_status', 20)->nullable();
            $table->string('state_of_origin', 50)->nullable();
            $table->string('lga', 80)->nullable();
            $table->string('nationality', 50)->default('Nigerian');
            $table->string('nin', 20)->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('alt_phone', 30)->nullable();
            $table->string('email', 150)->nullable();
            $table->text('residential_address')->nullable();
            $table->string('photo_path')->nullable();

            $table->string('employment_type', 20)->default('permanent');
            $table->string('cadre', 80)->nullable();
            $table->unsignedTinyInteger('grade_level')->nullable();
            $table->unsignedTinyInteger('step')->nullable();
            $table->string('designation', 150)->nullable();
            $table->string('rank', 20)->default('staff');
            $table->foreignId('directorate_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
            $table->date('date_of_first_appointment')->nullable();
            $table->date('date_of_present_appointment')->nullable();
            $table->date('date_of_confirmation')->nullable();
            $table->date('date_posted_to_current')->nullable();

            $table->string('status', 20)->default('active')->index();
            $table->date('status_date')->nullable();
            $table->string('status_note', 500)->nullable();

            $table->string('pfa_name', 100)->nullable();
            $table->string('rsa_pin', 30)->nullable();
            $table->string('bank_name', 100)->nullable();
            $table->string('bank_account_number', 20)->nullable();

            $table->foreignId('user_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['surname', 'first_name']);
        });

        Schema::create('staff_next_of_kin', function (Blueprint $table) {
            $table->id();
            $table->foreignId('staff_record_id')->constrained()->cascadeOnDelete();
            $table->string('name', 150);
            $table->string('relationship', 50);
            $table->string('phone', 30)->nullable();
            $table->string('address', 300)->nullable();
            $table->timestamps();
        });

        Schema::create('staff_qualifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('staff_record_id')->constrained()->cascadeOnDelete();
            $table->string('qualification', 100);
            $table->string('course', 150)->nullable();
            $table->string('institution', 150)->nullable();
            $table->unsignedSmallInteger('year_obtained')->nullable();
            $table->timestamps();
        });

        // Promotions, discipline, training, commendations and notes, in one dated history
        Schema::create('staff_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('staff_record_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20)->index();
            $table->date('event_date');
            $table->string('title', 200);
            $table->text('details')->nullable();
            $table->string('reference', 80)->nullable();
            $table->json('data')->nullable(); // e.g. promotion: from/to grade, step, designation, rank
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('postings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('staff_record_id')->constrained()->cascadeOnDelete();
            $table->foreignId('from_directorate_id')->nullable()->constrained('directorates')->nullOnDelete();
            $table->foreignId('from_department_id')->nullable()->constrained('departments')->nullOnDelete();
            $table->foreignId('to_directorate_id')->nullable()->constrained('directorates')->nullOnDelete();
            $table->foreignId('to_department_id')->nullable()->constrained('departments')->nullOnDelete();
            $table->string('new_designation', 150)->nullable();
            $table->string('new_rank', 20)->nullable();
            $table->string('head_of', 20)->nullable(); // directorate | department | null
            $table->date('effective_date')->index();
            $table->string('reference', 80)->nullable();
            $table->string('reason', 500)->nullable();
            $table->foreignId('handover_to_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 20)->default('scheduled')->index(); // scheduled | applied | cancelled
            $table->timestamp('applied_at')->nullable();
            $table->unsignedInteger('items_handed_over')->default(0);
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('leave_types', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name', 80);
            $table->unsignedSmallInteger('days_junior')->default(0); // GL up to the senior threshold; 0 = no fixed limit
            $table->unsignedSmallInteger('days_senior')->default(0);
            $table->boolean('working_days')->default(true); // false = calendar days (e.g. maternity)
            $table->string('gender', 10)->nullable();        // only for this gender
            $table->boolean('requires_document')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('leave_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('staff_record_id')->constrained()->cascadeOnDelete();
            $table->foreignId('leave_type_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('year')->index();
            $table->date('start_date');
            $table->date('end_date');
            $table->date('resumption_date');
            $table->unsignedSmallInteger('days');
            $table->foreignId('document_id')->nullable()->constrained()->nullOnDelete(); // the application
            $table->foreignId('relief_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 20)->default('granted'); // granted | cancelled
            $table->string('note', 500)->nullable();
            $table->foreignId('granted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['start_date', 'end_date']);
        });

        Schema::table('attachments', function (Blueprint $table) {
            $table->string('category', 40)->nullable()->after('attachable_id');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('email')->nullable()->change(); // staff without email sign in with their staff ID
        });
    }

    public function down(): void
    {
        Schema::table('attachments', fn (Blueprint $table) => $table->dropColumn('category'));
        Schema::dropIfExists('leave_records');
        Schema::dropIfExists('leave_types');
        Schema::dropIfExists('postings');
        Schema::dropIfExists('staff_history');
        Schema::dropIfExists('staff_qualifications');
        Schema::dropIfExists('staff_next_of_kin');
        Schema::dropIfExists('staff_records');
    }
};
