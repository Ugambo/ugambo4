<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 23: blood group on the HR record. It is printed on the staff ID card.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('staff_records', function (Blueprint $table) {
            $table->string('blood_group', 5)->nullable()->after('marital_status');
        });
    }

    public function down(): void
    {
        Schema::table('staff_records', function (Blueprint $table) {
            $table->dropColumn('blood_group');
        });
    }
};
