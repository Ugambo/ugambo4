<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A P.A. to the Executive Chairman or an Executive Director runs that office's letters and files
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('pa_to_id')->nullable()->after('department_id')->constrained('users')->nullOnDelete();
        });
        // The office (EC or ED) a letter or dispatch belongs to, so its P.A. handles it
        Schema::table('documents', function (Blueprint $table) {
            $table->foreignId('office_id')->nullable()->after('department_id')->constrained('users')->nullOnDelete();
        });
        Schema::table('dispatches', function (Blueprint $table) {
            $table->foreignId('office_id')->nullable()->after('directorate_id')->constrained('users')->nullOnDelete();
        });

        // Existing letters: the office of their directorate (its supervising ED), else the EC's office
        $ec = DB::table('users')->where('rank', 'ec')->whereNull('deleted_at')->orderBy('id')->value('id');
        $eds = DB::table('directorates')->pluck('supervising_ed_id', 'id');
        foreach (['documents' => fn ($q) => $q->whereIn('type', ['incoming', 'outgoing']), 'dispatches' => fn ($q) => $q] as $table => $limit) {
            $limit(DB::table($table))->select('id', 'directorate_id')->orderBy('id')->each(function ($row) use ($table, $ec, $eds) {
                DB::table($table)->where('id', $row->id)->update(['office_id' => ($row->directorate_id ? $eds[$row->directorate_id] ?? null : null) ?? $ec]);
            });
        }
    }

    public function down(): void
    {
        Schema::table('dispatches', fn (Blueprint $table) => $table->dropConstrainedForeignId('office_id'));
        Schema::table('documents', fn (Blueprint $table) => $table->dropConstrainedForeignId('office_id'));
        Schema::table('users', fn (Blueprint $table) => $table->dropConstrainedForeignId('pa_to_id'));
    }
};
