<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 29: which old KTIRS-DAS row became which e-Office record, so that the import can be run again (after fixing
 * the structure map, say) without bringing anything across twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('legacy_links', function (Blueprint $table) {
            $table->id();
            $table->string('source_table', 60);
            $table->unsignedBigInteger('source_id');
            $table->string('target_type', 60);
            $table->unsignedBigInteger('target_id');
            $table->timestamp('created_at')->nullable();
            $table->unique(['source_table', 'source_id']);
            $table->index(['target_type', 'target_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('legacy_links');
    }
};
