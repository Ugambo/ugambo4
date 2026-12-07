<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Road Taxes: the vehicle register, papers and permits issued (with their fees), the
 * fee schedule, the number plate stock, agents and their commission, bank lodgements
 * of each day's collections, and road offences. No money is received here: fees are
 * paid into the bank (or through the licensing platform) and recorded as seen.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('road_agents', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name');
            $table->string('phone', 30)->nullable();
            $table->foreignId('revenue_centre_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('commission_rate', 5, 2)->default(0); // percent
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('road_fees', function (Blueprint $table) {
            $table->id();
            $table->string('item', 40);              // a paper kind, or offence_{kind}
            $table->string('vehicle_type', 30)->nullable(); // null = any vehicle
            $table->decimal('amount', 14, 2);
            $table->unsignedSmallInteger('validity_months')->nullable();
            $table->timestamps();
            $table->unique(['item', 'vehicle_type']);
        });

        Schema::create('plate_batches', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 60);         // store receipt / supplier delivery reference
            $table->date('received_on');
            $table->string('category', 20);
            $table->string('description');           // e.g. KTN 001 AA to KTN 500 AA
            $table->unsignedInteger('quantity');
            $table->text('note')->nullable();
            $table->foreignId('received_by')->constrained('users');
            $table->timestamps();
        });

        Schema::create('vehicles', function (Blueprint $table) {
            $table->id();
            $table->string('plate_number', 20)->unique();
            $table->string('vehicle_type', 30);
            $table->string('make', 60)->nullable();
            $table->string('model', 60)->nullable();
            $table->string('colour', 30)->nullable();
            $table->unsignedSmallInteger('year')->nullable();
            $table->string('chassis_number', 40)->nullable()->unique();
            $table->string('engine_number', 40)->nullable();
            $table->string('owner_name');
            $table->string('owner_phone', 30)->nullable();
            $table->string('owner_address')->nullable();
            $table->string('owner_tin', 30)->nullable();
            $table->foreignId('revenue_centre_id')->nullable()->constrained()->nullOnDelete();
            $table->date('registered_on')->nullable();
            $table->string('status', 20)->default('active');
            $table->text('note')->nullable();
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();
            $table->index('owner_name');
        });

        Schema::create('plates', function (Blueprint $table) {
            $table->id();
            $table->string('number', 20)->unique();
            $table->string('category', 20);
            $table->foreignId('plate_batch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('revenue_centre_id')->nullable()->constrained()->nullOnDelete(); // null = at headquarters
            $table->string('status', 20)->default('in_stock');
            $table->foreignId('vehicle_id')->nullable()->constrained()->nullOnDelete();
            $table->date('issued_on')->nullable();
            $table->date('sent_on')->nullable();
            $table->string('note')->nullable();
            $table->timestamps();
            $table->index(['status', 'revenue_centre_id', 'category']);
        });

        Schema::create('road_papers', function (Blueprint $table) {
            $table->id();
            $table->string('number', 60)->unique();
            $table->string('kind', 30);
            $table->foreignId('vehicle_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('holder_name');            // the owner, or the driver for licences and permits
            $table->string('holder_phone', 30)->nullable();
            $table->date('issued_on');
            $table->date('expires_on')->nullable();
            $table->decimal('amount', 14, 2)->default(0);
            $table->string('receipt_reference', 100)->nullable();
            $table->foreignId('revenue_centre_id')->constrained();
            $table->foreignId('road_agent_id')->nullable()->constrained()->nullOnDelete();
            $table->json('meta')->nullable();          // e.g. the previous owner on a change of ownership
            $table->string('note')->nullable();
            $table->string('source', 10)->default('manual');
            $table->foreignId('issued_by')->constrained('users');
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancel_reason')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['revenue_centre_id', 'issued_on']);
            $table->index(['vehicle_id', 'kind', 'expires_on']);
        });

        Schema::create('road_offences', function (Blueprint $table) {
            $table->id();
            $table->string('number', 60)->unique();
            $table->date('offence_on');
            $table->string('location');
            $table->foreignId('revenue_centre_id')->constrained();
            $table->string('plate_number', 20)->nullable();
            $table->foreignId('vehicle_id')->nullable()->constrained()->nullOnDelete();
            $table->string('offender_name');
            $table->string('offender_phone', 30)->nullable();
            $table->string('offence', 30);
            $table->decimal('fine', 14, 2);
            $table->boolean('impounded')->default(false);
            $table->date('released_on')->nullable();
            $table->string('status', 20)->default('unpaid');
            $table->date('paid_on')->nullable();
            $table->string('receipt_reference', 100)->nullable();
            $table->text('note')->nullable();
            $table->foreignId('officer_id')->constrained('users');
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['revenue_centre_id', 'status']);
        });

        Schema::create('road_lodgements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('revenue_centre_id')->constrained();
            $table->foreignId('road_agent_id')->nullable()->constrained()->nullOnDelete();
            $table->date('collection_date');          // the day whose takings were banked
            $table->date('banked_on');
            $table->string('bank', 60);
            $table->string('reference', 100);
            $table->decimal('amount', 14, 2);
            $table->string('source', 10)->default('manual');
            $table->foreignId('recorded_by')->constrained('users');
            $table->timestamps();
            $table->unique(['bank', 'reference']);
            $table->index(['revenue_centre_id', 'collection_date']);
        });

        Schema::create('road_tax_days', function (Blueprint $table) {
            $table->id();
            $table->foreignId('revenue_centre_id')->constrained();
            $table->date('day');
            $table->decimal('collected', 14, 2);       // as it stood when explained
            $table->decimal('banked', 14, 2);
            $table->text('note');
            $table->foreignId('explained_by')->constrained('users');
            $table->timestamps();
            $table->unique(['revenue_centre_id', 'day']);
        });

        Schema::create('agent_commissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('road_agent_id')->constrained()->cascadeOnDelete();
            $table->string('month', 7);               // YYYY-MM
            $table->decimal('collections', 14, 2);
            $table->decimal('rate', 5, 2);
            $table->decimal('amount', 14, 2);
            $table->string('status', 20)->default('draft');
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->date('paid_on')->nullable();
            $table->string('payment_reference', 100)->nullable();
            $table->foreignId('paid_recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['road_agent_id', 'month']);
        });
    }

    public function down(): void
    {
        foreach (['agent_commissions', 'road_tax_days', 'road_lodgements', 'road_offences', 'road_papers', 'plates', 'vehicles', 'plate_batches', 'road_fees', 'road_agents'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
