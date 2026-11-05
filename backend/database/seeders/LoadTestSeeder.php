<?php

namespace Database\Seeders;

use App\Actions\ApplyDeadlineRules;
use App\Actions\MoveMatterToStage;
use App\Enums\ParticipantRole;
use App\Enums\PayerType;
use App\Enums\PracticeArea;
use App\Enums\Role;
use App\Enums\TriggerDate;
use App\Models\Deadline;
use App\Models\Firm;
use App\Models\Matter;
use App\Models\MatterKeyDate;
use App\Models\Stage;
use App\Models\User;
use App\Support\BusinessDate;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * A big, busy, entirely fictional firm for performance testing (M7, PRD §11:
 * "a firm with 2,000 matters"). Run it with `php artisan perf:seed`.
 *
 * Matters go through the real actions (stages, deadline rules, key dates) so the
 * deadlines look like real ones. The high-volume rows (contacts, tasks, time,
 * documents) are bulk-inserted: realistic shape, without waiting all day.
 * Random but repeatable: the same seed number gives the same firm.
 */
class LoadTestSeeder extends Seeder
{
    public const OWNER_EMAIL = 'owner@load.test';

    public const PASSWORD = 'load-test-password-123';

    /** About a quarter of a firm's matters are open at any time; the rest are history. */
    public const OPEN_SHARE = 0.25;

    private const FIRST_NAMES = ['Ana', 'Ben', 'Carla', 'Dev', 'Elif', 'Femi', 'Gwen', 'Hiro', 'Ines', 'Jon', 'Kai', 'Lena', 'Mo', 'Nia', 'Omar', 'Pia', 'Quinn', 'Rafa', 'Sana', 'Theo', 'Uma', 'Vic', 'Wen', 'Yara', 'Zed'];

    private const LAST_NAMES = ['Abbott', 'Brennan', 'Castillo', 'Dubois', 'Ekwueme', 'Fitzgerald', 'Gallagher', 'Haddad', 'Ivanova', 'Jansen', 'Kowalski', 'Lindqvist', 'Moreau', 'Nakamura', 'Oduya', 'Petrov', 'Quintero', 'Rahman', 'Santos', 'Tanaka', 'Ueda', 'Varga', 'Whitfield', 'Xu', 'Yilmaz', 'Zielinski'];

    private const TASKS = ['Call the client', 'Draft the petition', 'Request medical records', 'File the bond', 'Send the engagement letter', 'Prepare the inventory', 'Review the will', 'Schedule the signing', 'Serve notice on heirs', 'Order a certified copy'];

    private const DOCUMENTS = ['Engagement letter', 'Petition', 'Medical certificate', 'Bond', 'Inventory', 'Will (signed)', 'Death certificate', 'Decree', 'Notice of appearance', 'Care plan'];

    public function __construct(private int $matters = 2000, private int $seed = 2026) {}

    public function run(): void
    {
        mt_srand($this->seed);
        $today = CarbonImmutable::parse(BusinessDate::today());

        $firm = Firm::create(['name' => 'Load Test Law Office']);
        $users = $this->users($firm);
        Auth::setUser($users[0]); // act as the owner, so the firm filters work exactly as in the app

        $contactIds = $this->contacts($firm, (int) ($this->matters * 2));
        $tierId = DB::table('rate_tiers')->insertGetId(['firm_id' => $firm->id, 'name' => 'Standard', 'hourly_rate_cents' => 30000, 'is_default' => true, 'created_at' => now(), 'updated_at' => now()]);

        $areas = [PracticeArea::EstatePlanning, PracticeArea::Probate, PracticeArea::Guardianship, PracticeArea::MentalHealth];
        $payers = PayerType::cases();
        $lawyers = array_slice($users, 0, 4);

        for ($i = 0; $i < $this->matters; $i++) {
            $area = $areas[$i % count($areas)];
            $isOpen = mt_rand() / mt_getrandmax() < self::OPEN_SHARE;
            $openedOn = $today->subDays(mt_rand($isOpen ? 1 : 120, $isOpen ? 365 : 365 * 6));
            $client = $contactIds[array_rand($contactIds)];

            $matter = new Matter([
                'title' => sprintf('%s — %s', $area->label(), $this->name($client)),
                'practice_area' => $area,
                'payer_type' => $payers[array_rand($payers)],
                'opened_on' => $openedOn->toDateString(),
                'responsible_user_id' => $lawyers[array_rand($lawyers)]->id,
                'docket_number' => $area === PracticeArea::EstatePlanning ? null : sprintf('NO%02dP%04d%s', $openedOn->format('y'), mt_rand(1, 9999), ['EA', 'GD', 'CM', 'PM'][$i % 4]),
            ]);
            $matter->firm_id = $firm->id;
            $matter->rate_tier_id = $tierId;
            $matter->save(); // enters its first stage: real deadlines from the real rules

            $this->participants($matter, $client, $contactIds);

            if ($isOpen) {
                $this->progress($matter, $today);
            } else {
                $closedOn = $openedOn->addDays(mt_rand(30, 400));
                $matter->forceFill(['status' => Matter::STATUS_CLOSED, 'closed_on' => min($closedOn, $today)->toDateString(), 'closing_reason' => 'Completed'])->save();
            }

            $this->bulk($matter, $users, $tierId, $isOpen, $today);
        }

        DB::statement('ANALYZE'); // fresh table statistics, so Postgres plans queries for the real sizes
    }

