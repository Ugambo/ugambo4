<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Revenue administration: taxpayers (typed in until the tax management system is
 * linked), assessments raised, collections (receipts from the payment platform)
 * matched to the collecting banks' statements, tax clearance certificates,
 * objections to assessments and refunds. No money is received here: receipts and
 * bank statements are imported as CSV and matched.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('taxpayers', function (Blueprint $table) {
            $table->id();
            $table->string('tin', 30)->nullable()->unique();
            $table->string('name');
            $table->string('type', 20);
            $table->string('phone', 30)->nullable();
            $table->string('email')->nullable();
            $table->string('address')->nullable();
            $table->string('rc_number', 30)->nullable(); // CAC registration (businesses)
            $table->foreignId('revenue_centre_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->text('note')->nullable();
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();
            $table->index('name');
        });

        Schema::create('assessments', function (Blueprint $table) {
            $table->id();
            $table->string('number', 60)->unique();
            $table->foreignId('taxpayer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tax_head_id')->constrained();
            $table->string('kind', 20);
            $table->unsignedSmallInteger('year');
            $table->date('period_from')->nullable();
            $table->date('period_to')->nullable();
            $table->decimal('income', 16, 2)->nullable();
            $table->decimal('amount', 16, 2);
            $table->foreignId('revenue_centre_id')->constrained();
            $table->string('status', 20)->default('draft');
            $table->date('issued_on')->nullable();
            $table->date('due_on')->nullable();
            $table->foreignId('supersedes_id')->nullable()->constrained('assessments')->nullOnDelete();
            $table->text('basis')->nullable();   // how it was worked out, printed on the notice
            $table->text('note')->nullable();
            $table->foreignId('created_by')->constrained('users');
            $table->foreignId('issued_by')->nullable()->constrained('users');
            $table->timestamps();
            $table->index(['status', 'due_on']);
        });

        Schema::create('bank_statements', function (Blueprint $table) {
            $table->id();
            $table->string('bank', 60);
            $table->string('account', 30);
            $table->date('period_from');
            $table->date('period_to');
            $table->string('file_name')->nullable();
            $table->unsignedInteger('lines')->default(0);
            $table->decimal('total', 16, 2)->default(0);
            $table->foreignId('imported_by')->constrained('users');
            $table->timestamps();
        });

        Schema::create('bank_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bank_statement_id')->constrained()->cascadeOnDelete();
            $table->string('bank', 60);
            $table->string('account', 30);
            $table->date('value_date');
            $table->string('reference', 100)->nullable();
            $table->string('narration')->nullable();
            $table->decimal('amount', 16, 2);
            $table->string('status', 20)->default('unmatched');
            $table->string('excluded_reason')->nullable();
            $table->foreignId('matched_by')->nullable()->constrained('users');
            $table->timestamp('matched_at')->nullable();
            $table->string('line_key', 64)->unique(); // guards against importing a line twice
            $table->timestamps();
            $table->index(['status', 'value_date']);
            $table->index(['bank', 'reference']);
        });

        Schema::create('tax_collections', function (Blueprint $table) {
            $table->id();
            $table->string('receipt_number', 60)->unique();
            $table->date('paid_on');
            $table->string('payer_name');
            $table->string('tin', 30)->nullable();
            $table->foreignId('taxpayer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('tax_head_id')->constrained();
            $table->foreignId('revenue_centre_id')->constrained();
            $table->string('mda', 120)->nullable();  // the MDA a non-tax revenue was collected for
            $table->string('bank', 60);
            $table->string('payment_reference', 100)->nullable();
            $table->decimal('amount', 16, 2);
            $table->foreignId('assessment_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('bank_line_id')->nullable()->constrained()->nullOnDelete();
            $table->string('source', 20)->default('import');
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();
            $table->index(['paid_on', 'tax_head_id']);
            $table->index(['bank', 'payment_reference']);
        });

        Schema::create('tcc_applications', function (Blueprint $table) {
            $table->id();
            $table->string('number', 60)->unique();
            $table->foreignId('taxpayer_id')->constrained()->cascadeOnDelete();
            $table->date('received_on');
            $table->string('purpose')->nullable();   // contract, travel, loan…
            $table->foreignId('revenue_centre_id')->constrained();
            $table->string('status', 20)->default('received');
            $table->json('checks')->nullable();
            $table->text('query_note')->nullable();
            $table->string('tcc_number', 60)->nullable()->unique();
            $table->date('issued_on')->nullable();
            $table->date('expires_on')->nullable();
            $table->string('verify_code', 20)->nullable()->unique();
            $table->text('refusal_reason')->nullable();
            $table->foreignId('created_by')->constrained('users');
            $table->foreignId('recommended_by')->nullable()->constrained('users');
            $table->timestamp('recommended_at')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users');
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
            $table->index('status');
        });

        Schema::create('tcc_years', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tcc_application_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('year');
            $table->decimal('income', 16, 2)->default(0);
            $table->decimal('tax_assessed', 16, 2)->default(0);
            $table->decimal('tax_paid', 16, 2)->default(0);
            $table->string('receipts')->nullable();
            $table->timestamps();
            $table->unique(['tcc_application_id', 'year']);
        });

        Schema::create('objections', function (Blueprint $table) {
            $table->id();
            $table->string('number', 60)->unique();
            $table->foreignId('assessment_id')->constrained()->cascadeOnDelete();
            $table->date('received_on');
            $table->text('grounds');
            $table->decimal('amount_disputed', 16, 2)->nullable();
            $table->boolean('late')->default(false);
            $table->string('status', 20)->default('received');
            $table->text('decision')->nullable();
            $table->date('decided_on')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users');
            $table->foreignId('revised_assessment_id')->nullable()->constrained('assessments')->nullOnDelete();
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();
            $table->index('status');
        });

        Schema::create('refunds', function (Blueprint $table) {
            $table->id();
            $table->string('number', 60)->unique();
            $table->foreignId('taxpayer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tax_head_id')->constrained();
            $table->foreignId('revenue_centre_id')->constrained();
            $table->date('received_on');
            $table->decimal('amount_claimed', 16, 2);
            $table->text('grounds');
            $table->string('status', 20)->default('received');
            $table->decimal('amount_approved', 16, 2)->nullable();
            $table->text('review_note')->nullable();
            $table->foreignId('recommended_by')->nullable()->constrained('users');
            $table->timestamp('recommended_at')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users');
            $table->timestamp('decided_at')->nullable();
            $table->text('decision_note')->nullable();
            $table->date('paid_on')->nullable();
            $table->string('payment_reference', 100)->nullable();
            $table->foreignId('paid_recorded_by')->nullable()->constrained('users');
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();
            $table->index('status');
        });
    }

    public function down(): void
    {
        foreach (['refunds', 'objections', 'tcc_years', 'tcc_applications', 'tax_collections', 'bank_lines', 'bank_statements', 'assessments', 'taxpayers'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
