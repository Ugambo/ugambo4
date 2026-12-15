<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 20: Public Relations (requests to the unit, press releases with approval, publicity campaigns, the
 * publication calendar, media coverage) and Security (the gate log, gate passes for property leaving the
 * premises, incident reports, the keys register).
 */
return new class extends Migration
{
    public function up(): void
    {
        // The history of a PR or Security record
        Schema::create('unit_events', function (Blueprint $table) {
            $table->id();
            $table->morphs('subject');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind', 20)->default('status');   // status, comment
            $table->text('body');
            $table->timestamp('created_at')->nullable();
        });

        // ---------------------------------------------------------------- Public Relations

        Schema::create('pr_campaigns', function (Blueprint $table) {
            $table->id();
            $table->string('number', 60)->unique();
            $table->string('title');
            $table->text('objective');
            $table->string('audience', 300)->nullable();
            $table->json('channels')->nullable();
            $table->date('starts_on');
            $table->date('ends_on');
            $table->decimal('budget', 14, 2)->nullable();
            $table->string('status', 20)->default('draft')->index();
            $table->foreignId('created_by')->constrained('users');
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->text('decision_note')->nullable();
            $table->text('report')->nullable();
            $table->string('reach', 300)->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('press_releases', function (Blueprint $table) {
            $table->id();
            $table->string('number', 60)->unique();
            $table->string('title');
            $table->longText('body');
            $table->string('status', 20)->default('draft')->index();
            $table->timestamp('embargo_until')->nullable();
            $table->foreignId('campaign_id')->nullable()->constrained('pr_campaigns')->nullOnDelete();
            $table->foreignId('drafted_by')->constrained('users');
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('approver_id')->nullable()->constrained('users')->nullOnDelete();   // who it is waiting for / who decided
            $table->timestamp('decided_at')->nullable();
            $table->text('decision_note')->nullable();
            $table->foreignId('signed_by')->nullable()->constrained('users')->nullOnDelete();     // the head of PR at issue
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('issued_at')->nullable();
            $table->json('outlets')->nullable();
            $table->timestamp('withdrawn_at')->nullable();
            $table->text('withdraw_note')->nullable();
            $table->timestamps();
        });

        Schema::create('pr_requests', function (Blueprint $table) {
            $table->id();
            $table->string('number', 60)->unique();
            $table->string('kind', 30);
            $table->string('subject');
            $table->text('details');
            $table->date('needed_by')->nullable();
            $table->foreignId('directorate_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('requested_by')->constrained('users');
            $table->string('status', 20)->default('new')->index();
            $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('response')->nullable();
            $table->foreignId('press_release_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('campaign_id')->nullable()->constrained('pr_campaigns')->nullOnDelete();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('pr_calendar_items', function (Blueprint $table) {
            $table->id();
            $table->date('happens_on')->index();
            $table->string('time', 5)->nullable();
            $table->string('channel', 30);
            $table->string('title');
            $table->string('outlet', 200)->nullable();
            $table->text('details')->nullable();
            $table->foreignId('campaign_id')->nullable()->constrained('pr_campaigns')->nullOnDelete();
            $table->foreignId('press_release_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 20)->default('planned')->index();   // planned, done, cancelled
            $table->string('outcome', 500)->nullable();
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();
        });

        Schema::create('media_coverage', function (Blueprint $table) {
            $table->id();
            $table->date('published_on')->index();
            $table->string('outlet', 200);
            $table->string('medium', 30);
            $table->string('headline');
            $table->string('url', 500)->nullable();
            $table->text('summary')->nullable();
            $table->string('tone', 20)->index();
            $table->foreignId('press_release_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('campaign_id')->nullable()->constrained('pr_campaigns')->nullOnDelete();
            $table->string('response_status', 20)->nullable()->index();   // null, needed, done
            $table->text('response_note')->nullable();
            $table->foreignId('responded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('responded_at')->nullable();
            $table->foreignId('recorded_by')->constrained('users');
            $table->timestamps();
        });

        // ---------------------------------------------------------------- Security

        Schema::create('gate_passes', function (Blueprint $table) {
            $table->id();
            $table->string('number', 60)->unique();
            $table->foreignId('requested_by')->constrained('users');
            $table->foreignId('directorate_id')->nullable()->constrained()->nullOnDelete();
            $table->string('carrier_name', 150)->nullable();
            $table->text('items');
            $table->string('reason', 30);
            $table->string('destination', 200)->nullable();
            $table->boolean('returnable')->default(false);
            $table->date('expected_return_on')->nullable();
            $table->string('status', 20)->default('requested')->index();
            $table->foreignId('approver_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->text('decision_note')->nullable();
            $table->timestamp('out_at')->nullable();
            $table->foreignId('out_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('returned_at')->nullable();
            $table->foreignId('returned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('return_note', 500)->nullable();
            $table->timestamps();
        });

        Schema::create('gate_entries', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 20)->index();
            $table->string('gate', 60);
            $table->string('name', 150);
            $table->string('organisation', 200)->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('plate_number', 20)->nullable()->index();
            $table->foreignId('host_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('purpose', 300)->nullable();
            $table->string('items', 500)->nullable();
            $table->string('tag_no', 20)->nullable();
            $table->foreignId('gate_pass_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('in_at')->index();
            $table->timestamp('out_at')->nullable()->index();
            $table->foreignId('logged_by')->constrained('users');
            $table->foreignId('logged_out_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('note', 500)->nullable();
            $table->timestamps();
        });

        Schema::create('security_incidents', function (Blueprint $table) {
            $table->id();
            $table->string('number', 60)->unique();
            $table->string('kind', 30)->index();
            $table->string('severity', 20)->index();
            $table->timestamp('occurred_at');
            $table->string('location', 200);
            $table->text('description');
            $table->text('persons_involved')->nullable();
            $table->text('property_involved')->nullable();
            $table->foreignId('reported_by')->constrained('users');
            $table->string('status', 20)->default('reported')->index();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('police_informed')->default(false);
            $table->string('police_station', 150)->nullable();
            $table->string('police_reference', 100)->nullable();
            $table->text('findings')->nullable();
            $table->text('action_taken')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('security_keys', function (Blueprint $table) {
            $table->id();
            $table->string('tag', 30)->unique();
            $table->string('label', 150);
            $table->string('location', 200)->nullable();
            $table->unsignedSmallInteger('copies')->default(1);
            $table->string('spare_held_by', 150)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamp('lost_at')->nullable();
            $table->string('notes', 500)->nullable();
            $table->timestamps();
        });

        Schema::create('key_issues', function (Blueprint $table) {
            $table->id();
            $table->foreignId('security_key_id')->constrained()->cascadeOnDelete();
            $table->foreignId('issued_to')->constrained('users');
            $table->foreignId('issued_by')->constrained('users');
            $table->timestamp('issued_at');
            $table->timestamp('due_back_at')->nullable();
            $table->timestamp('returned_at')->nullable()->index();
            $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('note', 300)->nullable();
            $table->boolean('lost')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['key_issues', 'security_keys', 'security_incidents', 'gate_entries', 'gate_passes', 'media_coverage', 'pr_calendar_items', 'pr_requests', 'press_releases', 'pr_campaigns', 'unit_events'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
