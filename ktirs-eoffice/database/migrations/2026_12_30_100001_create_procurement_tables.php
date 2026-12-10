<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Procurement and the general fixed-asset register. A unit raises a purchase request charged to its
 * budget line; the head of the unit recommends it and the Director, the ED or the EC approves it by
 * amount. Procurement checks whether Stores can supply it, collects quotations from registered
 * suppliers and awards; a local purchase order or a contract is issued. Goods are received into a
 * store (posting a Stores receipt), services and works are certified done by the requesting
 * department, and a payment voucher is prepared from the order. Furniture, buildings, generators,
 * plant and office equipment are kept in the fixed-asset register, with transfers, repairs and
 * disposal approved by a manager.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('suppliers', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('registration_number', 40)->nullable(); // RC or BN number at the CAC
            $table->string('tin', 30)->nullable();
            $table->text('address')->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('email')->nullable();
            $table->string('contact_person')->nullable();
            $table->string('bank_name')->nullable();
            $table->string('bank_account', 20)->nullable();
            $table->json('categories')->nullable(); // goods, services, works
            $table->string('status', 12)->default('active'); // active, suspended, blacklisted
            $table->text('status_note')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();
            $table->index(['status', 'name']);
        });

        Schema::create('purchase_requests', function (Blueprint $table) {
            $table->id();
            $table->string('number', 60)->unique();
            $table->string('kind', 10); // goods, services, works
            $table->string('title');
            $table->text('justification');
            $table->foreignId('directorate_id')->constrained(); // the department asking
            $table->foreignId('department_id')->nullable()->constrained()->nullOnDelete(); // its unit
            $table->foreignId('requested_by')->constrained('users');
            $table->foreignId('budget_line_id')->nullable()->constrained()->nullOnDelete();
            $table->date('needed_by')->nullable();
            $table->decimal('estimated_total', 15, 2);
            $table->string('status', 20); // recommendation, approval, needs_check, sourcing, award_review, ordered, completed, from_store, rejected, cancelled
            $table->foreignId('recommender_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('recommended_at')->nullable();
            $table->string('approval_level', 10)->nullable(); // director, ed, ec
            $table->foreignId('approver_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users');
            $table->timestamp('approved_at')->nullable();
            $table->decimal('approved_amount', 15, 2)->nullable();
            $table->foreignId('checked_by')->nullable()->constrained('users');
            $table->timestamp('checked_at')->nullable();
            $table->unsignedBigInteger('awarded_quotation_id')->nullable();
            $table->text('award_note')->nullable(); // why this supplier, or why fewer quotations
            $table->foreignId('awarded_by')->nullable()->constrained('users');
            $table->timestamp('awarded_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'directorate_id']);
        });

        Schema::create('purchase_request_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_request_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('line_no');
            $table->string('description');
            $table->string('unit', 30)->nullable();
            $table->decimal('quantity', 12, 2);
            $table->decimal('estimated_unit_cost', 15, 2);
            $table->decimal('amount', 15, 2);
        });

        Schema::create('quotations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_request_id')->constrained()->cascadeOnDelete();
            $table->foreignId('supplier_id')->constrained();
            $table->string('reference', 60)->nullable(); // the supplier's own
            $table->date('quoted_on');
            $table->json('prices'); // request line id => unit price
            $table->decimal('total', 15, 2);
            $table->unsignedSmallInteger('delivery_days')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('recorded_by')->constrained('users');
            $table->timestamps();
            $table->unique(['purchase_request_id', 'supplier_id']);
        });

        Schema::create('purchase_orders', function (Blueprint $table) {
            $table->id();
            $table->string('number', 60)->unique();
            $table->string('kind', 10); // lpo, contract
            $table->foreignId('purchase_request_id')->constrained(); // a cancelled order leaves room for a new award
            $table->foreignId('supplier_id')->constrained();
            $table->foreignId('quotation_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('total', 15, 2);
            $table->date('issued_on');
            $table->date('due_on'); // delivery, or completion of the service or works
            $table->string('status', 20)->default('issued'); // issued, part_delivered, delivered, completed, cancelled
            $table->timestamp('completed_at')->nullable();
            $table->foreignId('certified_by')->nullable()->constrained('users');
            $table->text('completion_note')->nullable();
            $table->foreignId('voucher_document_id')->nullable()->constrained('documents')->nullOnDelete();
            $table->foreignId('issued_by')->constrained('users');
            $table->timestamps();
            $table->index(['status', 'due_on']);
        });

        Schema::create('purchase_order_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_order_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('line_no');
            $table->string('description');
            $table->string('unit', 30)->nullable();
            $table->decimal('quantity', 12, 2);
            $table->decimal('unit_price', 15, 2);
            $table->decimal('amount', 15, 2);
            $table->decimal('received_quantity', 12, 2)->default(0);
            $table->foreignId('stock_item_id')->nullable()->constrained()->nullOnDelete(); // what the line goes into Stores as, once received
        });

        Schema::create('purchase_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_order_id')->constrained()->cascadeOnDelete();
            $table->date('received_on');
            $table->string('delivery_note', 60)->nullable(); // the supplier's delivery note or waybill
            $table->foreignId('store_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('stock_voucher_id')->nullable()->constrained()->nullOnDelete(); // the Stores receipt posted
            $table->json('lines'); // order line id => quantity
            $table->text('notes')->nullable();
            $table->foreignId('received_by')->constrained('users');
            $table->timestamps();
        });

        Schema::create('fixed_assets', function (Blueprint $table) {
            $table->id();
            $table->string('tag', 40)->unique();
            $table->string('name');
            $table->string('category', 20); // furniture, building, generator, plant, office_equipment, other
            $table->string('make_model')->nullable();
            $table->string('serial_number')->nullable();
            $table->string('location');
            $table->foreignId('directorate_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('custodian_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('acquired_on')->nullable();
            $table->decimal('cost', 15, 2)->nullable();
            $table->foreignId('supplier_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('purchase_order_id')->nullable()->constrained()->nullOnDelete();
            $table->string('condition', 15)->default('good'); // good, fair, poor, unserviceable
            $table->string('status', 20)->default('in_use'); // in_use, under_repair, disposal_requested, disposed
            $table->text('notes')->nullable();
            $table->text('disposal_reason')->nullable();
            $table->foreignId('disposal_requested_by')->nullable()->constrained('users');
            $table->date('disposed_on')->nullable();
            $table->string('disposal_method', 20)->nullable();
            $table->decimal('disposal_value', 15, 2)->nullable();
            $table->foreignId('disposal_approved_by')->nullable()->constrained('users');
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();
            $table->index(['status', 'category']);
        });

        // The history of each request, order, supplier and asset: who did what, and messages on it
        Schema::create('procurement_events', function (Blueprint $table) {
            $table->id();
            $table->morphs('subject');
            $table->foreignId('user_id')->constrained();
            $table->string('kind', 20); // status, comment
            $table->text('body');
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('procurement_events');
        Schema::dropIfExists('fixed_assets');
        Schema::dropIfExists('purchase_deliveries');
        Schema::dropIfExists('purchase_order_lines');
        Schema::dropIfExists('purchase_orders');
        Schema::dropIfExists('quotations');
        Schema::dropIfExists('purchase_request_lines');
        Schema::dropIfExists('purchase_requests');
        Schema::dropIfExists('suppliers');
    }
};
