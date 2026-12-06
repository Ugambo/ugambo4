<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Monthly collection returns from the Area Revenue Offices and the revenue
 * departments at headquarters, against their targets. Amounts are reported
 * here; no money passes through the e-Office.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tax_heads', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name');
            $table->string('category', 20);
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('revenue_centres', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name');
            $table->foreignId('directorate_id')->constrained()->restrictOnDelete();
            $table->foreignId('department_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('revenue_targets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('revenue_centre_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tax_head_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('month');
            $table->decimal('amount', 16, 2)->default(0);
            $table->foreignId('set_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['revenue_centre_id', 'tax_head_id', 'year', 'month'], 'revenue_targets_unique');
            $table->index(['year', 'month']);
        });

        Schema::create('revenue_returns', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 60)->unique();
            $table->foreignId('revenue_centre_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('month');
            $table->string('status', 20)->default('draft')->index();
            $table->decimal('total_collected', 16, 2)->default(0);
            $table->decimal('total_banked', 16, 2)->default(0);
            $table->text('remarks')->nullable();
            $table->foreignId('prepared_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->foreignId('accepted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('accepted_at')->nullable();
            $table->text('query_note')->nullable();
            $table->timestamp('queried_at')->nullable();
            $table->timestamps();
            $table->unique(['revenue_centre_id', 'year', 'month']);
            $table->index(['year', 'month']);
        });

        Schema::create('revenue_return_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('revenue_return_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tax_head_id')->constrained()->restrictOnDelete();
            $table->decimal('collected', 16, 2)->default(0);
            $table->decimal('banked', 16, 2)->default(0);
            $table->unsignedInteger('receipts')->nullable();
            $table->string('note', 255)->nullable();
            $table->unique(['revenue_return_id', 'tax_head_id']);
        });

        Schema::create('revenue_return_steps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('revenue_return_id')->constrained()->cascadeOnDelete();
            $table->string('action', 20);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->text('note')->nullable();
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('revenue_return_steps');
        Schema::dropIfExists('revenue_return_lines');
        Schema::dropIfExists('revenue_returns');
        Schema::dropIfExists('revenue_targets');
        Schema::dropIfExists('revenue_centres');
        Schema::dropIfExists('tax_heads');
    }
};
