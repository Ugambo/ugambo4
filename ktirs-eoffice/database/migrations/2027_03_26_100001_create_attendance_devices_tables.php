<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 30: fingerprint clocks (ZKTeco) at the gates of headquarters and the area offices. Each clock-in on a
 * device is kept as a punch; the first and last punch of the day become the officer's time in and out.
 * Fingerprints themselves stay on the device and never come here.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendance_devices', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->string('serial_number', 60)->unique();
            $table->foreignId('department_id')->nullable()->constrained('departments')->nullOnDelete(); // area office; none = headquarters
            $table->string('location', 150)->nullable();
            $table->text('allowed_ips')->nullable();
            $table->string('status', 20)->default('pending'); // pending | active | disabled
            $table->string('firmware', 100)->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->string('last_ip', 45)->nullable();
            $table->timestamp('last_punch_at')->nullable();
            $table->unsignedInteger('punches_count')->default(0);
            $table->string('last_problem', 255)->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('reminded_at')->nullable();
            $table->timestamps();
        });

        Schema::create('attendance_punches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('attendance_device_id')->constrained('attendance_devices')->cascadeOnDelete();
            $table->string('pin', 30);
            $table->dateTime('punched_at');
            $table->unsignedTinyInteger('state')->nullable();   // the key pressed on the device (0 in, 1 out ...), not relied on
            $table->unsignedTinyInteger('verify')->nullable();  // how the person was checked (1 fingerprint, 15 face ...)
            $table->string('source', 10)->default('push');      // push (sent by the device) | upload (USB export)
            $table->foreignId('staff_record_id')->nullable()->constrained('staff_records')->nullOnDelete();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();
            $table->unique(['attendance_device_id', 'pin', 'punched_at']);
            $table->index('pin');
            $table->index(['staff_record_id', 'punched_at']);
        });

        Schema::table('staff_records', function (Blueprint $table) {
            $table->string('attendance_pin', 30)->nullable()->unique()->after('file_number');
        });

        Schema::table('attendance_days', function (Blueprint $table) {
            $table->foreignId('attendance_device_id')->nullable()->after('clock_out_ip')->constrained('attendance_devices')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('attendance_days', function (Blueprint $table) {
            $table->dropConstrainedForeignId('attendance_device_id');
        });
        Schema::table('staff_records', function (Blueprint $table) {
            $table->dropUnique(['attendance_pin']);
            $table->dropColumn('attendance_pin');
        });
        Schema::dropIfExists('attendance_punches');
        Schema::dropIfExists('attendance_devices');
    }
};
