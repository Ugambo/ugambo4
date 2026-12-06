<?php

namespace Database\Seeders;

use App\Models\LeaveType;
use Illuminate\Database\Seeder;

/**
 * Default leave types (HR can change entitlements on the Leave types page).
 * Safe to run repeatedly: existing types are left as HR set them.
 */
class LeaveTypeSeeder extends Seeder
{
    public function run(): void
    {
        $types = [
            ['code' => 'ANNUAL', 'name' => 'Annual leave', 'days_junior' => 21, 'days_senior' => 30, 'working_days' => true, 'sort' => 1],
            ['code' => 'CASUAL', 'name' => 'Casual leave', 'days_junior' => 7, 'days_senior' => 7, 'working_days' => true, 'sort' => 2],
            ['code' => 'SICK', 'name' => 'Sick leave', 'days_junior' => 0, 'days_senior' => 0, 'working_days' => true, 'requires_document' => true, 'sort' => 3],
            ['code' => 'MATERNITY', 'name' => 'Maternity leave', 'days_junior' => 112, 'days_senior' => 112, 'working_days' => false, 'gender' => 'female', 'requires_document' => true, 'sort' => 4],
            ['code' => 'PATERNITY', 'name' => 'Paternity leave', 'days_junior' => 14, 'days_senior' => 14, 'working_days' => true, 'gender' => 'male', 'sort' => 5],
            ['code' => 'STUDY', 'name' => 'Study leave', 'days_junior' => 0, 'days_senior' => 0, 'working_days' => false, 'requires_document' => true, 'sort' => 6],
            ['code' => 'EXAM', 'name' => 'Examination leave', 'days_junior' => 0, 'days_senior' => 0, 'working_days' => true, 'requires_document' => true, 'sort' => 7],
            ['code' => 'COMPASSIONATE', 'name' => 'Compassionate leave', 'days_junior' => 5, 'days_senior' => 5, 'working_days' => true, 'sort' => 8],
        ];

        foreach ($types as $type) {
            LeaveType::firstOrCreate(['code' => $type['code']], $type);
        }
    }
}
