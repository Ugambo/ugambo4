<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The office diary of the EC and each ED, kept by their P.A.s: engagements (appointments, meetings,
 * events, time away) with staff invited; appointment requests from staff; and the visitors register.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('diary_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('office_id')->constrained('users')->cascadeOnDelete(); // the EC or an ED
            $table->string('kind', 12); // appointment, meeting, event, away
            $table->string('title');
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->string('location')->nullable();
            $table->string('with_whom')->nullable(); // visitor or organisation
            $table->string('contact')->nullable();
            $table->text('notes')->nullable(); // for the office only
            $table->string('status', 12)->default('scheduled'); // scheduled, held, cancelled
            $table->text('cancel_reason')->nullable();
            $table->foreignId('document_id')->nullable()->constrained()->nullOnDelete(); // an invitation letter, say
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['office_id', 'starts_at']);
        });

        Schema::create('diary_entry_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('diary_entry_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unique(['diary_entry_id', 'user_id']);
        });

        Schema::create('appointment_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('office_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('requested_by')->constrained('users')->cascadeOnDelete();
            $table->string('subject');
            $table->text('purpose');
            $table->date('preferred_on')->nullable();
            $table->string('preferred_time', 12)->default('any'); // any, morning, afternoon
            $table->unsignedSmallInteger('minutes')->default(30);
            $table->string('status', 12)->default('pending'); // pending, booked, declined, withdrawn
            $table->text('response')->nullable();
            $table->foreignId('responded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('responded_at')->nullable();
            $table->foreignId('diary_entry_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->index(['office_id', 'status']);
        });

        Schema::create('visitors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('office_id')->constrained('users')->cascadeOnDelete();
            $table->string('name');
            $table->string('organisation')->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('purpose');
            $table->string('tag_no', 20)->nullable();
            $table->foreignId('diary_entry_id')->nullable()->constrained()->nullOnDelete();
            $table->dateTime('arrived_at');
            $table->string('outcome', 12)->default('waiting'); // waiting, seen, referred, left
            $table->foreignId('referred_to')->nullable()->constrained('users')->nullOnDelete();
            $table->text('note')->nullable();
            $table->dateTime('left_at')->nullable();
            $table->foreignId('logged_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['office_id', 'arrived_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('visitors');
        Schema::dropIfExists('appointment_requests');
        Schema::dropIfExists('diary_entry_user');
        Schema::dropIfExists('diary_entries');
    }
};
