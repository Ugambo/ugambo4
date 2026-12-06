<?php

namespace Database\Seeders;

use App\Models\Department;
use App\Models\Directorate;
use Illuminate\Database\Seeder;

/**
 * Four placeholder directorates (A–D) with two departments each.
 * Rename them under Admin → Directorates once the real names are confirmed.
 */
class OrganisationSeeder extends Seeder
{
    public function run(): void
    {
        foreach (['A', 'B', 'C', 'D'] as $i => $letter) {
            $directorate = Directorate::firstOrCreate(
                ['abbreviation' => 'DIR'.$letter],
                ['name' => 'Directorate '.$letter, 'sort_order' => $i + 1, 'is_active' => true],
            );

            foreach ([1, 2] as $n) {
                Department::firstOrCreate(
                    ['directorate_id' => $directorate->id, 'name' => "Department {$letter}{$n}"],
                    ['abbreviation' => "D{$letter}{$n}", 'type' => 'department', 'is_active' => true],
                );
            }
        }
    }
}
