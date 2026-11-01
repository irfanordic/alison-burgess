<?php

namespace Database\Seeders;

use App\Actions\ApplyDeadlineRules;
use App\Actions\CreateInvoiceDraft;
use App\Actions\IssueInvoice;
use App\Actions\MoveMatterToStage;
use App\Actions\RecordPayment;
use App\Enums\ParticipantRole;
use App\Enums\PayerType;
use App\Enums\PracticeArea;
use App\Enums\Role;
use App\Enums\TriggerDate;
use App\Models\Contact;
use App\Models\Event;
use App\Models\Expense;
use App\Models\Firm;
use App\Models\Matter;
use App\Models\MatterKeyDate;
use App\Models\RateTier;
use App\Models\Stage;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\User;
use App\Support\BusinessDate;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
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

        // Hearings and meetings for the calendar.
        $hearingDay = $commitment->deadlines()->withoutGlobalScopes()->value('due_on')?->format('Y-m-d');
        $this->event($commitment, ['kind' => 'hearing', 'title' => 'Commitment hearing', 'date' => $hearingDay ?? BusinessDate::today(), 'starts_at' => '09:30', 'ends_at' => '11:00', 'location' => 'Harborview Behavioral Hospital, hearing room 2']);
        $this->event($guardianship, ['kind' => 'meeting', 'title' => 'Meet Elena at home', 'date' => BusinessDate::now()->addDays(3)->toDateString(), 'starts_at' => '14:00', 'location' => 'Quincy']);
        $this->event($guardianship, ['kind' => 'hearing', 'title' => 'Guardianship hearing', 'date' => BusinessDate::now()->addDays(20)->toDateString(), 'starts_at' => '09:00', 'location' => 'Norfolk Probate and Family Court']);
        $this->event($okafor, ['kind' => 'meeting', 'title' => 'Review inventory with Grace', 'date' => BusinessDate::now()->addDays(6)->toDateString(), 'starts_at' => '10:00', 'ends_at' => '11:00', 'location' => 'Office']);

        // Tasks spread across the dashboard: overdue, today, this week, done.
        $paralegal = User::where('email', 'paralegal@demo.test')->first();
        $this->task($guardianship, 'Request medical certificate from Dr. Patel', BusinessDate::now()->addDay()->toDateString(), $paralegal);
        $this->task($guardianship, 'Review guardianship petition with Elena', BusinessDate::today(), $lawyer);
        $this->task($commitment, 'Meet Jordan at Harborview', BusinessDate::today(), $lawyer);
        $this->task($okafor, 'Send inventory draft to Grace', BusinessDate::now()->subDays(2)->toDateString(), $lawyer);
        $this->task($chen, 'Order death certificate copies', BusinessDate::now()->addDays(5)->toDateString(), $paralegal);
        $this->task($chen, 'Open estate bank account', null, null)->forceFill(['completed_at' => now(), 'completed_by' => $lawyer->id])->save();

        // Rate tiers (demo numbers, not advice on what to charge) and some logged time.
        $standard = $this->rateTier($firm->id, 'Standard', 25000, default: true);
        $reduced = $this->rateTier($firm->id, 'Reduced — below income threshold', 15000);
        $cpcs = $this->rateTier($firm->id, 'CPCS appointment', 8500);
        $guardianship->forceFill(['rate_tier_id' => $reduced->id])->save();
        $commitment->forceFill(['rate_tier_id' => $cpcs->id])->save();
        $okafor->forceFill(['rate_tier_id' => $standard->id])->save();

        $this->time($guardianship, $lawyer, 2, 78, 'Reviewed guardianship petition and medical certificate', $reduced);
        $this->time($guardianship, $paralegal, 1, 24, 'Requested medical records from Dr. Patel', $reduced);
        $this->time($commitment, $lawyer, 1, 90, 'Met client at Harborview; reviewed hospital record', $cpcs);
        $this->time($okafor, $lawyer, 3, 42, 'Call with Grace about the inventory', $standard);
        $this->time($plan, $lawyer, 130, 60, 'Signing meeting', $standard, billable: false);

        // Billing: the letterhead, costs on the Okafor estate, and one sent invoice (the estate plan's flat fee).
        $firm->forceFill([
            'invoice_address' => "100 Example Street, Suite 2\nQuincy, MA 02169",
            'invoice_email' => 'billing@demo.test',
            'invoice_phone' => '617-555-0100',
            'invoice_footer' => 'Payment is due within 30 days. Thank you.',
        ])->save();
        $this->expense($okafor, 4, 'Probate filing fee (demo amount)', 37500, passThrough: true);
        $this->expense($okafor, 2, 'Newspaper notice of appointment (demo amount)', 9550, passThrough: true);
        $this->expense($okafor, 2, 'Certified copies of death certificate', 2400);

        $plan->forceFill(['flat_fee_cents' => 250000])->save();
        $owner = User::where('email', 'owner@demo.test')->first();
        Auth::setUser($owner); // the invoice actions run as someone, like a real request
        $invoice = app(IssueInvoice::class)->handle(app(CreateInvoiceDraft::class)->handle($plan, $owner), $owner);
        // Backdated to when the plan was signed, half paid, so "Who owes what" has an overdue balance.
        $invoice->forceFill([
            'issued_on' => BusinessDate::now()->subMonths(4)->toDateString(),
            'due_on' => BusinessDate::now()->subMonths(4)->addDays(30)->toDateString(),
        ])->save();
        app(RecordPayment::class)->handle($invoice, $owner, [
            'received_on' => BusinessDate::now()->subMonths(3)->toDateString(),
            'amount_cents' => 125000,
            'method' => 'check',
            'reference' => 'Check #2201',
        ]);
        Auth::forgetUser();
    }

    private function expense(Matter $matter, int $daysAgo, string $description, int $cents, bool $passThrough = false): void
    {
        $expense = new Expense(['incurred_on' => BusinessDate::now()->subDays($daysAgo)->toDateString(), 'description' => $description, 'amount_cents' => $cents, 'pass_through' => $passThrough]);
        $expense->matter_id = $matter->id;
        $expense->firm_id = $matter->firm_id;
        $expense->save();
    }

    private function rateTier(int $firmId, string $name, int $cents, bool $default = false): RateTier
    {
        $tier = new RateTier(['name' => $name, 'hourly_rate_cents' => $cents]);
        $tier->firm_id = $firmId;
        $tier->is_default = $default;
        $tier->save();

        return $tier;
    }

    private function time(Matter $matter, User $user, int $daysAgo, int $minutes, string $description, RateTier $tier, bool $billable = true): void
    {
        $entry = new TimeEntry(['worked_on' => BusinessDate::now()->subDays($daysAgo)->toDateString(), 'minutes' => $minutes, 'description' => $description, 'billable' => $billable]);
        $entry->matter_id = $matter->id;
        $entry->user_id = $user->id;
        $entry->firm_id = $matter->firm_id;
        $entry->rate_cents = $tier->hourly_rate_cents;
        $entry->save();
    }

    /** @param  array<string, mixed>  $attributes */
    private function event(Matter $matter, array $attributes): void
    {
        $event = new Event($attributes);
        $event->matter_id = $matter->id;
        $event->firm_id = $matter->firm_id;
        $event->save();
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
