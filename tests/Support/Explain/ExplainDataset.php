<?php

namespace Tests\Support\Explain;

use App\Models\User;
use App\Support\ArabicNormalizer;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PDO;
use Tests\Support\FakeNationalId;
use Tests\Support\FakePhone;

/**
 * Fake data volume for the EXPLAIN tests (DATA_MODEL 7: the optimizer only picks an index on a realistic table).
 *
 * The rows are committed, not rolled back, because ANALYZE TABLE ends any transaction. Each test file seeds what it
 * needs once and calls purge() in afterAll, so the shared test database is empty again for the other suites.
 * Probe values (an id, a phone, a name word) are read back from the seeded rows, so no literal fake value is needed.
 */
final class ExplainDataset
{
    public const PERSONS = 6000;

    private const GOVERNORATES = 12;

    private const SECTORS_PER_GOVERNORATE = 4;

    private const REGIONS_PER_SECTOR = 4;

    private const TASKS = 30;

    private const COMMITTEES = 20;

    private const ROLES = 3000;

    private const SOURCE_RECORDS = 6000;

    private const REVIEWS = 3000;

    private const RUNS = 200;

    private const CASE_STUDIES = 6000;

    private const ALIASES = 1000;

    private const CASE_STUDY_IMPORTS = 1000;

    /** Tables emptied by purge(), children first. */
    private const TABLES = [
        'case_studies', 'case_study_imports', 'data_reviews', 'source_records', 'import_runs', 'person_roles', 'persons',
        'lookup_aliases', 'regions', 'sectors', 'governorates', 'org_tasks', 'committees',
    ];

    private const NAME_LETTERS = ['ب', 'ت', 'ث', 'ج', 'ح', 'خ', 'د', 'ر', 'ز', 'س', 'ش', 'ص', 'ط', 'ع', 'غ', 'ف', 'ق', 'ك', 'ل', 'م', 'ن', 'ه'];

    private static ?self $current = null;

    private static ?PDO $pdo = null;

    /** @var list<int> */
    public array $userIds = [];

    /** @var array<string, mixed> Probe values taken from the seeded rows. */
    public array $probe = [];

    public static function seeded(): self
    {
        if (self::$current === null) {
            self::$pdo = DB::connection()->getPdo();
            self::ensureSchema();
            self::truncateAll(self::$pdo, []); // leftovers of an aborted run
            self::$current = (new self)->seed();
        }

        return self::$current;
    }

    /** Only the reference tables and aliases, for the files that do not need the large tables. */
    public static function reference(): self
    {
        if (self::$current === null) {
            self::$pdo = DB::connection()->getPdo();
            self::ensureSchema();
            self::truncateAll(self::$pdo, []); // leftovers of an aborted run
            self::$current = (new self)->seedReference();
            self::analyze();
        }

        return self::$current;
    }

    public static function purge(): void
    {
        if (self::$pdo === null) {
            return;
        }

        self::truncateAll(self::$pdo, self::$current?->userIds ?? []);
        self::$current = null;
        self::$pdo = null;
    }

    /**
     * @param  list<int>  $userIds
     */
    private static function truncateAll(PDO $pdo, array $userIds): void
    {
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        foreach (self::TABLES as $table) {
            $pdo->exec("TRUNCATE TABLE {$table}");
        }
        if ($userIds !== []) {
            $pdo->exec('DELETE FROM users WHERE id IN ('.implode(',', array_map('intval', $userIds)).')');
        }
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
    }

    /** All indexes of the covered tables except the primary keys: [table => [index, ...]]. */
    public static function coveredIndexes(): array
    {
        $rows = DB::select(
            'select table_name as t, index_name as i from information_schema.statistics
             where table_schema = database() and table_name in ('.implode(',', array_fill(0, count(self::TABLES), '?')).')
               and index_name <> ? group by table_name, index_name',
            [...self::TABLES, 'PRIMARY'],
        );

        $indexes = [];
        foreach ($rows as $row) {
            $indexes[$row->t][] = $row->i;
        }

        return $indexes;
    }

