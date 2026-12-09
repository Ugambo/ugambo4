<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Official travel and imprest: a request to travel on duty with the allowances worked out from the rates,
 * recommended and approved; the cash advance paid by Accounts; the travel report and the retirement of the
 * advance (what was actually spent), checked by Accounts, with the balance refunded or reimbursed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('travel_rates', function (Blueprint $table) {
            $table->id();
            $table->string('label', 60);
            $table->unsignedTinyInteger('gl_from');
            $table->unsignedTinyInteger('gl_to');
            $table->decimal('within_state', 12, 2); // per night
            $table->decimal('outside_state', 12, 2);
            $table->decimal('abroad', 12, 2);
            $table->timestamps();
        });

        Schema::create('travel_requests', function (Blueprint $table) {
            $table->id();
            $table->string('number', 60)->unique();
            $table->foreignId('traveller_id')->constrained('users');
            $table->foreignId('directorate_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('created_by')->constrained('users');
            $table->text('purpose');
            $table->string('destination', 200);
            $table->string('scope', 15); // within_state, outside_state, abroad
            $table->date('departs_on');
            $table->date('returns_on');
            $table->string('mode', 20); // official_vehicle, road, air, other
            $table->foreignId('document_id')->nullable()->constrained()->nullOnDelete(); // the invitation
            $table->foreignId('diary_entry_id')->nullable()->constrained()->nullOnDelete(); // time away, for the EC and EDs
            $table->unsignedTinyInteger('grade_level')->nullable();
            $table->decimal('rate', 12, 2)->default(0);
            $table->unsignedSmallInteger('nights')->default(0);
            $table->decimal('allowance', 14, 2)->default(0);
            $table->decimal('fare', 14, 2)->default(0);
            $table->decimal('other_costs', 14, 2)->default(0);
            $table->string('other_note')->nullable();
            $table->decimal('estimate', 14, 2)->default(0);
            $table->decimal('advance_requested', 14, 2)->default(0);
            $table->string('status', 15); // recommendation, approval, approved, advanced, retiring, retired, rejected, cancelled
            $table->foreignId('recommender_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('recommended_at')->nullable();
            $table->foreignId('approver_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->decimal('advance_paid', 14, 2)->nullable();
            $table->date('advance_paid_on')->nullable();
            $table->string('advance_reference', 60)->nullable();
            $table->foreignId('advance_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('report')->nullable();
            $table->date('returned_on')->nullable();
            $table->unsignedSmallInteger('actual_nights')->nullable();
            $table->decimal('actual_allowance', 14, 2)->nullable();
            $table->decimal('actual_fare', 14, 2)->nullable();
            $table->decimal('actual_other', 14, 2)->nullable();
            $table->decimal('actual_total', 14, 2)->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->decimal('balance', 14, 2)->nullable(); // advance less what was spent: > 0 to refund, < 0 owed to the traveller
            $table->string('settled_reference', 60)->nullable();
            $table->date('settled_on')->nullable();
            $table->foreignId('retired_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('retired_at')->nullable();
            $table->text('closing_note')->nullable(); // why rejected or cancelled
            $table->timestamps();
            $table->index(['status', 'returns_on']);
            $table->index(['traveller_id', 'status']);
        });

        Schema::create('travel_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('travel_request_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20);
            $table->text('body')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('travel_events');
        Schema::dropIfExists('travel_requests');
        Schema::dropIfExists('travel_rates');
    }
};
