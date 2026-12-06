<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One table for every routed directorate activity: memo, letter, report, voucher, store requisition…
        Schema::create('documents', function (Blueprint $table) {
            $table->id();
            $table->string('type', 30)->index();
            $table->string('reference', 80)->nullable()->unique(); // assigned when first sent
            $table->string('subject');
            $table->longText('body')->nullable();                  // sanitised HTML
            $table->string('urgency', 20)->default('normal');
            $table->boolean('is_confidential')->default(false);
            $table->string('status', 20)->default('draft')->index();

            // Originating unit: every activity belongs to a directorate (and department)
            $table->foreignId('directorate_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('department_id')->nullable()->constrained()->nullOnDelete();

            $table->foreignId('created_by')->constrained('users');          // author (the principal)
            $table->foreignId('composed_by')->nullable()->constrained('users'); // delegate who typed it, if any
            $table->foreignId('addressed_to_id')->nullable()->constrained('users');
            $table->json('through_ids')->nullable();                         // planned "through" chain
            $table->foreignId('current_holder_id')->nullable()->constrained('users');
            $table->timestamp('held_since')->nullable();                     // when the current holder received it

            $table->foreignId('related_document_id')->nullable()->constrained('documents')->nullOnDelete();
            $table->unsignedBigInteger('file_id')->nullable()->index();      // file registry (Phase 5)

            $table->decimal('total_amount', 15, 2)->nullable();              // vouchers
            $table->json('meta')->nullable();                                // type-specific fields

            $table->foreignId('final_approved_by')->nullable()->constrained('users');
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamp('locked_at')->nullable();                      // signing (Phase 3)
            $table->timestamps();
            $table->softDeletes();

            $table->index(['current_holder_id', 'status']);
            $table->index(['directorate_id', 'status']);
        });

        Schema::create('document_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('document_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('line_no');
            $table->string('item_code', 50)->nullable();
            $table->string('description');
            $table->string('unit', 30)->nullable();
            $table->decimal('quantity', 12, 2)->nullable();
            $table->decimal('unit_price', 15, 2)->nullable();
            $table->decimal('amount', 15, 2)->nullable();
            $table->timestamps();
        });

        Schema::create('document_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('document_id')->constrained()->cascadeOnDelete();
            $table->string('action', 40);
            $table->foreignId('from_user_id')->constrained('users');            // on whose authority
            $table->foreignId('acted_by_id')->nullable()->constrained('users'); // delegate who clicked, if not the same
            $table->foreignId('to_user_id')->nullable()->constrained('users');
            $table->text('minute')->nullable();
            $table->timestamp('read_at')->nullable();   // when the recipient first opened it
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['document_id', 'id']);
            $table->index(['to_user_id', 'read_at']);
        });

        Schema::create('document_recipients', function (Blueprint $table) {
            $table->id();
            $table->foreignId('document_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained();
            $table->foreignId('added_by')->nullable()->constrained('users');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
            $table->unique(['document_id', 'user_id']);
        });

        Schema::create('attachments', function (Blueprint $table) {
            $table->id();
            $table->morphs('attachable');
            $table->string('disk', 20)->default('local');
            $table->string('path');
            $table->string('original_name');
            $table->string('mime', 120);
            $table->unsignedBigInteger('size');
            $table->char('sha256', 64);
            $table->foreignId('uploaded_by')->constrained('users');
            $table->timestamps();
            $table->softDeletes();
        });

        // Running numbers for references, one row per directorate/type/year
        Schema::create('document_sequences', function (Blueprint $table) {
            $table->id();
            $table->string('scope', 120)->unique();
            $table->unsignedInteger('last_number')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_sequences');
        Schema::dropIfExists('attachments');
        Schema::dropIfExists('document_recipients');
        Schema::dropIfExists('document_movements');
        Schema::dropIfExists('document_items');
        Schema::dropIfExists('documents');
    }
};