    /** @return list<User> owner, 3 lawyers, 2 paralegals */
    private function users(Firm $firm): array
    {
        $people = [
            ['Robin Owner', self::OWNER_EMAIL, Role::Owner],
            ['Lee Lawyer', 'lawyer1@load.test', Role::Lawyer],
            ['Kim Lawyer', 'lawyer2@load.test', Role::Lawyer],
            ['Ash Lawyer', 'lawyer3@load.test', Role::Lawyer],
            ['Pat Paralegal', 'paralegal1@load.test', Role::Paralegal],
            ['Sky Paralegal', 'paralegal2@load.test', Role::Paralegal],
        ];
        $password = Hash::make(self::PASSWORD);

        return array_map(function (array $person) use ($firm, $password) {
            [$name, $email, $role] = $person;
            $user = User::create(['name' => $name, 'email' => $email, 'password' => $password, 'current_firm_id' => $firm->id]);
            $firm->memberships()->create(['user_id' => $user->id, 'role' => $role]);

            return $user;
        }, $people);
    }

    /** @return list<int> */
    private function contacts(Firm $firm, int $count): array
    {
        $rows = [];
        for ($i = 0; $i < $count; $i++) {
            $first = self::FIRST_NAMES[array_rand(self::FIRST_NAMES)];
            $last = self::LAST_NAMES[array_rand(self::LAST_NAMES)];
            $rows[] = [
                'firm_id' => $firm->id, 'type' => 'person', 'first_name' => $first, 'last_name' => $last,
                'display_name' => "{$first} {$last}", 'aliases' => '[]',
                'email' => strtolower("{$first}.{$last}.{$i}@example.test"),
                'city' => ['Boston', 'Quincy', 'Worcester', 'Newton', 'Canton'][$i % 5], 'state' => 'MA',
                'created_at' => now(), 'updated_at' => now(),
            ];
        }
        foreach (array_chunk($rows, 1000) as $chunk) {
            DB::table('contacts')->insert($chunk);
        }

        return DB::table('contacts')->where('firm_id', $firm->id)->pluck('id')->all();
    }

    private function name(int $contactId): string
    {
        return (string) DB::table('contacts')->where('id', $contactId)->value('display_name');
    }

    /** @param list<int> $contactIds */
    private function participants(Matter $matter, int $client, array $contactIds): void
    {
        $rows = [['contact_id' => $client, 'role' => ParticipantRole::Client->value]];
        foreach (array_rand(array_flip($contactIds), 2) as $other) {
            $rows[] = ['contact_id' => $other, 'role' => ParticipantRole::FamilyMember->value];
        }
        DB::table('matter_participants')->insertOrIgnore(array_map(fn (array $row) => $row + [
            'firm_id' => $matter->firm_id, 'matter_id' => $matter->id, 'created_at' => now(), 'updated_at' => now(),
        ], $rows));
    }

