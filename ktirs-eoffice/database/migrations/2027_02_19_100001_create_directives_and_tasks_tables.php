<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Directives (instructions from the EC, an ED, a Director or a head to named officers, each answering for their
 * part) and tasks (work given to one officer, or kept for oneself, with progress, comments and evidence).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('directives', function (Blueprint $table) {
            $table->id();
            $table->string('number', 60)->unique();
            $table->string('subject', 200);
            $table->text('instruction');
            $table->foreignId('issued_by')->constrained('users');      // the principal
            $table->foreignId('recorded_by')->constrained('users');    // the principal or their P.A.
            $table->string('urgency', 15)->default('normal');
            $table->date('due_on');
            $table->string('status', 15)->default('open');             // open, completed, closed, withdrawn
            $table->foreignId('document_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('closed_at')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('closing_note', 500)->nullable();
            $table->timestamps();
            $table->index(['status', 'due_on']);
        });

        Schema::create('directive_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('directive_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained();
            $table->string('status', 15)->default('assigned');         // assigned, acknowledged, in_progress, submitted, completed, closed
            $table->unsignedTinyInteger('progress')->default(0);
            $table->text('response')->nullable();
            $table->timestamp('acknowledged_at')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->foreignId('accepted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reminded_at')->nullable();
            $table->timestamps();
            $table->unique(['directive_id', 'user_id']);
            $table->index(['user_id', 'status']);
        });

        Schema::create('directive_updates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('directive_id')->constrained()->cascadeOnDelete();
            $table->foreignId('directive_assignment_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained();
            $table->string('kind', 20);                                // note, progress, submitted, returned, accepted, ...
            $table->text('body')->nullable();
            $table->unsignedTinyInteger('progress')->nullable();
            $table->timestamps();
        });

        Schema::create('tasks', function (Blueprint $table) {
            $table->id();
            $table->string('number', 60)->unique();
            $table->string('title', 200);
            $table->text('description')->nullable();
            $table->foreignId('assigned_to')->constrained('users');
            $table->foreignId('assigned_by')->constrained('users');
            $table->foreignId('directorate_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
            $table->string('urgency', 15)->default('normal');
            $table->date('starts_on')->nullable();
            $table->date('due_on')->nullable();
            $table->string('status', 15)->default('todo');             // todo, in_progress, review, done, cancelled
            $table->unsignedTinyInteger('progress')->default(0);
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->foreignId('directive_assignment_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('document_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('reminded_at')->nullable();
            $table->timestamps();
            $table->index(['assigned_to', 'status']);
            $table->index(['assigned_by', 'status']);
            $table->index(['status', 'due_on']);
        });

        Schema::create('task_comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('task_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained();
            $table->string('kind', 20)->default('comment');            // comment, started, progress, submitted, returned, accepted, ...
            $table->text('body')->nullable();
            $table->unsignedTinyInteger('progress')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('task_comments');
        Schema::dropIfExists('tasks');
        Schema::dropIfExists('directive_updates');
        Schema::dropIfExists('directive_assignments');
        Schema::dropIfExists('directives');
    }
};
