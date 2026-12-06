<?php

namespace Database\Seeders;

use App\Enums\Rank;
use App\Models\User;
use App\Support\Password;
use App\Support\Roles;
use Illuminate\Database\Seeder;

/**
 * Creates the first Super Admin with a random password, printed once.
 * The admin must change it at first sign-in. Does nothing if one exists.
 */
class AdminSeeder extends Seeder
{
    public function run(): void
    {
        if (User::role(Roles::SUPER_ADMIN)->exists()) {
            $this->command?->info('A Super Admin already exists; no new admin created.');

            return;
        }

        $email = env('EOFFICE_ADMIN_EMAIL', 'admin@ktirs.local');
        $password = Password::generate();

        $admin = User::create([
            'staff_id' => 'ICT-ADMIN',
            'name' => 'System Administrator',
            'email' => $email,
            'rank' => Rank::Staff,
            'designation' => 'ICT Administrator',
            'is_active' => true,
            'must_change_password' => true,
            'password' => $password,
        ]);
        $admin->assignRole(Roles::SUPER_ADMIN);

        $this->command?->newLine();
        $this->command?->warn('  SUPER ADMIN ACCOUNT (shown once, write it down now)');
        $this->command?->line("  Email / Staff ID : {$email}  /  ICT-ADMIN");
        $this->command?->line("  Password         : {$password}");
        $this->command?->line('  You will be asked to change this password at first sign-in.');
        $this->command?->newLine();
    }
}
