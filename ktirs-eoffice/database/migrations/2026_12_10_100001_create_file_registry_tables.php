<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('files', function (Blueprint $table) {
            $table->id();
            $table->string('file_number', 80)->unique();
            $table->string('title', 250)->index();
            $table->text('description')->nullable();
            $table->string('category', 20)->index();
            $table->string('classification', 20)->default('open')->index();
            $table->string('status', 20)->default('open')->index();
            $table->foreignId('directorate_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('custodian_id')->constrained('users');
            // Who has the file now; null = with the custodian
            $table->foreignId('holder_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('held_since')->nullable();
            $table->date('due_back_on')->nullable()->index();
            $table->string('location', 150)->nullable();
            $table->foreignId('staff_record_id')->nullable()->constrained()->nullOnDelete();
            $table->json('tags')->nullable();
            $table->date('opened_on')->nullable();
            $table->date('closed_on')->nullable();
            $table->unsignedInteger('last_folio')->default(0);
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();
            $table->softDeletes();
        });

        // One entry per folio: a document filed from the e-Office or a paper uploaded into the file
        Schema::create('file_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('file_id')->constrained();
            $table->unsignedInteger('folio');
            $table->foreignId('document_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title', 250);
            $table->string('reference', 120)->nullable()->index();
            $table->date('item_date')->nullable();
            $table->json('tags')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('added_by')->constrained('users');
            $table->foreignId('removed_by')->nullable()->constrained('users');
            $table->string('removal_reason', 500)->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['file_id', 'folio']);
        });

        Schema::create('file_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('file_id')->constrained();
            $table->foreignId('requested_by')->constrained('users');
            $table->text('reason');
            $table->date('needed_until');
            $table->string('status', 20)->default('pending')->index();
            $table->foreignId('decided_by')->nullable()->constrained('users');
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note', 1000)->nullable();
            $table->timestamp('returned_at')->nullable();
            $table->timestamps();
        });

        Schema::create('file_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('file_id')->constrained();
            $table->string('action', 30);
            $table->foreignId('from_user_id')->nullable()->constrained('users');
            $table->foreignId('to_user_id')->nullable()->constrained('users');
            $table->foreignId('file_request_id')->nullable()->constrained()->nullOnDelete();
            $table->text('note')->nullable();
            $table->foreignId('by_user_id')->constrained('users');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('file_movements');
        Schema::dropIfExists('file_requests');
        Schema::dropIfExists('file_items');
        Schema::dropIfExists('files');
    }
};