    /** An open matter moves a few stages along and gets its key dates, like a real case in progress. */
    private function progress(Matter $matter, CarbonImmutable $today): void
    {
        $stages = Stage::forArea($matter->practice_area)->get();
        $target = $stages[mt_rand(0, max(0, min(3, $stages->count() - 1)))];
        if ($target->id !== $matter->stage_id) {
            app(MoveMatterToStage::class)->handle($matter, $target, null);
        }

        // Fill in the dates the deadlines are waiting for.
        $waiting = Deadline::where('matter_id', $matter->id)->whereNull('computed_on')->pluck('trigger')->unique();
        foreach ($waiting as $trigger) {
            $trigger = $trigger instanceof TriggerDate ? $trigger : TriggerDate::from($trigger);
            $keyDate = new MatterKeyDate(['matter_id' => $matter->id, 'key' => $trigger, 'date' => $today->subDays(mt_rand(0, 90))->toDateString()]);
            $keyDate->firm_id = $matter->firm_id;
            $keyDate->save();
            app(ApplyDeadlineRules::class)->keyDateChanged($matter, $trigger, null);
        }
    }

    /** @param list<User> $users */
    private function bulk(Matter $matter, array $users, int $tierId, bool $isOpen, CarbonImmutable $today): void
    {
        $now = now();
        $openedOn = CarbonImmutable::parse($matter->opened_on);
        $base = ['firm_id' => $matter->firm_id, 'matter_id' => $matter->id];

        $tasks = [];
        foreach (range(1, $isOpen ? 6 : 4) as $n) {
            $done = ! $isOpen || $n <= 3;
            $tasks[] = $base + [
                'title' => self::TASKS[array_rand(self::TASKS)],
                'due_on' => $isOpen ? $today->addDays(mt_rand(-20, 60))->toDateString() : $openedOn->addDays(mt_rand(1, 60))->toDateString(),
                'assigned_to' => $users[array_rand($users)]->id, 'created_by' => $users[0]->id,
                'completed_at' => $done ? $now : null, 'completed_by' => $done ? $users[0]->id : null,
                'created_at' => $now, 'updated_at' => $now,
            ];
        }
        DB::table('tasks')->insert($tasks);

        // Spread over the matter's life so far (at most a year), like real time sheets.
        $workDays = max(0, min(365, (int) $openedOn->diffInDays($today)));
        $time = [];
        foreach (range(1, $isOpen ? 15 : 10) as $n) {
            $time[] = $base + [
                'user_id' => $users[mt_rand(0, 3)]->id,
                'worked_on' => $openedOn->addDays(mt_rand(0, $workDays))->toDateString(),
                'minutes' => mt_rand(1, 12) * 6, 'description' => 'Work on the file', 'billable' => true,
                'rate_cents' => 30000, 'created_at' => $now, 'updated_at' => $now,
            ];
        }
        DB::table('time_entries')->insert($time);

        foreach (array_rand(array_flip(self::DOCUMENTS), $isOpen ? 4 : 3) as $name) {
            $documentId = DB::table('documents')->insertGetId($base + ['name' => $name, 'created_by' => $users[0]->id, 'created_at' => $now, 'updated_at' => $now]);
            DB::table('document_versions')->insert([
                'firm_id' => $matter->firm_id, 'document_id' => $documentId, 'version' => 1, 'disk' => 'documents',
                'path' => "load-test/{$documentId}.pdf", 'original_name' => "{$name}.pdf", 'mime_type' => 'application/pdf',
                'size' => mt_rand(20_000, 2_000_000), 'sha256' => hash('sha256', (string) $documentId), 'uploaded_by' => $users[0]->id, 'created_at' => $now,
            ]);
        }

        if ($isOpen && mt_rand(0, 2) === 0) {
            DB::table('events')->insert($base + [
                'kind' => 'hearing', 'title' => 'Hearing', 'date' => $today->addDays(mt_rand(0, 30))->toDateString(),
                'starts_at' => '09:30:00', 'location' => 'Norfolk Probate and Family Court', 'created_by' => $users[0]->id,
                'created_at' => $now, 'updated_at' => $now,
            ]);
        }
    }
}
