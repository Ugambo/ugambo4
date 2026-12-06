<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('circulars', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 80)->nullable()->unique();
            $table->string('title', 250);
            $table->longText('body')->nullable();
            $table->string('audience', 20)->default('all');          // all | directorates | users
            $table->json('directorate_ids')->nullable();
            $table->json('user_ids')->nullable();
            $table->boolean('requires_ack')->default(false);
            $table->string('status', 20)->default('draft')->index(); // draft | published | withdrawn
            $table->foreignId('issued_by')->constrained('users');     // who signs and publishes it
            $table->foreignId('created_by')->constrained('users');    // who wrote it (may be their P.A.)
            $table->foreignId('directorate_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('file_id')->nullable()->constrained('files')->nullOnDelete();
            $table->timestamp('published_at')->nullable()->index();
            $table->date('expires_on')->nullable();
            $table->timestamp('withdrawn_at')->nullable();
            $table->foreignId('withdrawn_by')->nullable()->constrained('users');
            $table->string('withdrawal_reason', 500)->nullable();
            $table->string('pdf_path')->nullable();
            $table->char('pdf_sha256', 64)->nullable();
            $table->string('verification_code', 20)->nullable()->unique();
            $table->unsignedInteger('recipients_count')->default(0);
            $table->timestamps();
        });

        Schema::create('circular_reads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('circular_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('read_at')->nullable();
            $table->timestamp('acknowledged_at')->nullable();
            $table->timestamp('reminded_at')->nullable();
            $table->unique(['circular_id', 'user_id']);
            $table->index(['user_id', 'read_at']);
        });

        Schema::table('file_items', function (Blueprint $table) {
            $table->foreignId('circular_id')->nullable()->after('document_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('file_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('circular_id');
        });
        Schema::dropIfExists('circular_reads');
        Schema::dropIfExists('circulars');
    }
};
