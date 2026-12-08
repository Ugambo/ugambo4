<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tax clearance certificates are issued on a separate platform. In the e-Office the application is a
 * file that circulates with minutes: the three years are assessed (with adjustments and their reasons),
 * the Director approves, and the number and date of the certificate issued on the platform are recorded.
 * The e-Office no longer prints or verifies the certificate; the old verification codes stay on record.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tcc_applications', function (Blueprint $table) {
            $table->foreignId('holder_id')->nullable()->after('status')->constrained('users')->nullOnDelete();
            $table->timestamp('held_since')->nullable()->after('holder_id');
            $table->foreignId('approved_by')->nullable()->after('decided_at')->constrained('users');
            $table->timestamp('approved_at')->nullable()->after('approved_by');
            $table->foreignId('recorded_by')->nullable()->after('approved_at')->constrained('users');
            $table->index('holder_id');
        });

        Schema::create('tcc_minutes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tcc_application_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained();
            $table->string('action', 20);      // received, sent, queried, recommended, approved, returned, refused, recorded, called_for, note
            $table->foreignId('to_user_id')->nullable()->constrained('users');
            $table->text('body')->nullable();
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('tcc_adjustments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tcc_application_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('year');
            $table->string('field', 20);       // income, tax_assessed, tax_paid
            $table->decimal('amount', 16, 2);  // added (or, if negative, taken off)
            $table->text('reason');
            $table->foreignId('user_id')->constrained();
            $table->timestamps();
        });

        // Applications already in the e-Office: those being processed are held by the officer who received
        // them, and those recommended by the Director, who approves them.
        $director = DB::table('directorates')->where('abbreviation', config('eoffice.tax_admin_department', 'PITD'))->value('head_user_id');
        foreach (DB::table('tcc_applications')->whereIn('status', ['received', 'under_review', 'query', 'recommended'])->get() as $app) {
            DB::table('tcc_applications')->where('id', $app->id)->update([
                'holder_id' => $app->status === 'recommended' ? ($director ?? $app->recommended_by) : $app->created_by, 'held_since' => $app->updated_at,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('tcc_adjustments');
        Schema::dropIfExists('tcc_minutes');
        Schema::table('tcc_applications', function (Blueprint $table) {
            $table->dropIndex(['holder_id']);
            $table->dropConstrainedForeignId('holder_id');
            $table->dropConstrainedForeignId('approved_by');
            $table->dropConstrainedForeignId('recorded_by');
            $table->dropColumn(['held_since', 'approved_at']);
        });
    }
};
