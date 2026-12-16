<?php

namespace App\Services\Import;

use App\Enums\ImportRunStatus;
use App\Models\ImportRun;
use App\Services\Persons\PersonOtherNamesService;
use App\Support\ArabicNormalizer;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Writes one batch per transaction with chunked inserts and upserts (docs/DATA_MODEL.md 6.4).
 * `search_name` is computed here because bulk writes skip model observers.
 */
final class DatabasePersonWriter implements PersonWriter
{
    private const CHUNK = 1000;

    private const LOOKUP_TABLES = [
        LookupResolver::GOVERNORATE => ['governorates', null],
        LookupResolver::SECTOR => ['sectors', 'governorate_id'],
        LookupResolver::REGION => ['regions', 'sector_id'],
        LookupResolver::TASK => ['org_tasks', null],
        LookupResolver::COMMITTEE => ['committees', null],
    ];

    private const FILL_COLUMNS = [
        'national_id', 'national_id_raw', 'id_status', 'gender', 'phone_primary', 'phone_secondary', 'governorate_id',
        'sector_id', 'region_id', 'org_task_id', 'is_verified', 'is_leadership', 'in_allowance_list', 'updated_at',
    ];

    private ?int $runId = null;

    public function __construct(private readonly PersonOtherNamesService $otherNames = new PersonOtherNamesService) {}

    /** @var array<int, int> */
    private array $lookupMap = [];

    public function startRun(array $files): void
    {
        $this->runId = ImportRun::query()->create([
            'status' => ImportRunStatus::Running,
            'files' => array_values($files),
            'started_at' => now(),
        ])->id;
    }

    public function flush(ChangeSet $set): array
    {
        $this->lookupMap = [];

        DB::transaction(function () use ($set): void {
            $this->writeLookups($set->lookups);
            $this->writeNewPersons($set->newPersons);
            $this->writeUpdatedPersons(array_values($set->updatedPersons));
            $this->writeRoles($set->roles);
            $this->writeSourceRecords($set);
            $this->refreshOtherNames($set);
            $this->writeReviews($set->reviews);
        });

        return $this->lookupMap;
    }

    public function progress(ImportReport $report): void
    {
        $this->run()->update($report->counters());
    }

    public function persistAliases(array $aliases): void
    {
        $now = now();

        foreach (array_chunk($aliases, self::CHUNK) as $chunk) {
            DB::table('lookup_aliases')->insertOrIgnore(array_map(fn (array $a): array => $a + ['created_at' => $now, 'updated_at' => $now], $chunk));
        }
    }

    public function finish(ImportReport $report): void
    {
        $this->run()->update([...$report->counters(), 'status' => ImportRunStatus::Completed, 'stats' => $report->toArray(), 'finished_at' => now()]);
    }

    public function fail(ImportReport $report, string $message): void
    {
        $this->run()->update([...$report->counters(), 'status' => ImportRunStatus::Failed, 'error_message' => mb_substr($message, 0, 500), 'finished_at' => now()]);
    }

    private function run(): ImportRun
    {
        return ImportRun::query()->findOrFail($this->runId);
    }

    /** @param  list<LookupDraft>  $drafts parents come before children */
    private function writeLookups(array $drafts): void
    {
        $byType = [];

        foreach ($drafts as $draft) {
            $byType[$draft->type][] = $draft;
        }

        foreach (self::LOOKUP_TABLES as $type => [$table, $parentColumn]) {
            foreach (array_chunk($byType[$type] ?? [], self::CHUNK) as $chunk) {
                $this->insertLookups($table, $parentColumn, $chunk);
            }
        }
    }

    /** @param  list<LookupDraft>  $chunk */
    private function insertLookups(string $table, ?string $parentColumn, array $chunk): void
    {
        $now = now();
        $rows = [];

        foreach ($chunk as $draft) {
            $row = ['name' => $draft->name, 'name_normalized' => $draft->normalized, 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now];
            $parentColumn === null || $row[$parentColumn] = $this->real($draft->parentId);
            $rows[] = $row;
        }

        DB::table($table)->insertOrIgnore($rows);
        $columns = array_filter(['id', 'name_normalized', $parentColumn]);
        $found = [];

        foreach (DB::table($table)->whereIn('name_normalized', array_column($rows, 'name_normalized'))->get($columns) as $row) {
            $found[($parentColumn === null ? 0 : (int) $row->{$parentColumn}).'|'.$row->name_normalized] = (int) $row->id;
        }

        foreach ($chunk as $draft) {
            $this->lookupMap[$draft->tempId] = $found[((int) $this->real($draft->parentId)).'|'.$draft->normalized]
                ?? throw new RuntimeException('تعذّر قراءة قيمة مرجعية بعد إنشائها.');
        }
    }

