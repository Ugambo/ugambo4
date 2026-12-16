<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 31: the public landing page (as on the old KTIRS-DAS), its leadership profiles and
 * links to the Service's online portals, and broadcast notices to staff.
 */
return new class extends Migration
{
    public function up(): void
    {
        // The Governor, the Executive Chairman and one Executive Director per directorate. Entered by the
        // administrator; nothing shows on the landing page until it is published.
        Schema::create('leadership_profiles', function (Blueprint $table) {
            $table->id();
            $table->string('slot', 40)->unique(); // governor, chairman, ed-{executive_directorate_id}
            $table->foreignId('executive_directorate_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('full_name', 150)->nullable();
            $table->string('title', 150)->nullable();
            $table->text('short_profile')->nullable();
            $table->text('message')->nullable();
            $table->string('photo_path')->nullable();
            $table->boolean('is_published')->default(false);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // Official online services of the Service (taxpayer portals). Shown on the landing page.
        Schema::create('online_services', function (Blueprint $table) {
            $table->id();
            $table->string('key', 40)->nullable()->unique(); // used by the tax assistance answers
            $table->string('name', 120);
            $table->string('url', 255);
            $table->string('description', 400)->nullable();
            $table->string('icon', 30)->default('globe');
            $table->boolean('show_in_shortcuts')->default(false);
            $table->boolean('show_in_footer')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        // Notices sent by the administrator to all staff or a group (bell, email if the person wants it)
        Schema::create('broadcasts', function (Blueprint $table) {
            $table->id();
            $table->string('title', 150);
            $table->text('message');
            $table->string('audience', 30); // all, executive_directorate, directorate, rank
            $table->string('audience_value', 40)->nullable();
            $table->string('audience_label', 200);
            $table->unsignedInteger('recipients')->default(0);
            $table->foreignId('sent_by')->constrained('users');
            $table->timestamps();
        });

        // The portals linked from the old landing page
        $now = now();
        $services = [
            ['revenue', 'KTIRS Official Revenue Portal', 'https://revenue.katsinastate.gov.ng/', 'Taxpayer services, TIN-related services, payments, self-assessment and other revenue services.', 'building', true, true],
            ['itas_old', 'KTIRS ITAS Portal', 'https://ktbirs-itas.ktirs.com:2096/', 'KTIRS ITAS online revenue and tax administration portal.', 'squares', false, false],
            ['efiling', 'KTIRS Annual Return / E-Filing', 'https://efiling.irs.kt.gov.ng/', 'Personal Income Tax annual returns: create an account, complete your profile, file the return, upload documents and submit.', 'document', true, true],
            ['cmr', 'CMR Portal', 'https://cmr.irs.kt.gov.ng/', 'KTIRS CMR online service portal.', 'shield', false, false],
            ['vcentral', 'Katsina VCentral', 'https://katsinavcentral.com/', "Vehicle and road traffic services: vehicle registration, driver's licence, learner's permit and more.", 'truck', false, true],
            ['vself', 'VCentral Self Service', 'https://selfservice.katsinavcentral.com/', 'Self-service access for eligible Katsina vehicle and road traffic services.', 'user', false, false],
            ['itas', 'KTIRS ITAS', 'https://itas.irs.kt.gov.ng/', 'KTIRS online tax administration and taxpayer service portal.', 'cog', false, false],
            ['verify', 'Tax Verification Portal', 'https://verify.irs.kt.gov.ng/', 'Check and verify tax-related records and documents.', 'check', true, true],
        ];
        foreach ($services as $i => [$key, $name, $url, $description, $icon, $shortcut, $footer]) {
            DB::table('online_services')->insert([
                'key' => $key, 'name' => $name, 'url' => $url, 'description' => $description, 'icon' => $icon,
                'show_in_shortcuts' => $shortcut, 'show_in_footer' => $footer, 'is_active' => true,
                'sort_order' => ($i + 1) * 10, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('broadcasts');
        Schema::dropIfExists('online_services');
        Schema::dropIfExists('leadership_profiles');
    }
};
