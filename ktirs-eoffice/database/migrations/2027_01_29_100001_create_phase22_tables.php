<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 22: approval before ICT equipment is disposed of, Revenue Accounting's payments into the
 * State account with the monthly remittance schedule, and text-message (SMS) alerts.
 */
return new class extends Migration
{
    public function up(): void
    {
        // ICT: a disposal is proposed, approved (by the EC, or as set), then carried out
        Schema::table('ict_assets', function (Blueprint $table) {
            $table->foreignId('disposal_requested_by')->nullable()->after('disposed_by')->constrained('users')->nullOnDelete();
            $table->timestamp('disposal_requested_at')->nullable()->after('disposal_requested_by');
            $table->string('disposal_proposed_method', 20)->nullable()->after('disposal_requested_at');
            $table->text('disposal_reason')->nullable()->after('disposal_proposed_method');
            $table->foreignId('disposal_approved_by')->nullable()->after('disposal_reason')->constrained('users')->nullOnDelete();
            $table->timestamp('disposal_approved_at')->nullable()->after('disposal_approved_by');
            $table->text('disposal_approval_note')->nullable()->after('disposal_approved_at');
        });

        // Revenue Accounting: each payment into the State account
        Schema::create('state_remittances', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 60)->unique();
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('month');
            $table->date('paid_on');
            $table->string('bank', 100);
            $table->string('account', 150)->nullable();
            $table->string('transaction_reference', 100);
            $table->decimal('amount', 16, 2);
            $table->foreignId('tax_head_id')->nullable()->constrained()->nullOnDelete();
            $table->string('source', 150)->nullable();
            $table->text('note')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['year', 'month']);
        });

        // The month's schedule of collections against remittances, certified and sent to the Accountant-General
        Schema::create('remittance_schedules', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 60)->unique();
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('month');
            $table->string('status', 20)->default('draft')->index();
            $table->decimal('collected', 16, 2)->default(0);
            $table->decimal('remitted', 16, 2)->default(0);
            $table->text('remarks')->nullable();
            $table->foreignId('prepared_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('certified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('certified_at')->nullable();
            $table->date('sent_on')->nullable();
            $table->foreignId('sent_by')->nullable()->constrained('users')->nullOnDelete();
            $table->date('acknowledged_on')->nullable();
            $table->string('acknowledgment_reference', 100)->nullable();
            $table->foreignId('acknowledged_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['year', 'month']);
        });

        // Text messages: who has asked for them, and what was sent
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('sms_alerts')->default(false)->after('email_notifications');
        });

        Schema::create('sms_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('to', 30);
            $table->string('body', 480);
            $table->string('driver', 20);
            $table->string('status', 20)->index();
            $table->string('error', 255)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sms_messages');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('sms_alerts'));
        Schema::dropIfExists('remittance_schedules');
        Schema::dropIfExists('state_remittances');
        Schema::table('ict_assets', function (Blueprint $table) {
            $table->dropConstrainedForeignId('disposal_requested_by');
            $table->dropConstrainedForeignId('disposal_approved_by');
            $table->dropColumn(['disposal_requested_at', 'disposal_proposed_method', 'disposal_reason', 'disposal_approved_at', 'disposal_approval_note']);
        });
    }
};