    private function real(?int $id): ?int
    {
        return $id === null ? null : ($this->lookupMap[$id] ?? $id);
    }

    /** @param  list<PersonState>  $persons */
    private function writeNewPersons(array $persons): void
    {
        $withId = array_values(array_filter($persons, fn (PersonState $p): bool => $p->nationalId !== null));
        $withoutId = array_values(array_filter($persons, fn (PersonState $p): bool => $p->nationalId === null));

        foreach (array_chunk($withId, self::CHUNK) as $chunk) {
            DB::table('persons')->insert(array_map($this->personRow(...), $chunk));
            $ids = DB::table('persons')->whereIn('national_id', array_map(fn (PersonState $p): string => (string) $p->nationalId, $chunk))->pluck('id', 'national_id');

            foreach ($chunk as $person) {
                $person->id = (int) ($ids[$person->nationalId] ?? throw new RuntimeException('تعذّر قراءة معرّف شخص بعد إدخاله.'));
            }
        }

        foreach (array_chunk($withoutId, self::CHUNK) as $chunk) {
            $this->insertWithoutId($chunk);
        }

        foreach ($persons as $person) {
            $person->isNew = false;
        }
    }

    /**
     * One multi-row insert gets consecutive ids; the first one is `lastInsertId`.
     *
     * @param  list<PersonState>  $chunk
     */
    private function insertWithoutId(array $chunk): void
    {
        $step = (int) (DB::selectOne('select @@auto_increment_increment as step')->step ?? 1);
        DB::table('persons')->insert(array_map($this->personRow(...), $chunk));
        $first = (int) DB::getPdo()->lastInsertId();

        foreach ($chunk as $index => $person) {
            $person->id = $first + $index * $step;
        }

        $ids = array_map(fn (PersonState $p): int => $p->id, $chunk);
        $matching = DB::table('persons')->whereIn('id', $ids)->whereNull('national_id')->count();
        $matching === count($ids) || throw new RuntimeException('تعذّر تحديد معرّفات أفراد الهيكل المُدخلين دفعة واحدة.');
    }

    /** @return array<string, mixed> */
    private function personRow(PersonState $person): array
    {
        $now = now();

        return [
            'national_id' => $person->nationalId, 'national_id_raw' => $person->nationalIdRaw,
            'id_status' => $person->idStatus->value, 'full_name' => $person->fullName,
            'search_name' => ArabicNormalizer::forSearch($person->fullName), 'gender' => $person->gender,
            'phone_primary' => $person->phonePrimary, 'phone_secondary' => $person->phoneSecondary,
            'governorate_id' => $this->real($person->governorateId), 'sector_id' => $this->real($person->sectorId),
            'region_id' => $this->real($person->regionId), 'org_task_id' => $this->real($person->orgTaskId),
            'is_verified' => (int) $person->isVerified, 'is_leadership' => (int) $person->isLeadership,
            'in_allowance_list' => (int) $person->inAllowance, 'source' => 'import',
            'created_at' => $now, 'updated_at' => $now,
        ];
    }

    /** @param  list<PersonState>  $persons */
    private function writeUpdatedPersons(array $persons): void
    {
        foreach (array_chunk($persons, self::CHUNK) as $chunk) {
            $rows = array_map(fn (PersonState $p): array => ['id' => $p->id, 'full_name' => $p->fullName, 'search_name' => ArabicNormalizer::forSearch($p->fullName)] + $this->personRow($p), $chunk);
            DB::table('persons')->upsert($rows, ['id'], self::FILL_COLUMNS);
        }

        $restored = array_map(fn (PersonState $p): int => $p->id, array_filter($persons, fn (PersonState $p): bool => $p->restored));
        $restored === [] || DB::table('persons')->whereIn('id', $restored)->update(['deleted_at' => null]);
    }

