<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Correspondence tracking for the EC's and the EDs' offices: replies the Service owes to letters it
 * received, and replies it awaits to letters it sent, each with a due date, an officer and chasers.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reply_trackers', function (Blueprint $table) {
            $table->id();
            $table->string('direction', 10); // owed (to an incoming letter), awaited (to an outgoing letter)
            $table->foreignId('document_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('office_id')->nullable()->constrained('users')->nullOnDelete(); // the EC or an ED
            $table->foreignId('officer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('due_on');
            $table->string('status', 12)->default('open'); // open, answered, closed
            $table->timestamp('answered_at')->nullable();
            $table->foreignId('answer_document_id')->nullable()->constrained('documents')->nullOnDelete();
            $table->string('close_reason', 30)->nullable();
            $table->text('close_note')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('closed_at')->nullable();
            $table->unsignedSmallInteger('chases')->default(0);
            $table->timestamp('last_chased_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['status', 'due_on']);
            $table->index(['office_id', 'direction', 'status']);
        });

        Schema::create('reply_tracker_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reply_tracker_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20); // opened, chased, due_changed, reassigned, note, answered, closed, reopened
            $table->text('body')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reply_tracker_events');
        Schema::dropIfExists('reply_trackers');
    }
};
