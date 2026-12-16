<?php

namespace Database\Seeders;

use App\Models\Department;
use App\Models\Directorate;
use App\Models\ExecutiveDirectorate;
use Illuminate\Database\Seeder;

/**
 * The KTIRS structure: Directorates (led by EDs), their Departments (led by
 * Directors), the units of the Executive Chairman's office, and the Area
 * Revenue Offices under Field Operations, each with its desks.
 * Safe to run again: it only adds what is missing (matched by code).
 * Kept up to date afterwards in Admin → Structure (or by CSV import there).
 */
class OrganisationSeeder extends Seeder
{
    /** Directorate code => [name, [department code => name]] */
    public const DIRECTORATES = [
        'ROD' => ['Revenue Operations Directorate', [
            'PITD' => 'Personal Income Tax',
            'NTRD' => 'Non-Tax Revenue',
            'RTD' => 'Road Taxes',
            'FOD' => 'Field Operations',
        ]],
        'CSD' => ['Corporate Service Directorate', [
            'HCMD' => 'Human Capital Management',
            'AGSD' => 'Administration & General Services',
            'FAD' => 'Finance & Accounts',
        ]],
        'SCD' => ['Standard & Compliance Directorate', [
            'TACD' => 'Tax Audit & Compliance',
            'TSD' => 'Taxpayer Service',
            'LSD' => 'Legal Services',
        ]],
        'DSD' => ['Digital & Statistics Directorate', [
            'ICTD' => 'ICT & Database Management',
            'PRSD' => 'Planning, Research & Statistics',
            'RAD' => 'Revenue Accounting',
        ]],
    ];

    /** Units of the Executive Chairman's office, reporting to the EC. */
    public const EC_UNITS = [
        'IAU' => 'Internal Audit',
        'PRU' => 'Public Relations',
        'PTU' => 'Protocol',
        'SEU' => 'Security',
        'IIU' => 'Intelligence & Investigation',
    ];

    /** Area Revenue Offices under Field Operations: code => [town, address] */
    public const AREA_OFFICES = [
        'DAU' => ['Daura', 'Majadua Road, Daura Town'],
        'DMA' => ['Dutsin-Ma', 'Dutsin-Ma'],
        'FSK' => ['Faskari', 'Faskari Town'],
        'FUN' => ['Funtua', 'Zaria Road, opposite GGDSS Funtua'],
        'ING' => ['Ingawa', 'Kankia Road, Ingawa Town'],
        'JIB' => ['Jibia', 'Magama Road, opposite GGSS Jibia'],
        'KAI' => ['Kaita', 'Katsina Road, Kaita Town'],
        'KKR' => ['Kankara', 'Kankara Town'],
        'KNK' => ['Kankia', 'Katsina Road, Kankia'],
        'BTG' => ['Batagarawa', 'Nagogo Road'],
        'RIM' => ['Rimi', 'Rimi'],
        'MSW' => ['Musawa', 'Musawa'],
        'KTN' => ['Katsina', 'Katsina'],
        'MLF' => ['Malumfashi', 'Opposite Old Local Government Secretariat'],
        'MAN' => ['Mani', 'Katsina Road, Mani'],
        'MSH' => ['Mashi', 'Katsina Road, Mashi'],
        'MJD' => ['Majadua', 'Majadua'],
        'DNJ' => ['Danja', 'Danja'],
    ];

    /** Desks in every Area Revenue Office: code suffix => name */
    public const DESKS = [
        'FDK' => 'Front desk',
        'ASM' => 'Assessment',
        'COL' => 'Collections',
        'ENF' => 'Enforcement',
        'RTX' => 'Road Taxes',
    ];

    /** Units at headquarters, under their department: department => [unit code suffix => name] */
    public const HQ_UNITS = [
        'AGSD' => ['TRN' => 'Transport', 'PRC' => 'Procurement'],
    ];

    public function run(): void
    {
        $order = 0;
        foreach (self::DIRECTORATES as $code => [$name, $departments]) {
            $ed = ExecutiveDirectorate::withTrashed()->firstOrCreate(['abbreviation' => $code], ['name' => $name, 'sort_order' => ++$order, 'is_active' => true]);
            $i = 0;
            foreach ($departments as $deptCode => $deptName) {
                $this->department($deptCode, $deptName, $ed, $order * 10 + ++$i);
            }
        }
        $n = 0;
        foreach (self::EC_UNITS as $code => $name) {
            $this->department($code, $name, null, 100 + ++$n);
        }

        foreach (self::HQ_UNITS as $deptCode => $units) {
            $dept = Directorate::where('abbreviation', $deptCode)->first();
            foreach ($units as $suffix => $unit) {
                Department::withTrashed()->firstOrCreate(
                    ['abbreviation' => $deptCode.'-'.$suffix],
                    ['directorate_id' => $dept->id, 'name' => $unit, 'type' => 'unit', 'is_active' => true],
                );
            }
        }

        $fod = Directorate::where('abbreviation', 'FOD')->first();
        foreach (self::AREA_OFFICES as $code => [$town, $address]) {
            $office = Department::withTrashed()->firstOrCreate(
                ['abbreviation' => 'ARO-'.$code],
                ['directorate_id' => $fod->id, 'name' => $town.' Area Revenue Office', 'type' => 'area_office', 'location' => $address, 'is_active' => true],
            );
            foreach (self::DESKS as $suffix => $desk) {
                Department::withTrashed()->firstOrCreate(
                    ['abbreviation' => $code.'-'.$suffix],
                    ['directorate_id' => $fod->id, 'parent_id' => $office->id, 'name' => $town.' – '.$desk, 'type' => 'desk', 'is_active' => true],
                );
            }
        }
    }

    private function department(string $code, string $name, ?ExecutiveDirectorate $ed, int $sort): Directorate
    {
        return Directorate::withTrashed()->firstOrCreate(
            ['abbreviation' => $code],
            ['name' => $name, 'executive_directorate_id' => $ed?->id, 'sort_order' => $sort, 'is_active' => true],
        );
    }
}
