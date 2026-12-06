<?php

namespace Database\Seeders;

use App\Models\Department;
use App\Models\Directorate;
use App\Models\RevenueCentre;
use App\Models\TaxHead;
use Illuminate\Database\Seeder;

/**
 * Tax heads, and the offices that send monthly collection returns: every Area
 * Revenue Office and the revenue departments at headquarters. Safe to run
 * again: only adds what is missing. Kept up to date in Revenue → Setup.
 */
class RevenueSeeder extends Seeder
{
    /** code => [name, category] */
    public const TAX_HEADS = [
        'PAYE' => ['Pay-As-You-Earn (PAYE)', 'tax'],
        'DA' => ['Direct Assessment', 'tax'],
        'WHT' => ['Withholding Tax', 'tax'],
        'CGT' => ['Capital Gains Tax', 'tax'],
        'SD' => ['Stamp Duties', 'tax'],
        'DL' => ['Development Levy', 'levy'],
        'BPL' => ['Business Premises Levy', 'levy'],
        'RT' => ['Road Taxes (vehicle licences and permits)', 'road'],
        'NTR' => ['Other non-tax revenue (fees, fines, rates)', 'non_tax'],
    ];

    /** Headquarters departments that send their own return. */
    public const HQ_CENTRES = ['PITD', 'NTRD', 'RTD'];

    public function run(): void
    {
        $i = 0;
        foreach (self::TAX_HEADS as $code => [$name, $category]) {
            TaxHead::firstOrCreate(['code' => $code], ['name' => $name, 'category' => $category, 'sort_order' => ++$i, 'is_active' => true]);
        }

        $n = 0;
        foreach (self::HQ_CENTRES as $code) {
            if ($dept = Directorate::where('abbreviation', $code)->first()) {
                RevenueCentre::firstOrCreate(['code' => $code], ['name' => $dept->name.' (HQ)', 'directorate_id' => $dept->id, 'sort_order' => ++$n]);
            }
        }
        foreach (Department::where('type', 'area_office')->orderBy('name')->get() as $office) {
            RevenueCentre::firstOrCreate(['department_id' => $office->id], [
                'code' => $office->abbreviation ?: 'ARO-'.$office->id, 'name' => $office->name,
                'directorate_id' => $office->directorate_id, 'sort_order' => 10 + ++$n,
            ]);
        }
    }
}
