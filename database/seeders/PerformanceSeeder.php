<?php

namespace Database\Seeders;

use Database\Seeders\Performance\ArabicNameGenerator;
use Database\Seeders\Performance\FakeIdGenerator;
use Database\Seeders\Performance\LookupSeeder;
use Database\Seeders\Performance\LookupSet;
use Database\Seeders\Performance\PersonRowGenerator;
use Faker\Factory;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * Production-sized fake data for measuring the performance targets (NFR-PERF-02).
 * Run explicitly: php artisan db:seed --class=PerformanceSeeder. It is not part of DatabaseSeeder.
 *
 * Independent parts: lookups, persons (with roles), case studies (hook, finished in M5-01).
 */
class PerformanceSeeder extends Seeder
{
    public const DEFAULT_COUNT = 100_000;

    public const BATCH_SIZE = 1000;

    private const FAKER_SEED = 20260101;

    private int $count = self::DEFAULT_COUNT;

    public function withCount(int $count): static
    {
        $this->count = max(1, $count);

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
            throw new RuntimeException('جدول الأشخاص ليس فارغاً. شغّل بذر الأداء على قاعدة بيانات فارغة فقط.');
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

    /** Hook: the 20K case studies are added in M5-01, once the case_studies table exists. */
    protected function seedCaseStudies(): void
    {
        if (! Schema::hasTable('case_studies')) {
            $this->command?->warn('جدول دراسات الحالة غير موجود بعد، تم تخطي بذر دراسات الحالة (M5-01).');
        }
    }
}