    public static function ensureSchema(): void
    {
        if (! Schema::hasTable('persons') || ! Schema::hasTable('users')) {
            Artisan::call('migrate', ['--force' => true]);
        }
    }

    private function seed(): self
    {
        // One transaction: a commit per 1000-row chunk dominates the time on a slow disk.
        DB::transaction(function () {
            $this->seedReference();
            $this->seedPersons();
            $this->seedRoles();
            $this->seedImportRuns();
            $this->seedSourceRecords();
            $this->seedReviews();
            $this->seedCaseStudyImports();
            $this->seedCaseStudies();
        });
        self::analyze();

        return $this;
    }

    private static function analyze(): void
    {
        foreach (self::TABLES as $table) {
            DB::statement("ANALYZE TABLE {$table}");
        }
    }

    private function seedReference(): self
    {
        $this->seedUsers();
        $this->insert('governorates', $this->nameRows(self::GOVERNORATES, 'g'));
        $this->insert('org_tasks', $this->nameRows(self::TASKS, 't', ['is_active' => true]));
        $this->insert('committees', $this->nameRows(self::COMMITTEES, 'c', ['is_active' => true]));
        $this->insert('sectors', $this->childRows(self::GOVERNORATES, self::SECTORS_PER_GOVERNORATE, 'governorate_id', 's'));
        $sectors = self::GOVERNORATES * self::SECTORS_PER_GOVERNORATE;
        $this->insert('regions', $this->childRows($sectors, self::REGIONS_PER_SECTOR, 'sector_id', 'r'));
        $this->insert('lookup_aliases', $this->aliasRows());
        $this->probe['governorate_name'] = 'g1';
        $this->probe['sector_name'] = 's1';
        $this->probe['region_name'] = 'r1';

        return $this;
    }

    private function seedUsers(): void
    {
        $this->userIds = User::factory()->count(5)->create()->pluck('id')->all();
    }

    private function seedPersons(): void
    {
        $sectors = self::GOVERNORATES * self::SECTORS_PER_GOVERNORATE;
        $nationalIds = [];
        $rows = [];
        for ($i = 1; $i <= self::PERSONS; $i++) {
            $rows[] = $this->personRow($i, $sectors, $nationalIds);
        }
        $this->insert('persons', $rows);

        $this->probe['person_id'] = 777;
        $this->probe['national_id'] = $rows[776]['national_id'];
        $this->probe['phone'] = $rows[776]['phone_primary'];
        $this->probe['phone_secondary'] = $rows[776]['phone_secondary'];
        $this->probe['name_word'] = $this->rareWord($rows[776]['search_name']);
        $this->probe['short_word'] = mb_substr($this->rareWord($rows[776]['search_name']), 0, 2);
        $this->probe['common_word'] = explode(' ', $rows[776]['search_name'])[0];
    }

