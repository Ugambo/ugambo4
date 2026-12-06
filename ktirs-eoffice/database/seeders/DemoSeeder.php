<?php

namespace Database\Seeders;

use App\Enums\Rank;
use App\Models\Delegation;
use App\Models\Department;
use App\Models\Directorate;
use App\Models\User;
use App\Support\DemoSignature;
use App\Support\Password;
use App\Support\Roles;
use App\Support\SignatureImage;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Sample (DEMO) staff for demonstrations and training: 1 EC, 2 EDs,
 * 4 Directors, 1 HR officer, 1 Registry officer, 1 Secretary to the EC
 * and 8 staff. All share one random password, printed once.
 * Staff IDs start with DEMO- so they are easy to find and deactivate.
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        if (User::where('staff_id', 'like', 'DEMO-%')->exists()) {
            $this->command?->info('Demo users already exist; skipped.');

            return;
        }

        $password = Password::generate();
        $hash = Hash::make($password); // hash once for all demo users
        $dirs = Directorate::orderBy('sort_order')->get()->keyBy('abbreviation');
        $make = function (string $staffId, string $name, Rank $rank, string $designation, ?Directorate $dir = null, ?Department $dept = null, array $roles = []) use ($hash) {
            $user = User::create([
                'staff_id' => $staffId,
                'name' => $name,
                'email' => strtolower($staffId).'@demo.ktirs.local',
                'phone' => '0800000'.substr(preg_replace('/\D/', '', $staffId), -4),
                'rank' => $rank,
                'directorate_id' => $dir?->id,
                'department_id' => $dept?->id,
                'designation' => $designation,
                'is_active' => true,
                'must_change_password' => false,
                'email_notifications' => false,
                'password' => $hash,
            ]);
            if ($roles) {
                $user->assignRole($roles);
            }

            return $user;
        };

        $ec = $make('DEMO-0001', 'Abdullahi Musa', Rank::ExecutiveChairman, 'Executive Chairman');
        $ed1 = $make('DEMO-0002', 'Hauwa Ibrahim', Rank::ExecutiveDirector, 'Executive Director (Operations)');
        $ed2 = $make('DEMO-0003', 'Sani Bello', Rank::ExecutiveDirector, 'Executive Director (Corporate Services)');

        $directorNames = ['DIRA' => 'Aminu Lawal', 'DIRB' => 'Fatima Yusuf', 'DIRC' => 'Usman Abubakar', 'DIRD' => 'Zainab Garba'];
        $staffNames = [
            'DIRA' => ['Bashir Kabir', 'Maryam Sulaiman'],
            'DIRB' => ['Ibrahim Danjuma', 'Aisha Mohammed'],
            'DIRC' => ['Yusuf Aliyu', 'Khadija Haruna'],
            'DIRD' => ['Mustapha Idris', 'Rakiya Shehu'],
        ];

        $n = 10;
        foreach ($directorNames as $abbr => $name) {
            $dir = $dirs[$abbr];
            $director = $make('DEMO-'.str_pad((string) $n++, 4, '0', STR_PAD_LEFT), $name, Rank::Director, 'Director, '.$dir->name, $dir);
            $dir->update([
                'head_user_id' => $director->id,
                'supervising_ed_id' => in_array($abbr, ['DIRA', 'DIRB']) ? $ed1->id : $ed2->id,
            ]);
            foreach ($staffNames[$abbr] as $i => $staffName) {
                $dept = $dir->departments()->orderBy('name')->skip($i)->first();
                $make('DEMO-'.str_pad((string) $n++, 4, '0', STR_PAD_LEFT), $staffName, Rank::Staff, $i === 0 ? 'Senior Revenue Officer' : 'Revenue Officer', $dir, $dept);
            }
        }

        $dirA = $dirs['DIRA'];
        $make('DEMO-0030', 'Halima Abdulkadir', Rank::Staff, 'HR Officer', $dirA, $dirA->departments()->first(), [Roles::HR]);
        $make('DEMO-0031', 'Nasiru Umar', Rank::Staff, 'Registry Officer', $dirA, $dirA->departments()->first(), [Roles::REGISTRY]);
        $secretary = $make('DEMO-0032', 'Binta Salisu', Rank::Staff, 'P.A. to the Executive Chairman', null, null, [Roles::SECRETARY]);
        // Each office has a P.A. for its letters, dispatches and files
        $secretary->update(['pa_to_id' => $ec->id]);
        $make('DEMO-0033', 'Hadiza Lawal', Rank::Staff, 'P.A. to the Executive Director (Operations)')->update(['pa_to_id' => $ed1->id]);
        $make('DEMO-0034', 'Safiya Abdullahi', Rank::Staff, 'P.A. to the Executive Director (Corporate Services)')->update(['pa_to_id' => $ed2->id]);
        $dirC = $dirs['DIRC'];
        $make('DEMO-0035', 'Musa Garba', Rank::Staff, 'Store Officer', $dirC, $dirC->departments()->first(), [Roles::STOREKEEPER]);

        Delegation::create([
            'principal_id' => $ec->id,
            'delegate_id' => $secretary->id,
            'starts_on' => now()->toDateString(),
            'ends_on' => null,
            'reason' => 'P.A. to the Executive Chairman (standing delegation)',
            'is_active' => true,
        ]);

        // Sample signatures so DEMO approvers can sign (real staff add their own)
        User::where('staff_id', 'like', 'DEMO-%')->get()->each(fn (User $u) => SignatureImage::storeFor(
            $u, SignatureImage::normalise(DemoSignature::png($u->name), removeWhite: false)
        ));

        $this->call([DemoDocumentsSeeder::class, DemoHrSeeder::class, DemoRegistrySeeder::class, DemoFilesSeeder::class, DemoCircularsSeeder::class, DemoStoresSeeder::class]);

        $this->command?->newLine();
        $this->command?->warn('  DEMO USERS (sample data, shown once)');
        $this->command?->line('  Sign in with a staff ID, e.g. DEMO-0001 (EC), DEMO-0010 (Director, Directorate A), DEMO-0011 (staff)');
        $this->command?->line("  Shared demo password: {$password}");
        $this->command?->line('  HR officer: DEMO-0030. Registry: DEMO-0031. P.A.s: DEMO-0032 (EC), DEMO-0033 (ED Operations), DEMO-0034 (ED Corporate). Storekeeper: DEMO-0035.');
        $this->command?->line('  Deactivate all DEMO- users and retire their HR records before go-live.');
        $this->command?->newLine();
    }
}
