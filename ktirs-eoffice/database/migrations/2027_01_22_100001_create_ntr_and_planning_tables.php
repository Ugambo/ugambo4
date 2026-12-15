<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 21: Non-Tax Revenue (the register of MDAs that collect fees for the State, their monthly returns, and the
 * letters, visits and reminders that follow them up) and Planning, Research & Statistics (the annual plan of the
 * Service with each unit's activities and quarterly progress, and the log of requests for data).
 */
return new class extends Migration
{
    public function up(): void
    {
        // ---------------------------------------------------------------- Non-Tax Revenue

        Schema::create('ntr_mdas', function (Blueprint $table) {
            $table->id();
            $table->string('name', 200);
            $table->string('abbreviation', 20)->nullable();
            $table->string('kind', 30)->default('ministry');
            $table->string('parent', 200)->nullable();          // the ministry an agency is under
            $table->text('revenue_items')->nullable();          // the fees, charges and other revenue it collects
            $table->string('address', 300)->nullable();
            $table->string('contact_name', 150)->nullable();
            $table->string('contact_title', 150)->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('email', 150)->nullable();
            $table->string('frequency', 20)->default('monthly'); // monthly, quarterly
            $table->date('returns_from');                        // the first period a return is expected for
            $table->foreignId('desk_officer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();
            $table->unique('name');
        });

        Schema::create('ntr_returns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ntr_mda_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('month');
            $table->date('received_on');
            $table->decimal('collected', 16, 2);
            $table->decimal('remitted', 16, 2);
            $table->string('receipt_details', 300)->nullable();  // treasury or bank receipt numbers
            $table->string('status', 20)->default('received')->index();
            $table->text('query_note')->nullable();
            $table->foreignId('recorded_by')->constrained('users');
            $table->foreignId('checked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('checked_at')->nullable();
            $table->timestamps();
            $table->unique(['ntr_mda_id', 'year', 'month']);
        });

        Schema::create('ntr_follow_ups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ntr_mda_id')->constrained()->cascadeOnDelete();
            $table->string('number', 60)->nullable()->unique();  // reminder letters only
            $table->string('kind', 20);
            $table->date('happened_on');
            $table->string('subject');
            $table->text('note')->nullable();
            $table->json('periods')->nullable();                  // the returns a reminder letter asks for, as Y-m
            $table->foreignId('document_id')->nullable()->constrained()->nullOnDelete();
            $table->date('follow_up_on')->nullable();
            $table->timestamp('done_at')->nullable();
            $table->string('done_note', 300)->nullable();
            $table->foreignId('user_id')->constrained();
            $table->timestamps();
        });

        // ---------------------------------------------------------------- Planning, Research & Statistics

        Schema::create('annual_plans', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('year')->unique();
            $table->string('title');
            $table->text('summary')->nullable();
            $table->string('status', 20)->default('draft');
            $table->foreignId('prepared_by')->constrained('users');
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->text('decision_note')->nullable();
            $table->timestamps();
        });

        Schema::create('plan_activities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('annual_plan_id')->constrained()->cascadeOnDelete();
            $table->foreignId('directorate_id')->constrained();
            $table->string('objective');
            $table->string('title');
            $table->string('indicator')->nullable();
            $table->string('target')->nullable();
            $table->unsignedTinyInteger('starts_quarter')->default(1);
            $table->unsignedTinyInteger('ends_quarter')->default(4);
            $table->decimal('budget', 16, 2)->nullable();
            $table->string('status', 20)->default('not_started')->index();
            $table->unsignedTinyInteger('progress')->default(0);
            $table->timestamp('last_update_at')->nullable();
            $table->timestamps();
        });

        Schema::create('plan_updates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plan_activity_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('quarter');
            $table->unsignedTinyInteger('progress');
            $table->string('status', 20);
            $table->text('note');
            $table->foreignId('user_id')->constrained();
            $table->timestamps();
        });

        Schema::create('data_requests', function (Blueprint $table) {
            $table->id();
            $table->string('number', 60)->unique();
            $table->string('source', 10)->default('internal');   // internal, external
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('directorate_id')->nullable()->constrained()->nullOnDelete();
            $table->string('requester_name', 150)->nullable();    // external requests
            $table->string('organisation', 200)->nullable();
            $table->string('contact', 150)->nullable();
            $table->string('subject');
            $table->text('details');
            $table->string('purpose', 300)->nullable();
            $table->date('needed_by')->nullable();
            $table->string('status', 20)->default('new')->index();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approver_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->text('response')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->foreignId('logged_by')->constrained('users');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['data_requests', 'plan_updates', 'plan_activities', 'annual_plans', 'ntr_follow_ups', 'ntr_returns', 'ntr_mdas'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