    /**
     * @param  array<string, true>  $nationalIds
     * @return array<string, mixed>
     */
    private function personRow(int $i, int $sectors, array &$nationalIds): array
    {
        do {
            $nationalId = FakeNationalId::withChecksum();
        } while (isset($nationalIds[$nationalId]));
        $nationalIds[$nationalId] = true;

        $sector = $i % $sectors + 1;
        $name = $this->fakeName($i);
        $createdBy = $i % 20 === 0 ? $this->userIds[$i % 5] : null;
        $statuses = ['invalid_checksum', 'invalid_format', 'missing'];

        return [
            'national_id' => $nationalId,
            'id_status' => $i % 33 === 0 ? $statuses[$i % 3] : 'valid',
            'full_name' => $name,
            'search_name' => ArabicNormalizer::forSearch($name),
            'phone_primary' => FakePhone::local(),
            'phone_secondary' => $i % 3 === 0 ? FakePhone::local() : null,
            'governorate_id' => intdiv($sector - 1, self::SECTORS_PER_GOVERNORATE) + 1,
            'sector_id' => $sector,
            'region_id' => ($sector - 1) * self::REGIONS_PER_SECTOR + $i % self::REGIONS_PER_SECTOR + 1,
            'org_task_id' => $i % self::TASKS + 1,
            'is_verified' => 0,
            'is_leadership' => $i % 25 === 0 ? 1 : 0,
            'in_allowance_list' => $i % 12 === 0 ? 1 : 0,
            'source' => 'import',
            'created_by' => $createdBy,
            'updated_by' => $createdBy,
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }

    private function seedRoles(): void
    {
        $rows = [];
        for ($i = 1; $i <= self::ROLES; $i++) {
            $rows[] = [
                'person_id' => $i * 2,
                'source' => 'main',
                'title' => 't'.$i,
                'title_normalized' => 't'.$i,
                'org_task_id' => $i % self::TASKS + 1,
                'committee_id' => $i % self::COMMITTEES + 1,
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }
        $this->insert('person_roles', $rows);
        $this->probe['role_person_id'] = 2 * 500;
    }

    private function seedImportRuns(): void
    {
        $rows = [];
        for ($i = 1; $i <= self::RUNS; $i++) {
            $rows[] = [
                'status' => $i === 1 ? 'running' : 'completed',
                'started_by' => $i % 10 === 0 ? $this->userIds[$i % 5] : null,
                'files' => '[]',
                'started_at' => now()->subMinutes($i),
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }
        $this->insert('import_runs', $rows);
    }

    private function seedSourceRecords(): void
    {
        $rows = [];
        for ($i = 1; $i <= self::SOURCE_RECORDS; $i++) {
            $rows[] = [
                'import_run_id' => $i % self::RUNS + 1,
                'source' => 'main',
                'source_file' => 'f.xlsx',
                'sheet_name' => 'sheet'.intdiv($i, 1000),
                'row_number' => $i % 1000 + 1,
                'row_hash' => hash('sha256', 'row'.$i),
                'raw_data' => '{}',
                'outcome' => 'created',
                'person_id' => $i,
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }
        $this->insert('source_records', $rows);
        $this->probe['row_hash'] = hash('sha256', 'row500');
        $this->probe['source_sheet'] = 'sheet0';
        $this->probe['source_row'] = 501;
    }

    private function seedReviews(): void
    {
        $types = ['name_conflict', 'phone_conflict', 'invalid_id', 'missing_id'];
        $rows = [];
        for ($i = 1; $i <= self::REVIEWS; $i++) {
            $rows[] = [
                'type' => $types[$i % 4],
                'status' => $i % 20 === 0 ? 'open' : 'resolved',
                'person_id' => $i,
                'import_run_id' => $i % self::RUNS + 1,
                'source_record_id' => $i,
                'review_key' => sha1('review'.$i),
                'resolved_by' => $i % 20 === 0 ? null : $this->userIds[$i % 5],
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }
        $this->insert('data_reviews', $rows);
        $this->probe['review_key'] = sha1('review500');
    }

    /** One row per imported file; only a handful belong to the probe user, so the user index is the cheap way in. */
    private function seedCaseStudyImports(): void
    {
        $rows = [];
        for ($i = 1; $i <= self::CASE_STUDY_IMPORTS; $i++) {
            $rows[] = [
                'user_id' => $i <= 5 ? $this->userIds[4] : null,
                'file_sha256' => hash('sha256', 'import'.$i),
                'rows_count' => 50,
                'created_at' => now()->subSeconds($i),
            ];
        }
        $this->insert('case_study_imports', $rows);

        $this->probe['case_study_import_user_id'] = $this->userIds[4];
        $this->probe['case_study_import_hash'] = hash('sha256', 'import7');
    }

    private function seedCaseStudies(): void
    {
        $rows = [];
        for ($i = 1; $i <= self::CASE_STUDIES; $i++) {
            $rows[] = $this->caseStudyRow($i);
        }
        $this->insert('case_studies', $rows);

        $this->probe['case_study_person_id'] = 778;
        $this->probe['case_study_number'] = 777;
        $this->probe['case_study_user_id'] = $this->userIds[777 % 5];
        $this->probe['case_study_governorate_id'] = 777 % self::GOVERNORATES + 1;
        $this->probe['case_study_sender_committee_id'] = 3 % self::COMMITTEES + 1;
        $this->probe['case_study_import_id'] = 19;
    }

    /** @return array<string, mixed> */
    private function caseStudyRow(int $i): array
    {
        $status = ['pending', 'pending', 'pending', 'disbursed', 'rejected'][$i % 5];
        $user = $this->userIds[$i % 5];
        $day = now()->startOfYear()->addDays($i % 300);

        return [
            'person_id' => $i % self::PERSONS + 1,
            'outgoing_number' => $i,
            'outgoing_year' => 2026,
            'letter_date' => $day->toDateString(),
            'person_snapshot' => '{}',
            'governorate_id' => $i % self::GOVERNORATES + 1,
            'sender_type' => $i % 3 === 0 ? 'committee' : ($i % 50 === 1 ? 'other' : null),
            'sender_committee_id' => $i % 3 === 0 ? $i % self::COMMITTEES + 1 : null,
            'sender_name' => $i % 3 === 0 || $i % 50 === 1 ? 's' : null,
            'import_id' => $i % 10 === 0 ? intdiv($i, 10) % 20 + 1 : null,
            'family_size' => $i % 9 + 1,
            'housing_type' => 'owned',
            'case_description' => 'd',
            'amount' => $status === 'disbursed' ? $i % 500 + 10 : null,
            'currency' => $status === 'disbursed' ? ($i % 2 === 0 ? 'USD' : 'ILS') : null,
            'status' => $status,
            'disbursed_at' => $status === 'disbursed' ? $day : null,
            'disbursed_by' => $status === 'disbursed' ? $user : null,
            'rejected_at' => $status === 'rejected' ? $day : null,
            'rejected_by' => $status === 'rejected' ? $user : null,
            'rejection_reason' => $status === 'rejected' ? 'r' : null,
            'created_by' => $user,
            'updated_by' => $i % 4 === 0 ? $user : null,
            'created_at' => now()->subSeconds($i),
            'updated_at' => now(),
        ];
    }

    /** @return list<array<string, mixed>> */
    private function aliasRows(): array
    {
        $rows = [];
        for ($i = 1; $i <= self::ALIASES; $i++) {
            $rows[] = [
                'type' => ['governorate', 'sector', 'region', 'task'][$i % 4],
                'scope_id' => $i % 7,
                'alias' => 'a'.$i,
                'alias_normalized' => 'a'.$i,
                'target_id' => $i % 50 + 1,
                'created_by' => $i % 20 === 0 ? $this->userIds[$i % 5] : null,
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }
        $this->probe['alias'] = ['type' => 'governorate', 'scope_id' => 4, 'alias_normalized' => 'a4'];

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return list<array<string, mixed>>
     */
    private function nameRows(int $count, string $prefix, array $extra = []): array
    {
        $rows = [];
        for ($i = 1; $i <= $count; $i++) {
            $rows[] = ['name' => $prefix.$i, 'name_normalized' => $prefix.$i, 'created_at' => now(), 'updated_at' => now(), ...$extra];
        }

        return $rows;
    }

    /** @return list<array<string, mixed>> */
    private function childRows(int $parents, int $perParent, string $parentColumn, string $prefix): array
    {
        $rows = [];
        for ($parent = 1; $parent <= $parents; $parent++) {
            for ($i = 1; $i <= $perParent; $i++) {
                $name = $prefix.(($parent - 1) * $perParent + $i);
                $rows[] = [$parentColumn => $parent, 'name' => $name, 'name_normalized' => $name, 'created_at' => now(), 'updated_at' => now()];
            }
        }

        return $rows;
    }

    private function fakeName(int $i): string
    {
        $letters = self::NAME_LETTERS;
        $count = count($letters);
        $word = $letters[$i % $count].$letters[intdiv($i, $count) % $count].$letters[intdiv($i, $count ** 2) % $count].$letters[intdiv($i, $count ** 3) % $count].'ا';

        return 'محمد '.$letters[$i % 7].'ن '.$word;
    }

    private function rareWord(string $searchName): string
    {
        $words = explode(' ', $searchName);

        return end($words);
    }

    /** @param  list<array<string, mixed>>  $rows */
    private function insert(string $table, array $rows): void
    {
        foreach (array_chunk($rows, 1000) as $chunk) {
            DB::table($table)->insert($chunk);
        }
    }
}
