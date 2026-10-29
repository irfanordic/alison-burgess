<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\Contact;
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

        // Fictional contacts from the "Rivera family" example in the PRD lessons.
        $contacts = [
            ['type' => 'person', 'first_name' => 'Elena', 'last_name' => 'Rivera', 'aliases' => ['Elena Morales'], 'date_of_birth' => '1945-03-02', 'city' => 'Quincy', 'state' => 'MA'],
            ['type' => 'person', 'first_name' => 'Maria', 'last_name' => 'Rivera', 'email' => 'maria.rivera@example.test', 'phone' => '617-555-0142', 'city' => 'Quincy', 'state' => 'MA'],
            ['type' => 'person', 'first_name' => 'Daniel', 'last_name' => 'Rivera', 'email' => 'daniel.rivera@example.test', 'city' => 'Worcester', 'state' => 'MA'],
            ['type' => 'person', 'first_name' => 'Priya', 'last_name' => 'Patel', 'email' => 'dr.patel@example.test', 'notes' => 'Geriatric psychiatrist; signs medical certificates (MPC 400).'],
            ['type' => 'organization', 'organization_name' => 'Norfolk Probate and Family Court', 'city' => 'Canton', 'state' => 'MA'],
            ['type' => 'organization', 'organization_name' => 'Harborview Behavioral Hospital', 'city' => 'Boston', 'state' => 'MA'],
        ];

        foreach ($contacts as $attributes) {
            $contact = new Contact($attributes);
            $contact->firm_id = $firm->id;
            $contact->save();
        }
    }
}
