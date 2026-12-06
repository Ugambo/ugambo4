<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Letters to and from outside bodies: the other party and their reference/date
        Schema::table('documents', function (Blueprint $table) {
            $table->string('external_party', 200)->nullable()->index();   // sender (incoming) or addressee organisation (outgoing)
            $table->string('external_reference', 100)->nullable();       // the sender's own reference
            $table->date('external_date')->nullable();                   // date written on the letter
            $table->timestamp('received_at')->nullable();                // when Registry received it
            $table->string('received_via', 20)->nullable();              // hand, post, courier, email
        });

        // Outgoing dispatch register: e-Office letters sent for dispatch, and letters produced elsewhere
        Schema::create('dispatches', function (Blueprint $table) {
            $table->id();
            $table->string('dispatch_number', 80)->unique();
            $table->foreignId('document_id')->nullable()->constrained()->nullOnDelete();
            $table->string('reference', 100);                 // reference on the letter
            $table->string('subject');
            $table->date('letter_date')->nullable();
            $table->string('addressee_name', 150)->nullable();
            $table->string('addressee_organisation', 200)->nullable();
            $table->string('addressee_address', 500)->nullable();
            $table->string('addressee_email', 150)->nullable();
            $table->foreignId('directorate_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('requested_by')->nullable()->constrained('users');
            $table->string('status', 20)->default('pending')->index(); // pending, dispatched, delivered, returned
            $table->string('method', 20)->nullable();                  // hand, courier, post, email
            $table->timestamp('dispatched_at')->nullable();
            $table->foreignId('dispatched_by')->nullable()->constrained('users');
            $table->string('courier_name', 120)->nullable();
            $table->string('tracking_number', 120)->nullable();
            $table->boolean('emailed_by_system')->default(false);
            $table->string('received_by_name', 150)->nullable();       // who signed for it
            $table->timestamp('delivered_at')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dispatches');
        Schema::table('documents', function (Blueprint $table) {
            $table->dropIndex(['external_party']);
            $table->dropColumn(['external_party', 'external_reference', 'external_date', 'received_at', 'received_via']);
        });
    }
};
