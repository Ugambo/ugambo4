<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Taxpayer Service: the service desk (enquiries, complaints and requests from taxpayers, with
 * the notes on each and who it is assigned or referred to), TIN registration requests (a new
 * taxpayer is added to the register when the TIN is issued) and taxpayer education events.
 * An office of null means the Taxpayer Service desk at headquarters.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_cases', function (Blueprint $table) {
            $table->id();
            $table->string('number', 60)->unique();
            $table->dateTime('received_at');
            $table->string('channel', 20);
            $table->string('category', 20);
            $table->boolean('urgent')->default(false);
            $table->foreignId('taxpayer_id')->nullable()->constrained()->nullOnDelete();
            $table->string('tin', 30)->nullable();
            $table->string('contact_name');
            $table->string('contact_phone', 30)->nullable();
            $table->string('contact_email')->nullable();
            $table->foreignId('revenue_centre_id')->nullable()->constrained()->nullOnDelete();
            $table->string('subject');
            $table->text('details');
            $table->string('status', 20)->default('open');
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->date('due_on');
            $table->text('resolution')->nullable();
            $table->dateTime('resolved_at')->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users');
            $table->dateTime('closed_at')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users');
            $table->unsignedTinyInteger('satisfaction')->nullable(); // 1–5, asked when the case is closed
            $table->text('feedback')->nullable();
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();
            $table->index(['status', 'due_on']);
            $table->index('received_at');
        });

        Schema::create('service_case_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_case_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained();
            $table->string('kind', 20); // note, reply (what the taxpayer was told), assigned, status
            $table->text('body');
            $table->timestamps();
        });

        Schema::create('tin_registrations', function (Blueprint $table) {
            $table->id();
            $table->string('number', 60)->unique();
            $table->date('received_on');
            $table->string('type', 20);
            $table->string('name');
            $table->string('rc_number', 30)->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('email')->nullable();
            $table->string('address')->nullable();
            $table->string('business_nature')->nullable();
            $table->string('contact_person')->nullable();
            $table->foreignId('revenue_centre_id')->nullable()->constrained()->nullOnDelete(); // where it was received
            $table->foreignId('tax_office_id')->constrained('revenue_centres'); // the office that will keep the taxpayer
            $table->json('checks')->nullable();
            $table->string('status', 20)->default('received');
            $table->text('query_note')->nullable();
            $table->date('submitted_on')->nullable();
            $table->string('tin', 30)->nullable();
            $table->date('issued_on')->nullable();
            $table->foreignId('taxpayer_id')->nullable()->constrained()->nullOnDelete();
            $table->text('rejection_reason')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users');
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();
            $table->index(['status', 'received_on']);
        });

        Schema::create('outreach_events', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('kind', 20);
            $table->date('held_on');
            $table->string('place');
            $table->string('audience')->nullable();
            $table->unsignedInteger('attendance')->nullable();
            $table->foreignId('revenue_centre_id')->nullable()->constrained()->nullOnDelete();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();
            $table->index('held_on');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('outreach_events');
        Schema::dropIfExists('tin_registrations');
        Schema::dropIfExists('service_case_notes');
        Schema::dropIfExists('service_cases');
    }
};
