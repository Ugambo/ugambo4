<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Day trips (out and back the same day) carry an allowance too: a share of the night rate that depends on
 * the kilometres covered (there and back) and the reason for the trip. Both lists are kept by Finance.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('travel_day_bands', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('km_from');
            $table->unsignedInteger('km_to')->nullable(); // null: and over
            $table->unsignedTinyInteger('share'); // percent of the night rate
            $table->timestamps();
        });

        Schema::create('travel_reasons', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80)->unique();
            $table->unsignedTinyInteger('day_share')->default(100); // percent of the day allowance a day trip for this reason carries
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::table('travel_requests', function (Blueprint $table) {
            $table->foreignId('travel_reason_id')->nullable()->after('purpose')->constrained()->nullOnDelete();
            $table->unsignedInteger('distance_km')->nullable()->after('destination'); // there and back
            $table->decimal('day_share', 5, 2)->nullable()->after('nights'); // percent of the night rate paid for a day trip
        });
    }

    public function down(): void
    {
        Schema::table('travel_requests', function (Blueprint $table) {
            $table->dropConstrainedForeignId('travel_reason_id');
            $table->dropColumn(['distance_km', 'day_share']);
        });
        Schema::dropIfExists('travel_reasons');
        Schema::dropIfExists('travel_day_bands');
    }
};
