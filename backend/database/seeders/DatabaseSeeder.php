<?php

namespace Database\Seeders;

use App\Actions\ApplyDeadlineRules;
use App\Actions\MoveMatterToStage;
use App\Enums\ParticipantRole;
use App\Enums\PayerType;
use App\Enums\PracticeArea;
use App\Enums\Role;
use App\Enums\TriggerDate;
use App\Models\Contact;
use App\Models\Firm;
use App\Models\Matter;
use App\Models\MatterKeyDate;
use App\Models\Stage;
use App\Models\Task;
use App\Models\User;
use App\Support\BusinessDate;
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
            ['type' => 'person', 'first_name' => 'Grace', 'last_name' => 'Okafor', 'email' => 'grace.okafor@example.test', 'city' => 'Dorchester', 'state' => 'MA'],
            ['type' => 'person', 'first_name' => 'Thomas', 'last_name' => 'Okafor', 'date_of_birth' => '1938-07-14', 'notes' => 'Deceased.'],
            ['type' => 'person', 'first_name' => 'Linda', 'last_name' => 'Chen', 'email' => 'linda.chen@example.test', 'city' => 'Newton', 'state' => 'MA'],
            ['type' => 'person', 'first_name' => 'Ruth', 'last_name' => 'Chen', 'date_of_birth' => '1941-01-30', 'notes' => 'Deceased.'],
            ['type' => 'person', 'first_name' => 'Jordan', 'last_name' => 'Avery', 'date_of_birth' => '1990-05-11', 'city' => 'Boston', 'state' => 'MA'],
        ];

        $saved = [];
        foreach ($contacts as $attributes) {
            $contact = new Contact($attributes);
            $contact->firm_id = $firm->id;
            $contact->save();
            $saved[$contact->display_name] = $contact;
        }

        $lawyer = User::where('email', 'lawyer@demo.test')->first();

        // Chapter 1 of the example: Elena's estate plan (closed).
        $plan = $this->matter($firm->id, [
            'title' => 'Estate plan — Elena Rivera',
            'practice_area' => PracticeArea::EstatePlanning,
            'payer_type' => PayerType::PrivateFlatFee,
            'opened_on' => now()->subMonths(5)->format('Y-m-d'),
            'responsible_user_id' => $lawyer->id,
        ], [[$saved['Elena Rivera'], ParticipantRole::Client], [$saved['Maria Rivera'], ParticipantRole::FamilyMember]]);
        foreach (['Engaged', 'Intake', 'Drafting', 'Client review', 'Signing', 'Funding'] as $stage) {
            $this->moveTo($plan, $stage);
        }
        $plan->forceFill(['status' => Matter::STATUS_CLOSED, 'closed_on' => now()->subMonths(4)->format('Y-m-d'), 'closing_reason' => 'Plan signed'])->save();

        // Chapter 2: Daniel petitions for guardianship; the firm defends Elena (open).
        $guardianship = $this->matter($firm->id, [
            'title' => 'Guardianship defense — Elena Rivera',
            'practice_area' => PracticeArea::Guardianship,
            'payer_type' => PayerType::PrivateHourly,
            'opened_on' => now()->subDays(6)->format('Y-m-d'),
            'responsible_user_id' => $lawyer->id,
            'docket_number' => 'NO26P1234GD',
        ], [
            [$saved['Elena Rivera'], ParticipantRole::Client],
            [$saved['Elena Rivera'], ParticipantRole::Respondent],
            [$saved['Daniel Rivera'], ParticipantRole::Petitioner],
            [$saved['Priya Patel'], ParticipantRole::Clinician],
            [$saved['Norfolk Probate and Family Court'], ParticipantRole::Court],
        ]);
        $this->moveTo($guardianship, 'Investigation');

        // Two estates in probate, at different stages, so the board has something to drag.
        $okafor = $this->matter($firm->id, [
            'title' => 'Estate of Thomas Okafor',
            'practice_area' => PracticeArea::Probate,
            'payer_type' => PayerType::PrivateHourly,
            'opened_on' => now()->subMonths(2)->format('Y-m-d'),
            'responsible_user_id' => $lawyer->id,
        ], [[$saved['Grace Okafor'], ParticipantRole::Client], [$saved['Grace Okafor'], ParticipantRole::PersonalRepresentative], [$saved['Thomas Okafor'], ParticipantRole::Decedent]]);
        $this->moveTo($okafor, 'Appointment');
        $this->moveTo($okafor, 'Accounting');

        $chen = $this->matter($firm->id, [
            'title' => 'Estate of Ruth Chen',
            'practice_area' => PracticeArea::Probate,
            'payer_type' => PayerType::PrivateHourly,
            'opened_on' => now()->subWeeks(3)->format('Y-m-d'),
        ], [[$saved['Linda Chen'], ParticipantRole::Client], [$saved['Ruth Chen'], ParticipantRole::Decedent]]);
        $this->moveTo($chen, 'Appointment');
        $this->keyDate($chen, TriggerDate::PrAppointed, BusinessDate::now()->subDays(10)->toDateString());

        $this->keyDate($okafor, TriggerDate::PrAppointed, BusinessDate::now()->subWeeks(7)->toDateString());

        // A commitment case: the hearing deadline is computed from the petition date.
        $commitment = $this->matter($firm->id, [
            'title' => 'Commitment defense — Jordan Avery',
            'practice_area' => PracticeArea::MentalHealth,
            'payer_type' => PayerType::CourtAppointed,
            'opened_on' => BusinessDate::now()->subDays(1)->toDateString(),
            'responsible_user_id' => $lawyer->id,
        ], [
            [$saved['Jordan Avery'], ParticipantRole::Client],
            [$saved['Jordan Avery'], ParticipantRole::Respondent],
            [$saved['Harborview Behavioral Hospital'], ParticipantRole::Petitioner],
        ]);
        $this->keyDate($commitment, TriggerDate::PetitionFiled, BusinessDate::now()->subDays(2)->toDateString());

        // Tasks spread across the dashboard: overdue, today, this week, done.
        $paralegal = User::where('email', 'paralegal@demo.test')->first();
        $this->task($guardianship, 'Request medical certificate from Dr. Patel', BusinessDate::now()->addDay()->toDateString(), $paralegal);
        $this->task($guardianship, 'Review guardianship petition with Elena', BusinessDate::today(), $lawyer);
        $this->task($commitment, 'Meet Jordan at Harborview', BusinessDate::today(), $lawyer);
        $this->task($okafor, 'Send inventory draft to Grace', BusinessDate::now()->subDays(2)->toDateString(), $lawyer);
        $this->task($chen, 'Order death certificate copies', BusinessDate::now()->addDays(5)->toDateString(), $paralegal);
        $this->task($chen, 'Open estate bank account', null, null)->forceFill(['completed_at' => now(), 'completed_by' => $lawyer->id])->save();
    }

    private function task(Matter $matter, string $title, ?string $dueOn, ?User $assignee): Task
    {
        $task = new Task(['title' => $title, 'due_on' => $dueOn, 'assigned_to' => $assignee?->id]);
        $task->matter_id = $matter->id;
        $task->firm_id = $matter->firm_id;
        $task->save();

        return $task;
    }

    private function keyDate(Matter $matter, TriggerDate $trigger, string $date): void
    {
        $keyDate = new MatterKeyDate(['matter_id' => $matter->id, 'key' => $trigger, 'date' => $date]);
        $keyDate->firm_id = $matter->firm_id;
        $keyDate->save();

        app(ApplyDeadlineRules::class)->keyDateChanged($matter, $trigger, null);
    }

    private function moveTo(Matter $matter, string $stageName): void
    {
        $stage = Stage::withoutGlobalScopes()
            ->where('firm_id', $matter->firm_id)
            ->forArea($matter->practice_area)
            ->where('name', $stageName)
            ->sole();

        app(MoveMatterToStage::class)->handle($matter, $stage, null);
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @param  list<array{0: Contact, 1: ParticipantRole}>  $participants
     */
    private function matter(int $firmId, array $attributes, array $participants): Matter
    {
        $matter = new Matter($attributes);
        $matter->firm_id = $firmId;
        $matter->save();

        foreach ($participants as [$contact, $role]) {
            $participant = $matter->participants()->make(['contact_id' => $contact->id, 'role' => $role]);
            $participant->firm_id = $firmId;
            $participant->save();
        }

        return $matter;
    }
}
