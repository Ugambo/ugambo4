<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 19, letters and records: standard letter and memo templates, the text
 * read from attachments (searchable scans), email copies and an email log for
 * dispatched letters, and retention rules, archiving and approved disposal of
 * closed files.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('letter_templates', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->string('document_type', 30)->index();
            $table->foreignId('directorate_id')->nullable()->constrained()->nullOnDelete(); // null = every office
            $table->string('subject', 250);
            $table->longText('body');
            $table->json('meta')->nullable();          // e.g. the salutation of a letter
            $table->string('description', 300)->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->unsignedInteger('uses_count')->default(0);
            $table->foreignId('created_by')->constrained('users');
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::table('attachments', function (Blueprint $table) {
            $table->longText('text')->nullable();
            $table->string('text_status', 20)->nullable()->index(); // pending, done, empty, failed, unsupported
            $table->string('text_method', 20)->nullable();         // pdf, ocr, docx, plain
            $table->timestamp('text_extracted_at')->nullable();
        });

        Schema::table('dispatches', function (Blueprint $table) {
            $table->json('cc_emails')->nullable();
        });

        Schema::create('dispatch_emails', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dispatch_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20)->default('first');   // first, resend
            $table->string('to_email', 150);
            $table->json('cc')->nullable();
            $table->json('files')->nullable();              // names of the files attached
            $table->string('status', 20)->default('queued')->index(); // queued, sent, failed
            $table->string('error', 500)->nullable();
            $table->foreignId('sent_by')->constrained('users');
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
        });

        Schema::create('retention_rules', function (Blueprint $table) {
            $table->id();
            $table->string('category', 20)->unique();       // FileCategory
            $table->unsignedSmallInteger('retain_years');
            $table->string('action', 20);                   // archive, review, destroy
            $table->string('notes', 300)->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('disposals', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 80)->unique();
            $table->string('status', 20)->default('proposed')->index(); // proposed, approved, rejected, destroyed
            $table->text('reason');
            $table->string('method', 20);                   // shredding, pulping, burning, other
            $table->foreignId('proposed_by')->constrained('users');
            $table->timestamp('proposed_at');
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note', 1000)->nullable();
            $table->foreignId('destroyed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->date('destroyed_on')->nullable();
            $table->string('witness_name', 150)->nullable();
            $table->timestamps();
        });

        Schema::table('files', function (Blueprint $table) {
            $table->date('retention_due_on')->nullable()->index();
            $table->string('archive_status', 20)->nullable()->index(); // null, archived, destroyed
            $table->date('archived_on')->nullable();
            $table->string('archive_box', 60)->nullable();
            $table->string('archive_location', 150)->nullable();
            $table->foreignId('archived_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('disposal_id')->nullable()->constrained()->nullOnDelete();
            $table->date('reviewed_on')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('files', function (Blueprint $table) {
            $table->dropConstrainedForeignId('disposal_id');
            $table->dropConstrainedForeignId('archived_by');
            $table->dropIndex(['retention_due_on']);
            $table->dropIndex(['archive_status']);
            $table->dropColumn(['retention_due_on', 'archive_status', 'archived_on', 'archive_box', 'archive_location', 'reviewed_on']);
        });
        Schema::dropIfExists('disposals');
        Schema::dropIfExists('retention_rules');
        Schema::dropIfExists('dispatch_emails');
        Schema::table('dispatches', fn (Blueprint $table) => $table->dropColumn('cc_emails'));
        Schema::table('attachments', function (Blueprint $table) {
            $table->dropIndex(['text_status']);
            $table->dropColumn(['text', 'text_status', 'text_method', 'text_extracted_at']);
        });
        Schema::dropIfExists('letter_templates');
    }
};
