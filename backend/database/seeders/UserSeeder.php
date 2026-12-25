<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    public function run()
    {
        $spec = [
            ['name' => 'Admin User',   'email' => 'admin@smart.stock',   'phone' => '09123456789', 'role' => 'Admin',   'status' => 'Active'],
        ];

        $defaultPassword = 'password123';

        if ($this->command) {
            $this->command->info("Seeding initial user accounts safely (existing credentials preserved).");
        }

        foreach ($spec as $s) {
            // withTrashed: users are soft-deletable now, and this seeder
            // runs on EVERY boot. A soft-deleted seed account must be found
            // (and restored), not re-created — the unique e-mail would make
            // the insert fail and take the whole boot down with it.
            $user = User::withTrashed()->firstOrCreate(
                ['email' => $s['email']],
                [
                    'name'                   => $s['name'],
                    'password'               => Hash::make($defaultPassword),
                    'phone'                  => $s['phone'],
                    'role'                   => $s['role'],
                    'status'                 => $s['status'],
                    'must_change_password'   => false,
                    'password_reset_version' => 0,
                ]
            );

            if ($user->trashed()) {
                $user->restore();
            }

            if ($this->command) {
                $this->command->info("  {$s['role']}: {$s['email']}");
            }
        }
    }
}
