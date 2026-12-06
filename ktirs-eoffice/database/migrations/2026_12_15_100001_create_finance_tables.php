<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Finance & Accounts: the budget (lines by economic code, the yearly
 * appropriation, supplementary budgets, reductions and virements) and the
 * payments register for approved payment vouchers. Payments are made through
 * the bank or the treasury system and recorded here; no money passes through
 * the e-Office.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('budget_lines', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30);              // economic code, e.g. 22020101
            $table->string('name');
            $table->string('category', 20);          // personnel, overhead, capital
            $table->foreignId('directorate_id')->nullable()->constrained()->nullOnDelete(); // null = agency-wide
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['code', 'directorate_id']);
        });

        Schema::create('budget_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('budget_line_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('year');
            $table->decimal('amount', 16, 2);
            $table->foreignId('set_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['budget_line_id', 'year']);
        });

        // Changes to a line's budget during the year: + supplementary / virement in, − reduction / virement out
        Schema::create('budget_adjustments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('budget_line_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('year');
            $table->string('kind', 20);              // supplementary, reduction, virement_in, virement_out
            $table->decimal('amount', 16, 2);        // signed
            $table->string('reference', 100)->nullable(); // approval reference (memo, EC's approval)
            $table->string('note', 500)->nullable();
            $table->uuid('group')->nullable()->index(); // the two halves of a virement
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['budget_line_id', 'year']);
        });

        Schema::table('documents', function (Blueprint $table) {
            $table->foreignId('budget_line_id')->nullable()->after('store_status')->constrained()->nullOnDelete();
            $table->string('pay_status', 20)->nullable()->after('budget_line_id')->index(); // awaiting, part_paid, paid, closed
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->string('number', 60)->unique();  // KTIRS/FIN/PAY/2027/0001
            $table->foreignId('document_id')->constrained()->restrictOnDelete();
            $table->foreignId('budget_line_id')->nullable()->constrained()->nullOnDelete();
            $table->date('paid_on');
            $table->string('method', 20);            // transfer, cheque, e_payment, cash
            $table->string('source_account')->nullable();     // the KTIRS account it was paid from
            $table->string('transaction_reference', 100)->nullable(); // transfer / cheque / payment reference
            $table->string('payee_name');
            $table->string('payee_bank')->nullable();
            $table->string('payee_account', 30)->nullable();
            $table->decimal('gross_amount', 16, 2);  // what the voucher pays, before deductions
            $table->decimal('wht', 16, 2)->default(0);
            $table->decimal('vat', 16, 2)->default(0);
            $table->decimal('stamp_duty', 16, 2)->default(0);
            $table->decimal('other_deductions', 16, 2)->default(0);
            $table->decimal('net_amount', 16, 2);    // what reached the payee
            $table->string('note', 500)->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reversed_at')->nullable();
            $table->foreignId('reversed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reversal_reason', 500)->nullable();
            $table->timestamps();
            $table->index(['paid_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
        Schema::table('documents', function (Blueprint $table) {
            $table->dropConstrainedForeignId('budget_line_id');
            $table->dropColumn('pay_status');
        });
        Schema::dropIfExists('budget_adjustments');
        Schema::dropIfExists('budget_allocations');
        Schema::dropIfExists('budget_lines');
    }
};
