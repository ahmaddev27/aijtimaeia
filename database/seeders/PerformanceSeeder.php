<?php

namespace Database\Seeders;

use App\Models\User;
use Database\Seeders\Performance\ArabicNameGenerator;
use Database\Seeders\Performance\CaseStudyRowGenerator;
use Database\Seeders\Performance\FakeIdGenerator;
use Database\Seeders\Performance\LookupSeeder;
use Database\Seeders\Performance\LookupSet;
use Database\Seeders\Performance\PersonRowGenerator;
use Database\Seeders\Performance\PersonSnapshotRow;
use Faker\Factory;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Production-sized fake data for measuring the performance targets (NFR-PERF-02).
 * Run explicitly: php artisan db:seed --class=PerformanceSeeder. It is not part of DatabaseSeeder.
 *
 * Independent parts: lookups, persons (with roles), case studies.
 */
class PerformanceSeeder extends Seeder
{
    public const DEFAULT_COUNT = 100_000;

    public const BATCH_SIZE = 1000;

    private const FAKER_SEED = 20260101;

    public const DEFAULT_CASE_STUDY_COUNT = 20_000;

    private int $count = self::DEFAULT_COUNT;

    private ?int $caseStudyCount = null;

    public function withCount(int $count): static
    {
        $this->count = max(1, $count);

        return $this;
    }

    public function withCaseStudyCount(int $count): static
    {
        $this->caseStudyCount = max(0, $count);

        return $this;
    }

    public function run(): void
    {
        $this->guardEnvironment();

        $lookups = (new LookupSeeder)->seed();
        $this->seedPersons($lookups);
        $this->seedCaseStudies();
    }

    /** Persons are written with explicit ids, so it only runs on an empty table: it must never mix with real data. */
    private function guardEnvironment(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('لا يمكن تشغيل بذر الأداء في بيئة الإنتاج لأنه يُنشئ بيانات وهمية.');
        }

        if (DB::table('persons')->exists()) {
            throw new RuntimeException('جدول الهيكل ليس فارغاً. شغّل بذر الأداء على قاعدة بيانات فارغة فقط.');
        }
    }

    private function seedPersons(LookupSet $lookups): void
    {
        $faker = Factory::create('ar_SA');
        $faker->seed(self::FAKER_SEED);
        $generator = new PersonRowGenerator($faker, $lookups, new FakeIdGenerator($faker), new ArabicNameGenerator($faker), now());

        for ($first = 1; $first <= $this->count; $first += self::BATCH_SIZE) {
            $last = min($first + self::BATCH_SIZE - 1, $this->count);
            $this->writeBatch($generator, $first, $last);
        }

        $this->command?->info("تم إنشاء {$this->count} شخص وهمي.");
    }

    private function writeBatch(PersonRowGenerator $generator, int $first, int $last): void
    {
        $persons = array_map($generator->person(...), range($first, $last));
        $roles = array_merge(...array_map($generator->roles(...), $persons));

        DB::transaction(function () use ($persons, $roles) {
            DB::table('persons')->upsert($persons, ['id'], array_diff(array_keys($persons[0]), ['id']));
            if ($roles !== []) {
                DB::table('person_roles')->insertOrIgnore($roles);
            }
        });
    }

    private function seedCaseStudies(): void
    {
        $total = $this->caseStudyTotal();
        if ($total === 0) {
            return;
        }

        $generator = new CaseStudyRowGenerator($this->snapshotRow(), $this->count, $this->seedUser()->id);

        for ($first = 0; $first < $total; $first += self::BATCH_SIZE) {
            $indexes = range($first, min($first + self::BATCH_SIZE, $total) - 1);
            $persons = $this->personsFor($generator, $indexes);
            DB::table('case_studies')->insert(array_map(
                fn (int $index): array => $generator->row($index, $persons[$generator->personIdFor($index)]),
                $indexes,
            ));
        }

        $this->storeSequences($generator->lastNumbers());
        $this->command?->info("تم إنشاء {$total} دراسة حالة وهمية.");
    }

    /** The full 100K run gets the 20K studies; a smaller run keeps the same one-in-five ratio. */
    private function caseStudyTotal(): int
    {
        return $this->caseStudyCount ?? ($this->count === self::DEFAULT_COUNT
            ? self::DEFAULT_CASE_STUDY_COUNT
            : intdiv($this->count, 5));
    }

    /**
     * One query per batch: the persons of these indexes, keyed by id.
     *
     * @param  list<int>  $indexes
     * @return array<int, array<string, mixed>>
     */
    private function personsFor(CaseStudyRowGenerator $generator, array $indexes): array
    {
        $ids = array_values(array_unique(array_map($generator->personIdFor(...), $indexes)));

        return DB::table('persons')->whereIn('id', $ids)->get(PersonSnapshotRow::COLUMNS)
            ->mapWithKeys(fn (object $row): array => [(int) $row->id => (array) $row])
            ->all();
    }

    private function snapshotRow(): PersonSnapshotRow
    {
        $names = fn (string $table): array => DB::table($table)->pluck('name', 'id')->all();

        return new PersonSnapshotRow($names('governorates'), $names('sectors'), $names('regions'), $names('org_tasks'));
    }

    /** The author of the seeded studies, so the pages show a creator. Inactive and without 2FA exemption: it never logs in, even if an admin resets its password. */
    private function seedUser(): User
    {
        $user = User::withTrashed()->firstOrNew(['username' => 'perfseed']);
        $user->forceFill([
            'name' => 'مستخدم بذر الأداء',
            'password' => $user->exists ? $user->password : Str::random(40),
            'is_active' => false,
            'two_factor_exempt' => false,
            'must_change_password' => false,
            'deleted_at' => null,
        ])->save();

        return $user;
    }

    /** The next real save must continue after the seeded numbers instead of colliding with them.
     *
     * @param  array<int, int>  $lastNumbers  year => last number
     */
    private function storeSequences(array $lastNumbers): void
    {
        foreach ($lastNumbers as $year => $last) {
            DB::table('document_sequences')->updateOrInsert(
                ['name' => 'case_study_outgoing', 'year' => $year],
                ['last_number' => $last, 'updated_at' => now(), 'created_at' => now()],
            );
        }
    }
}
