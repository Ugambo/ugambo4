<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 28: the history of a document's versions; the maintenance log of fixed assets and ICT equipment; and, for
 * Planning, Research & Statistics, key performance indicators with their readings, research projects and revenue
 * forecasts.
 */
return new class extends Migration
{
    public function up(): void
    {
        // ------------------------------------------------------------ document versions
        Schema::create('document_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('document_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('number');
            $table->string('stage', 20);                 // draft, sent, revised, restored
            $table->string('subject', 255);
            $table->longText('body')->nullable();
            $table->json('items')->nullable();
            $table->decimal('total_amount', 18, 2)->nullable();
            $table->json('attachment_names')->nullable();
            $table->string('note', 2000)->nullable();
            $table->char('fingerprint', 64);
            $table->foreignId('saved_by')->constrained('users');
            $table->timestamps();
            $table->unique(['document_id', 'number']);
        });

        // ------------------------------------------------------------ asset maintenance
        Schema::create('asset_maintenance', function (Blueprint $table) {
            $table->id();
            $table->morphs('maintainable');
            $table->string('kind', 20);                  // service, repair, inspection, other
            $table->date('done_on');
            $table->text('description');
            $table->decimal('cost', 15, 2)->nullable();
            $table->string('done_by', 200)->nullable();  // the firm or technician
            $table->date('next_due_on')->nullable();
            $table->foreignId('recorded_by')->constrained('users');
            $table->timestamps();
            $table->index('done_on');
        });
        foreach (['fixed_assets', 'ict_assets'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->unsignedSmallInteger('service_interval_months')->nullable();
                $table->date('next_service_on')->nullable()->index();
            });
        }

        // ------------------------------------------------------------ KPIs
        Schema::create('planning_kpis', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name', 200);
            $table->text('description')->nullable();
            $table->string('category', 30);
            $table->foreignId('directorate_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('reporter_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('measure', 20);               // percent, naira, number, days
            $table->decimal('baseline', 18, 2)->nullable();
            $table->decimal('target', 18, 2);
            $table->boolean('higher_is_better')->default(true);
            $table->string('frequency', 20);             // monthly, quarterly, yearly
            $table->date('starts_on');
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();
        });
        Schema::create('planning_kpi_readings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('planning_kpi_id')->constrained()->cascadeOnDelete();
            $table->string('period', 10);                // 2026-11, 2026-Q4, 2026
            $table->date('period_ends_on');
            $table->decimal('actual', 18, 2);
            $table->decimal('target', 18, 2);
            $table->string('note', 2000)->nullable();
            $table->foreignId('recorded_by')->constrained('users');
            $table->timestamps();
            $table->unique(['planning_kpi_id', 'period']);
        });

        // ------------------------------------------------------------ research
        Schema::create('research_projects', function (Blueprint $table) {
            $table->id();
            $table->string('number', 40)->unique();
            $table->string('title', 255);
            $table->string('kind', 30);
            $table->foreignId('directorate_id')->nullable()->constrained()->nullOnDelete(); // the unit that asked for it
            $table->text('objectives');
            $table->text('methodology')->nullable();
            $table->text('scope')->nullable();
            $table->foreignId('lead_id')->constrained('users');
            $table->json('team_ids')->nullable();
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->decimal('budget', 15, 2)->nullable();
            $table->string('status', 20);
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note', 2000)->nullable();
            $table->longText('findings')->nullable();
            $table->longText('recommendations')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('accepted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('accepted_at')->nullable();
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();
            $table->index('status');
        });
        Schema::create('research_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('research_project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind', 20);
            $table->text('body');
            $table->timestamps();
        });

        // ------------------------------------------------------------ forecasts
        Schema::create('revenue_forecasts', function (Blueprint $table) {
            $table->id();
            $table->string('number', 40)->unique();
            $table->unsignedSmallInteger('year');
            $table->string('title', 255);
            $table->string('method', 30);
            $table->text('assumptions');
            $table->string('status', 20);
            $table->foreignId('prepared_by')->constrained('users');
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note', 2000)->nullable();
            $table->timestamps();
            $table->index(['year', 'status']);
        });
        Schema::create('revenue_forecast_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('revenue_forecast_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tax_head_id')->nullable()->constrained()->nullOnDelete();
            $table->string('label', 150);
            $table->decimal('base_amount', 18, 2)->nullable();   // last year's collections
            $table->decimal('low', 18, 2);
            $table->decimal('expected', 18, 2);
            $table->decimal('high', 18, 2);
            $table->string('note', 500)->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
        });
        Schema::create('revenue_forecast_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('revenue_forecast_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind', 20);
            $table->text('body');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('revenue_forecast_events');
        Schema::dropIfExists('revenue_forecast_lines');
        Schema::dropIfExists('revenue_forecasts');
        Schema::dropIfExists('research_events');
        Schema::dropIfExists('research_projects');
        Schema::dropIfExists('planning_kpi_readings');
        Schema::dropIfExists('planning_kpis');
        foreach (['fixed_assets', 'ict_assets'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropIndex(['next_service_on']);
                $table->dropColumn(['service_interval_months', 'next_service_on']);
            });
        }
        Schema::dropIfExists('asset_maintenance');
        Schema::dropIfExists('document_versions');
    }
};
