<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\Firm;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Local demo data. Every person here is fictional — never seed real client data.
 *
 * Demo logins (password for all: demo-password-123):
 *   owner@demo.test     — Owner
 *   lawyer@demo.test    — Lawyer
 *   paralegal@demo.test — Paralegal
 */
class DatabaseSeeder extends Seeder
{
    public const DEMO_PASSWORD = 'demo-password-123';

    public function run(): void
    {
        $firm = Firm::create(['name' => 'Demo Law Office']);

        $people = [
            ['Morgan Hale', 'owner@demo.test', Role::Owner],
            ['Sam Ortiz', 'lawyer@demo.test', Role::Lawyer],
            ['Jamie Chen', 'paralegal@demo.test', Role::Paralegal],
        ];

        foreach ($people as [$name, $email, $role]) {
            $user = User::create([
                'name' => $name,
                'email' => $email,
                'password' => Hash::make(self::DEMO_PASSWORD),
                'current_firm_id' => $firm->id,
            ]);

            $firm->memberships()->create(['user_id' => $user->id, 'role' => $role]);
        }
    }
}
