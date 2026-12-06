<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Stores: the stores themselves, the item catalogue, the quantity and average
 * cost of each item in each store, vouchers (receipts, issues against approved
 * requisitions, returns, adjustments, transfers, counts, opening balances) and
 * the stock ledger every bin card is read from.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stores', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->string('code', 20)->unique();
            $table->string('location')->nullable();
            $table->foreignId('directorate_id')->nullable()->constrained()->nullOnDelete(); // its Director approves adjustments
            $table->foreignId('keeper_id')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('stock_items', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name');
            $table->string('category', 30)->index();
            $table->string('unit', 30);
            $table->decimal('reorder_level', 14, 2)->default(0);
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('stock_levels', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->foreignId('stock_item_id')->constrained()->cascadeOnDelete();
            $table->decimal('quantity', 14, 2)->default(0);
            $table->decimal('average_cost', 15, 2)->default(0);
            $table->string('bin_location', 50)->nullable();
            $table->timestamps();
            $table->unique(['store_id', 'stock_item_id']);
        });

        Schema::create('stock_vouchers', function (Blueprint $table) {
            $table->id();
            $table->string('number', 60)->unique();
            $table->string('kind', 20)->index();
            $table->string('status', 20)->default('posted')->index();
            $table->foreignId('store_id')->constrained();
            $table->foreignId('to_store_id')->nullable()->constrained('stores');        // transfers
            $table->foreignId('document_id')->nullable()->constrained()->nullOnDelete(); // the requisition an issue answers
            $table->foreignId('party_user_id')->nullable()->constrained('users')->nullOnDelete(); // issued to / returned by
            $table->foreignId('directorate_id')->nullable()->constrained()->nullOnDelete(); // unit charged with an issue
            $table->string('collected_by')->nullable();
            $table->string('supplier')->nullable();
            $table->string('supplier_reference', 100)->nullable(); // delivery note / invoice
            $table->string('order_reference', 100)->nullable();    // LPO / contract
            $table->string('inspected_by')->nullable();
            $table->string('reason', 30)->nullable();              // adjustments
            $table->text('notes')->nullable();
            $table->decimal('total_value', 16, 2)->default(0);
            $table->dateTime('occurred_at');
            $table->foreignId('recorded_by')->constrained('users');
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('decided_at')->nullable();
            $table->text('decision_note')->nullable();
            $table->dateTime('acknowledged_at')->nullable();
            $table->foreignId('acknowledged_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('stock_voucher_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stock_voucher_id')->constrained()->cascadeOnDelete();
            $table->foreignId('stock_item_id')->constrained();
            $table->foreignId('document_item_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('quantity', 14, 2);              // signed for adjustments and counts
            $table->decimal('unit_cost', 15, 2)->nullable();
            $table->decimal('quantity_requested', 14, 2)->nullable();
            $table->decimal('system_quantity', 14, 2)->nullable();  // counts
            $table->decimal('counted_quantity', 14, 2)->nullable(); // counts
            $table->string('note')->nullable();
            $table->timestamps();
        });

        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_id')->constrained();
            $table->foreignId('stock_item_id')->constrained();
            $table->foreignId('stock_voucher_id')->constrained();
            $table->decimal('change', 14, 2);
            $table->decimal('balance_after', 14, 2);
            $table->decimal('unit_cost', 15, 2)->default(0);
            $table->decimal('value_change', 16, 2)->default(0);
            $table->dateTime('moved_at');
            $table->timestamps();
            $table->index(['store_id', 'stock_item_id', 'id']);
        });

        Schema::table('documents', function (Blueprint $table) {
            $table->foreignId('store_id')->nullable()->after('office_id')->constrained()->nullOnDelete();
            $table->string('store_status', 20)->nullable()->after('store_id')->index(); // awaiting, part_issued, issued, closed
        });

        // Requisitions approved before the stores came in wait to be issued
        DB::table('documents')->where('type', 'store_requisition')->where('status', 'approved')->update(['store_status' => 'awaiting']);
    }

    public function down(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            $table->dropConstrainedForeignId('store_id');
            $table->dropColumn('store_status');
        });
        Schema::dropIfExists('stock_movements');
        Schema::dropIfExists('stock_voucher_lines');
        Schema::dropIfExists('stock_vouchers');
        Schema::dropIfExists('stock_levels');
        Schema::dropIfExists('stock_items');
        Schema::dropIfExists('stores');
    }
};
