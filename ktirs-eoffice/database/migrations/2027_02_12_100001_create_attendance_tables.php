<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 24: attendance. Officers clock in and out; a day not clocked is marked at the close of work (absent, on
 * leave or away on official duty); lateness, leaving early, absence and a missing clock-out are exceptions the
 * officer explains and HR resolves. Official duty outside the office is confirmed by the officer's head.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendance_days', function (Blueprint $table) {
            $table->id();
            $table->foreignId('staff_record_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->date('work_date');
            $table->timestamp('clock_in_at')->nullable();
            $table->timestamp('clock_out_at')->nullable();
            $table->string('status', 20); // present | late | absent | on_leave | outside_duty | excused
            $table->unsignedSmallInteger('late_minutes')->default(0);
            $table->unsignedSmallInteger('early_minutes')->default(0);
            $table->unsignedSmallInteger('worked_minutes')->default(0);
            $table->string('clock_in_ip', 45)->nullable();
            $table->string('clock_out_ip', 45)->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete(); // someone else recorded it
            $table->string('remarks', 500)->nullable();
            $table->timestamps();
            $table->unique(['staff_record_id', 'work_date']);
            $table->index(['work_date', 'status']);
        });

        Schema::create('attendance_outside_duties', function (Blueprint $table) {
            $table->id();
            $table->foreignId('staff_record_id')->constrained()->cascadeOnDelete();
            $table->date('starts_on');
            $table->date('ends_on');
            $table->string('place', 200);
            $table->string('reason', 1000);
            $table->string('status', 20)->default('pending'); // pending | confirmed | declined | cancelled
            $table->foreignId('requested_by')->constrained('users');
            $table->foreignId('confirmer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note', 1000)->nullable();
            $table->timestamps();
            $table->index(['staff_record_id', 'starts_on', 'ends_on'], 'att_od_staff_dates');
            $table->index(['status', 'confirmer_id']);
        });

        Schema::create('attendance_exceptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('staff_record_id')->constrained()->cascadeOnDelete();
            $table->foreignId('attendance_day_id')->nullable()->constrained()->nullOnDelete();
            $table->date('work_date');
            $table->string('kind', 20); // late | early | absent | no_clock_out
            $table->unsignedSmallInteger('minutes')->default(0);
            $table->string('status', 20)->default('open'); // open | explained | resolved
            $table->text('explanation')->nullable();
            $table->timestamp('explained_at')->nullable();
            $table->date('explain_by')->nullable();
            $table->string('resolution', 20)->nullable(); // excused | outside_duty | leave | warned | query | no_action
            $table->text('resolution_note')->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->foreignId('leave_record_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('reminded_at')->nullable();
            $table->timestamps();
            $table->unique(['staff_record_id', 'work_date', 'kind'], 'att_exc_staff_date_kind');
            $table->index(['status', 'work_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_exceptions');
        Schema::dropIfExists('attendance_outside_duties');
        Schema::dropIfExists('attendance_days');
    }
};
