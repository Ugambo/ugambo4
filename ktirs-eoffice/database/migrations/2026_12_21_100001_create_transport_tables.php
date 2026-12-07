<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Transport & Logistics (the Service's own fleet, not road taxes): the fleet register with each
 * vehicle's papers, service schedule and history; the drivers and their licences; vehicle (trip)
 * requests from any member of staff, approved by their head and allocated a vehicle and driver
 * by the transport unit; the fuel log; and maintenance jobs (services, repairs, tyres, accidents).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fleet_vehicles', function (Blueprint $table) {
            $table->id();
            $table->string('fleet_no', 60)->unique();
            $table->string('plate_number', 20)->unique();
            $table->string('kind', 20);
            $table->string('make', 100);
            $table->string('model', 100)->nullable();
            $table->unsignedSmallInteger('year')->nullable();
            $table->string('colour', 40)->nullable();
            $table->string('chassis_number', 60)->nullable();
            $table->string('engine_number', 60)->nullable();
            $table->string('fuel_type', 20)->default('petrol');
            $table->unsignedTinyInteger('seats')->nullable();
            $table->date('acquired_on')->nullable();
            $table->decimal('cost', 15, 2)->nullable();
            $table->string('status', 20)->default('active');
            $table->foreignId('directorate_id')->nullable()->constrained()->nullOnDelete(); // attached to a department, or the pool if none
            $table->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('assigned_user_id')->nullable()->constrained('users')->nullOnDelete(); // an officer's official vehicle
            $table->foreignId('driver_id')->nullable()->constrained('users')->nullOnDelete(); // regular driver
            $table->unsignedInteger('odometer')->default(0);
            $table->date('insurance_expires_on')->nullable();
            $table->date('licence_expires_on')->nullable();
            $table->date('roadworthiness_expires_on')->nullable();
            $table->unsignedInteger('next_service_km')->nullable();
            $table->date('next_service_on')->nullable();
            $table->text('grounded_reason')->nullable();
            $table->date('disposed_on')->nullable();
            $table->string('disposal_method', 20)->nullable();
            $table->text('disposal_note')->nullable();
            $table->foreignId('disposed_by')->nullable()->constrained('users');
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();
            $table->index(['status', 'kind']);
        });

        Schema::create('fleet_vehicle_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fleet_vehicle_id')->constrained()->cascadeOnDelete();
            $table->string('action', 20);
            $table->text('note')->nullable();
            $table->foreignId('user_id')->constrained('users');
            $table->timestamps();
        });

        Schema::create('fleet_drivers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('licence_number', 60);
            $table->string('licence_class', 20)->nullable();
            $table->date('licence_expires_on');
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();
        });

        Schema::create('trip_requests', function (Blueprint $table) {
            $table->id();
            $table->string('number', 60)->unique();
            $table->foreignId('requester_id')->constrained('users');
            $table->foreignId('directorate_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
            $table->text('purpose');
            $table->string('destination');
            $table->dateTime('departs_at');
            $table->dateTime('returns_at');
            $table->unsignedTinyInteger('passengers')->default(1);
            $table->text('passenger_names')->nullable();
            $table->string('status', 20);
            $table->foreignId('approver_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users');
            $table->dateTime('decided_at')->nullable();
            $table->text('decision_note')->nullable();
            $table->foreignId('fleet_vehicle_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('driver_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('allocated_by')->nullable()->constrained('users');
            $table->dateTime('allocated_at')->nullable();
            $table->text('allocation_note')->nullable();
            $table->unsignedInteger('odometer_out')->nullable();
            $table->unsignedInteger('odometer_in')->nullable();
            $table->dateTime('returned_at')->nullable();
            $table->text('completion_note')->nullable();
            $table->foreignId('completed_by')->nullable()->constrained('users');
            $table->text('cancel_reason')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users');
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();
            $table->index(['status', 'departs_at']);
        });

        Schema::create('fleet_fuel', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fleet_vehicle_id')->constrained()->cascadeOnDelete();
            $table->date('filled_on');
            $table->decimal('litres', 8, 2);
            $table->decimal('amount', 15, 2);
            $table->unsignedInteger('odometer')->nullable();
            $table->string('station')->nullable();
            $table->string('receipt_no', 60)->nullable();
            $table->foreignId('driver_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('trip_request_id')->nullable()->constrained()->nullOnDelete();
            $table->text('notes')->nullable();
            $table->foreignId('recorded_by')->constrained('users');
            $table->timestamps();
            $table->index(['fleet_vehicle_id', 'filled_on']);
        });

        Schema::create('fleet_jobs', function (Blueprint $table) {
            $table->id();
            $table->string('number', 60)->unique();
            $table->foreignId('fleet_vehicle_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20);
            $table->text('description');
            $table->string('workshop')->nullable();
            $table->date('opened_on');
            $table->date('closed_on')->nullable();
            $table->unsignedInteger('odometer')->nullable();
            $table->boolean('off_road')->default(false);
            $table->decimal('cost', 15, 2)->nullable();
            $table->text('work_done')->nullable();
            $table->string('payment_ref', 100)->nullable(); // payment voucher or invoice number
            $table->string('status', 20)->default('open');
            $table->foreignId('recorded_by')->constrained('users');
            $table->foreignId('closed_by')->nullable()->constrained('users');
            $table->timestamps();
            $table->index(['fleet_vehicle_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fleet_jobs');
        Schema::dropIfExists('fleet_fuel');
        Schema::dropIfExists('trip_requests');
        Schema::dropIfExists('fleet_drivers');
        Schema::dropIfExists('fleet_vehicle_events');
        Schema::dropIfExists('fleet_vehicles');
    }
};
