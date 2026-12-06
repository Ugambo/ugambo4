<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The KTIRS structure: Directorates led by Executive Directors, their
 * Departments led by Directors (the existing "directorates" table), and
 * units below them (the existing "departments" table), which can now nest:
 * Area Revenue Offices with their desks.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('executive_directorates', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('abbreviation', 20)->unique();
            $table->text('description')->nullable();
            $table->foreignId('ed_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::table('directorates', function (Blueprint $table) {
            $table->foreignId('executive_directorate_id')->nullable()->after('id')->constrained()->nullOnDelete();
        });

        Schema::table('departments', function (Blueprint $table) {
            $table->foreignId('parent_id')->nullable()->after('directorate_id')->constrained('departments')->nullOnDelete();
            $table->string('location')->nullable()->after('type');
        });

        DB::table('departments')->where('type', 'department')->update(['type' => 'unit']);
    }

    public function down(): void
    {
        Schema::table('departments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('parent_id');
            $table->dropColumn('location');
        });
        Schema::table('directorates', function (Blueprint $table) {
            $table->dropConstrainedForeignId('executive_directorate_id');
        });
        Schema::dropIfExists('executive_directorates');
    }
};
