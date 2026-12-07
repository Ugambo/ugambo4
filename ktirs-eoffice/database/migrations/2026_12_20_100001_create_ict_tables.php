<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ICT & Database Management: the asset register (every computer, printer, UPS, router… with
 * its tag, where it is, who holds it, and the history of each move, repair and disposal), the
 * help desk (requests from any member of staff, assigned to a technician, with a trail of
 * comments, deadlines by priority and the requester's rating) and the register of software
 * licences, subscriptions and support contracts with their renewals.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ict_assets', function (Blueprint $table) {
            $table->id();
            $table->string('tag', 60)->unique();
            $table->string('category', 20);
            $table->string('make', 100);
            $table->string('model', 100)->nullable();
            $table->string('serial_number', 100)->nullable()->index();
            $table->string('description')->nullable();
            $table->date('acquired_on')->nullable();
            $table->decimal('cost', 15, 2)->nullable();
            $table->string('supplier')->nullable();
            $table->string('purchase_ref', 100)->nullable(); // LPO, voucher or stores receipt number
            $table->date('warranty_until')->nullable();
            $table->string('status', 20)->default('in_store');
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('directorate_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
            $table->string('location')->nullable(); // room or office
            $table->date('disposed_on')->nullable();
            $table->string('disposal_method', 20)->nullable();
            $table->text('disposal_note')->nullable();
            $table->foreignId('disposed_by')->nullable()->constrained('users');
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();
            $table->index(['status', 'category']);
        });

        Schema::create('ict_asset_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ict_asset_id')->constrained()->cascadeOnDelete();
            $table->string('action', 20);
            $table->foreignId('from_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('to_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('directorate_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
            $table->string('location')->nullable();
            $table->text('note')->nullable();
            $table->foreignId('user_id')->constrained('users');
            $table->timestamps();
        });

        Schema::create('ict_tickets', function (Blueprint $table) {
            $table->id();
            $table->string('number', 60)->unique();
            $table->foreignId('requester_id')->constrained('users');
            $table->foreignId('directorate_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
            $table->string('category', 20);
            $table->string('priority', 20);
            $table->string('subject');
            $table->text('details');
            $table->foreignId('ict_asset_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 20)->default('open');
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->date('due_on');
            $table->text('resolution')->nullable();
            $table->dateTime('resolved_at')->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users');
            $table->dateTime('closed_at')->nullable();
            $table->boolean('auto_closed')->default(false);
            $table->unsignedTinyInteger('rating')->nullable(); // 1–5, given by the requester when closing
            $table->text('feedback')->nullable();
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();
            $table->index(['status', 'due_on']);
        });

        Schema::create('ict_ticket_comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ict_ticket_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users');
            $table->string('kind', 20)->default('comment'); // comment, status, assigned
            $table->boolean('internal')->default(false);    // seen by ICT staff only
            $table->text('body');
            $table->timestamps();
        });

        Schema::create('ict_licences', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('kind', 20);
            $table->string('vendor')->nullable();
            $table->string('reference', 100)->nullable(); // contract, order or account number; never the key itself
            $table->unsignedInteger('seats')->nullable();
            $table->date('starts_on')->nullable();
            $table->date('expires_on');
            $table->decimal('cost', 15, 2)->nullable();
            $table->foreignId('responsible_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true); // false: no longer renewed
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();
        });

        Schema::create('ict_licence_renewals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ict_licence_id')->constrained()->cascadeOnDelete();
            $table->date('previous_expiry');
            $table->date('starts_on');
            $table->date('expires_on');
            $table->decimal('cost', 15, 2)->nullable();
            $table->string('reference', 100)->nullable();
            $table->text('note')->nullable();
            $table->foreignId('user_id')->constrained('users');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ict_licence_renewals');
        Schema::dropIfExists('ict_licences');
        Schema::dropIfExists('ict_ticket_comments');
        Schema::dropIfExists('ict_tickets');
        Schema::dropIfExists('ict_asset_movements');
        Schema::dropIfExists('ict_assets');
    }
};
