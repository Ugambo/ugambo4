<?php

use App\Enums\PlateCategory;
use App\Enums\RoadOffence;
use App\Enums\RoadPaperKind;
use App\Enums\VehicleType;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The road taxes lists (papers and permits, offences, kinds of vehicle) become editable by Road Taxes
 * managers. The entries that existed as fixed lists are added as built-in entries: they can be renamed
 * or switched off, but not removed, since the e-Office relies on some of them (registration, change of
 * ownership, vehicle licence).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('road_list_items', function (Blueprint $table) {
            $table->id();
            $table->string('list', 20);          // paper | offence | vehicle_type
            $table->string('code', 40);          // stored on papers, tickets, vehicles and fees
            $table->string('label', 120);
            $table->string('short_code', 10)->nullable();    // papers: in the paper number, e.g. VL
            $table->boolean('for_person')->default(false);   // papers: issued to a person, not a vehicle
            $table->boolean('has_expiry')->default(false);   // papers: run out and are renewed
            $table->string('plate_category', 20)->nullable(); // vehicle types: the plate normally taken
            $table->boolean('is_builtin')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
            $table->unique(['list', 'code']);
        });

        $now = now();
        $rows = [];
        foreach (RoadPaperKind::cases() as $i => $k) {
            $rows[] = ['list' => 'paper', 'code' => $k->value, 'label' => $k->label(), 'short_code' => $k->code(), 'for_person' => $k->forPerson(),
                'has_expiry' => $k->expires(), 'plate_category' => null, 'sort_order' => ($i + 1) * 10];
        }
        foreach (RoadOffence::cases() as $i => $o) {
            $rows[] = ['list' => 'offence', 'code' => $o->value, 'label' => $o->label(), 'short_code' => null, 'for_person' => false,
                'has_expiry' => false, 'plate_category' => null, 'sort_order' => ($i + 1) * 10];
        }
        foreach (VehicleType::cases() as $i => $t) {
            $rows[] = ['list' => 'vehicle_type', 'code' => $t->value, 'label' => $t->label(), 'short_code' => null, 'for_person' => false,
                'has_expiry' => false, 'plate_category' => PlateCategory::forVehicle($t)->value, 'sort_order' => ($i + 1) * 10];
        }
        DB::table('road_list_items')->insert(array_map(fn ($r) => $r + ['is_builtin' => true, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now], $rows));
    }

    public function down(): void
    {
        Schema::dropIfExists('road_list_items');
    }
};
