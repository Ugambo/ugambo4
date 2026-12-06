<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('signature_updated_at')->nullable()->after('signature_path');
            $table->timestamp('pin_set_at')->nullable()->after('signing_pin');
        });

        // One row per act of signing. The signature image is copied at signing
        // time so later changes to a user's signature never alter old documents.
        Schema::create('signatures', function (Blueprint $table) {
            $table->id();
            $table->foreignId('document_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('movement_id')->nullable()->constrained('document_movements')->nullOnDelete();
            $table->string('kind', 20); // author | approval
            $table->boolean('is_final')->default(false);
            $table->boolean('with_stamp')->default(false);
            $table->string('signer_name');
            $table->string('signer_designation')->nullable();
            $table->string('image_path');
            $table->string('verified_by', 10); // pin | password
            $table->timestamp('signed_at');
            $table->string('ip', 45)->nullable();
            $table->timestamps();
            $table->index(['document_id', 'signed_at']);
        });

        // Every signature produces a new signed PDF version with its own code.
        Schema::create('document_pdfs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('document_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('version');
            $table->foreignId('signature_id')->nullable()->constrained()->nullOnDelete();
            $table->string('verification_code', 20)->unique();
            $table->string('path');
            $table->char('sha256', 64)->index();
            $table->unsignedInteger('size');
            $table->timestamp('created_at');
            $table->unique(['document_id', 'version']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_pdfs');
        Schema::dropIfExists('signatures');
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['signature_updated_at', 'pin_set_at']);
        });
    }
};
