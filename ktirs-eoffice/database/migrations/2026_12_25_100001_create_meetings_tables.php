<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Management meetings. A committee (the Executive Management Committee, the management meeting, a
 * directorate's meeting…) has a chair, a secretary, members and the file its minutes go into. A meeting
 * is called with a notice and an agenda (members may propose items), held (attendance and minutes per
 * item), and its minutes are approved by whoever chaired it, then filed. Decisions become action points,
 * each with an owner and a due date, followed up until they are done.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('committees', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150)->unique();
            $table->string('code', 20)->unique();
            $table->text('description')->nullable();
            $table->foreignId('chair_id')->constrained('users');
            $table->foreignId('secretary_id')->constrained('users');
            $table->foreignId('file_id')->nullable()->constrained('files')->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();
        });

        Schema::create('committee_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('committee_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['committee_id', 'user_id']);
        });

        Schema::create('meetings', function (Blueprint $table) {
            $table->id();
            $table->string('number', 60)->unique();
            $table->foreignId('committee_id')->constrained();
            $table->string('title');
            $table->dateTime('starts_at');
            $table->string('venue', 200);
            $table->string('status', 20)->default('draft'); // draft, called, held, with_chair, approved, cancelled
            $table->foreignId('chaired_by')->nullable()->constrained('users');
            $table->timestamp('notice_sent_at')->nullable();
            $table->timestamp('held_at')->nullable();
            $table->timestamp('minutes_sent_at')->nullable();
            $table->text('return_note')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users');
            $table->text('cancel_reason')->nullable();
            $table->foreignId('file_item_id')->nullable()->constrained('file_items')->nullOnDelete();
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();
            $table->index(['status', 'starts_at']);
        });

        Schema::create('meeting_attendees', function (Blueprint $table) {
            $table->id();
            $table->foreignId('meeting_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained();
            $table->string('role', 10)->default('member');    // member, invited
            $table->string('attendance', 10)->nullable();     // present, apology, absent
            $table->timestamps();
            $table->unique(['meeting_id', 'user_id']);
        });

        Schema::create('agenda_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('meeting_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position')->default(0);
            $table->string('title');
            $table->text('brief')->nullable();
            $table->foreignId('presenter_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 10)->default('accepted'); // proposed, accepted, declined
            $table->foreignId('proposed_by')->nullable()->constrained('users');
            $table->text('decline_reason')->nullable();
            $table->text('minutes')->nullable();
            $table->text('decision')->nullable();
            $table->timestamps();
            $table->index(['meeting_id', 'status', 'position']);
        });

        Schema::create('meeting_actions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('meeting_id')->constrained()->cascadeOnDelete();
            $table->foreignId('agenda_item_id')->nullable()->constrained()->nullOnDelete();
            $table->text('description');
            $table->foreignId('owner_id')->constrained('users');
            $table->date('due_on');
            $table->string('status', 10)->default('open'); // open, done
            $table->timestamp('done_at')->nullable();
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();
            $table->index(['owner_id', 'status']);
            $table->index(['status', 'due_on']);
        });

        Schema::create('meeting_action_updates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('meeting_action_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained();
            $table->string('kind', 12); // update, done, reopened, reassigned
            $table->text('body');
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('meeting_action_updates');
        Schema::dropIfExists('meeting_actions');
        Schema::dropIfExists('agenda_items');
        Schema::dropIfExists('meeting_attendees');
        Schema::dropIfExists('meetings');
        Schema::dropIfExists('committee_members');
        Schema::dropIfExists('committees');
    }
};