    /** @param  list<RoleDraft>  $roles */
    private function writeRoles(array $roles): void
    {
        $now = now();

        foreach (array_chunk($roles, self::CHUNK) as $chunk) {
            $rows = array_map(fn (RoleDraft $r): array => [
                'person_id' => $r->person->id, 'source' => $r->source->value, 'title' => $r->title,
                'title_normalized' => $r->titleNormalized, 'org_task_id' => $this->real($r->orgTaskId),
                'committee_id' => $this->real($r->committeeId), 'created_at' => $now, 'updated_at' => $now,
            ], $chunk);

            // A role that exists is left as it is: the "update" only rewrites person_id with itself.
            DB::table('person_roles')->upsert($rows, ['person_id', 'source', 'title_normalized'], ['person_id']);
        }
    }

    private function writeSourceRecords(ChangeSet $set): void
    {
        $now = now();

        foreach (array_chunk($set->unchangedRecordIds, self::CHUNK) as $ids) {
            DB::table('source_records')->whereIn('id', $ids)->update(['import_run_id' => $this->runId, 'outcome' => SourceRecordDraft::UNCHANGED, 'updated_at' => $now]);
        }

        foreach (array_chunk($set->sourceRecords, self::CHUNK) as $chunk) {
            $rows = array_map(fn (SourceRecordDraft $d): array => [
                'import_run_id' => $this->runId, 'source' => $d->source->value, 'source_file' => mb_substr($d->sourceFile, 0, 150),
                'sheet_name' => mb_substr($d->sheet, 0, 100), 'row_number' => $d->rowNumber, 'row_hash' => $d->rowHash,
                'raw_data' => json_encode($d->rawCells, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                'outcome' => $d->outcome, 'person_id' => $d->person?->id, 'created_at' => $now, 'updated_at' => $now,
            ], $chunk);

            DB::table('source_records')->upsert($rows, ['source', 'sheet_name', 'row_number'], ['import_run_id', 'source_file', 'row_hash', 'raw_data', 'outcome', 'person_id', 'updated_at']);
        }
    }

    /** A file may spell a person's name differently from the approved one; the search must find that spelling too (#385). */
    private function refreshOtherNames(ChangeSet $set): void
    {
        $ids = array_map(fn (SourceRecordDraft $d): ?int => $d->person?->id, $set->sourceRecords);

        $this->otherNames->refresh(array_values(array_unique(array_filter($ids))));
    }

    /** @param  list<ReviewDraft>  $reviews */
    private function writeReviews(array $reviews): void
    {
        $recordIds = $this->recordIds($reviews);
        $now = now();

        foreach (array_chunk($reviews, self::CHUNK) as $chunk) {
            $rows = array_map(fn (ReviewDraft $r): array => [
                'type' => $r->type->value, 'status' => 'open', 'person_id' => $r->person?->id, 'field' => $r->field,
                'existing_value' => ReviewDraft::clip($r->existingValue), 'incoming_value' => ReviewDraft::clip($r->incomingValue),
                'existing_source' => $r->existingSource?->value, 'incoming_source' => $r->incomingSource->value,
                'import_run_id' => $this->runId,
                'source_record_id' => $recordIds[$r->incomingSource->value.'|'.$r->sheet.'|'.$r->rowNumber] ?? null,
                'review_key' => $r->key($r->person->id ?? 0), 'created_at' => $now, 'updated_at' => $now,
            ], $chunk);

            DB::table('data_reviews')->upsert($rows, ['review_key'], ['review_key']);
        }
    }

    /**
     * @param  list<ReviewDraft>  $reviews
     * @return array<string, int> "source|sheet|row" => source_records.id
     */
    private function recordIds(array $reviews): array
    {
        $groups = [];

        foreach ($reviews as $review) {
            $groups[$review->incomingSource->value.'|'.$review->sheet][] = $review->rowNumber;
        }

        $ids = [];

        foreach ($groups as $group => $rows) {
            [$source, $sheet] = explode('|', $group, 2);
            $found = DB::table('source_records')->where('source', $source)->where('sheet_name', mb_substr($sheet, 0, 100))
                ->whereIn('row_number', array_unique($rows))->get(['id', 'row_number']);

            foreach ($found as $record) {
                $ids[$group.'|'.$record->row_number] = (int) $record->id;
            }
        }

        return $ids;
    }
}
