<?php

namespace App\Services\Councils;

use App\Enums\AuditEvent;
use App\Enums\AuditLogName;
use App\Enums\ImportRunStatus;
use App\Enums\PersonSource;
use App\Models\ImportRun;
use App\Models\Person;
use App\Services\Audit\AuditLogger;
use App\Services\Import\RoleBuilder;
use App\Services\Import\SourceRecordDraft;
use App\Services\Persons\PersonOtherNamesService;
use App\Support\DataVersion;
use Illuminate\Support\Facades\DB;

/**
 * Applies a plan inside the caller's transaction. People are written one row at a time through Eloquent and the other
 * tables in chunks. A FULLTEXT-indexed name column is never written by a multi-row upsert: InnoDB would re-index only the
 * last row of such a statement (#385). Alternate names go through PersonOtherNamesService, which uses one CASE update.
 */
final class CouncilsWriter
{
    private const CHUNK = 500;

    /** The totals the run's audit entry keeps (never a name, an id or a phone). */
    private const AUDITED = ['rows', 'people_created', 'created_without_id', 'existing', 'resolved_by_name', 'names_added', 'phones_changed', 'addresses_filled', 'roles_added', 'reviews_opened'];

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly PersonOtherNamesService $otherNames,
    ) {}

    public function write(CouncilsPlan $plan, CouncilsFile $file, CouncilsOptions $options): void
    {
        $run = $this->startRun($file);

        $this->createPeople($plan);
        $pending = $this->updatePeople($plan);
        $this->writeRecords($plan, $file, $run, $options);
        $this->otherNames->refresh($this->namedPeople($plan));
        $this->auditUpdates($plan, $pending);
        $this->addRoles($plan, $options);
        $this->openReviews($plan, $file, $run, $options);
        $this->finishRun($run, $plan);

        DataVersion::bumpAfterCommit();
    }

    private function startRun(CouncilsFile $file): ImportRun
    {
        return ImportRun::query()->create([
            'status' => ImportRunStatus::Running,
            'files' => [['name' => $file->name, 'size' => $file->size]],
            'started_at' => now(),
        ]);
    }

    private function createPeople(CouncilsPlan $plan): void
    {
        $entries = [];

        foreach ($plan->rows as $row) {
            if (! $row->isNew()) {
                continue;
            }

            $values = [
                'national_id' => $row->nationalId, 'national_id_raw' => $row->nationalIdRaw, 'id_status' => $row->idStatus->value, 'full_name' => $row->row->name,
                'address' => $row->row->address, 'phone_primary' => $row->row->phone, 'governorate_id' => $row->governorateId,
                'source' => PersonSource::Import->value,
            ];
            $row->person = Person::query()->create($values);
            $entries[] = [$row->person, $values];
        }

        $this->audit->createdMany(AuditLogName::Person, $entries);
    }

    /**
     * Writes the changed columns now; the audit entry waits until the alternate names are settled, so it shows what the
     * person really ends up with.
     *
     * @return list<array{0: Person, 1: array<string, mixed>, 2: array<string, mixed>, 3: bool}> person, old values, new values, names asked
     */
    private function updatePeople(CouncilsPlan $plan): array
    {
        $pending = [];

        foreach ($plan->rows as $row) {
            $person = $row->person;

            if ($row->isNew() || $person === null || ($row->changes === [] && $row->addedName === null)) {
                continue;
            }

            $old = array_intersect_key($person->getAttributes(), $row->changes);
            $row->changes === [] || $person->update($row->changes);
            $pending[] = [$person, $old, $row->changes, $row->addedName !== null];
        }

        return $pending;
    }

    /**
     * The alternate names are capped and rebuilt from the source rows, so what was stored is read back: the audit shows
     * the real before and after, and a name the cap left out is not counted as added.
     *
     * @param  list<array{0: Person, 1: array<string, mixed>, 2: array<string, mixed>, 3: bool}>  $pending
     */
    private function auditUpdates(CouncilsPlan $plan, array $pending): void
    {
        $asked = array_map(fn (array $entry): int => $entry[0]->id, array_filter($pending, fn (array $entry): bool => $entry[3]));
        $after = $asked === [] ? collect() : Person::query()->whereIn('id', $asked)->get(['id', 'other_names'])->keyBy('id');
        $added = 0;

        foreach ($pending as [$person, $old, $new, $wanted]) {
            /** @var ?array<int, string> $stored the column is cast to an array, which static analysis reads as the raw JSON string */
            $stored = $after->get($person->id)?->other_names;
            $names = $wanted ? $this->namesChange($person, $stored) : null;
            $names === null || [$old['other_names'], $new['other_names']] = $names;
            $added += $names === null ? 0 : 1;
            $this->audit->updated(AuditLogName::Person, $person, $old, $new);
        }

        $plan->report->set('names_added', $added);
    }

    /**
     * @param  ?array<int, string>  $stored
     * @return ?array{0: ?string, 1: ?string} the alternate names before and after, as the history shows them; null when unchanged
     */
    private function namesChange(Person $person, ?array $stored): ?array
    {
        /** @var list<string> $before the column is cast to an array, which static analysis reads as the raw JSON string */
        $before = $person->other_names ?? [];
        $after = array_values($stored ?? []);

        return $before === $after ? null : [$before === [] ? null : implode('، ', $before), $after === [] ? null : implode('، ', $after)];
    }

    private function addRoles(CouncilsPlan $plan, CouncilsOptions $options): void
    {
        $now = now();
        $normalized = RoleBuilder::normalizeTitle($options->title);
        $rows = [];
        $entries = [];

        foreach ($plan->rows as $row) {
            if ($row->addRole && $row->person !== null) {
                $rows[] = [
                    'person_id' => $row->person->id, 'source' => $options->source->value, 'title' => $options->title,
                    'title_normalized' => $normalized, 'created_at' => $now, 'updated_at' => $now,
                ];
                $entries[] = [$row->person, [], ['role_title' => $options->title, 'role_source' => $options->source->value]];
            }
        }

        foreach (array_chunk($rows, self::CHUNK) as $chunk) {
            DB::table('person_roles')->insert($chunk);
        }

        $this->audit->relatedMany(AuditLogName::Person, $entries);
    }

    private function writeRecords(CouncilsPlan $plan, CouncilsFile $file, ImportRun $run, CouncilsOptions $options): void
    {
        $now = now();
        $rows = [];

        foreach ($plan->rows as $row) {
            $row->recordChanged && $rows[] = [
                'import_run_id' => $run->id, 'source' => $options->source->value, 'source_file' => mb_substr($file->name, 0, 150),
                'sheet_name' => mb_substr($file->sheet, 0, 100), 'row_number' => $row->row->rowNumber, 'row_hash' => $row->row->hash,
                'raw_data' => json_encode($row->row->raw + ($row->resolvedBy === null ? [] : ['resolved_by' => $row->resolvedBy]), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                'outcome' => $row->outcome, 'person_id' => $row->person?->id, 'created_at' => $now, 'updated_at' => $now,
            ];
        }

        foreach (array_chunk($rows, self::CHUNK) as $chunk) {
            DB::table('source_records')->upsert($chunk, ['source', 'sheet_name', 'row_number'], ['import_run_id', 'source_file', 'row_hash', 'raw_data', 'outcome', 'person_id', 'updated_at']);
        }
    }

    /** @return list<int> */
    private function namedPeople(CouncilsPlan $plan): array
    {
        $ids = [];

        foreach ($plan->rows as $row) {
            $row->addedName === null || $row->person === null || $ids[] = $row->person->id;
        }

        return $ids;
    }

    private function openReviews(CouncilsPlan $plan, CouncilsFile $file, ImportRun $run, CouncilsOptions $options): void
    {
        $flagged = array_values(array_filter($plan->rows, fn (RowPlan $row): bool => $row->reviews !== []));
        $sheet = mb_substr($file->sheet, 0, 100);
        $context = new ReviewContext($run->id, $sheet, $options->source, $this->recordIds($flagged, $sheet, $options));
        $reviews = [];

        foreach ($flagged as $row) {
            foreach ($row->reviews as $review) {
                $reviews[] = $context->make($review, $row);
            }
        }

        foreach (array_chunk($reviews, self::CHUNK) as $chunk) {
            DB::table('data_reviews')->insertOrIgnore($chunk);
        }
    }

    /**
     * @param  list<RowPlan>  $flagged
     * @return array<int, int> row number => source_records.id
     */
    private function recordIds(array $flagged, string $sheet, CouncilsOptions $options): array
    {
        $numbers = array_map(fn (RowPlan $row): int => $row->row->rowNumber, $flagged);

        return $numbers === [] ? [] : DB::table('source_records')->where('source', $options->source->value)->where('sheet_name', $sheet)
            ->whereIn('row_number', $numbers)->pluck('id', 'row_number')->map(fn (mixed $id): int => (int) $id)->all();
    }

    private function finishRun(ImportRun $run, CouncilsPlan $plan): void
    {
        $report = $plan->report;
        $merged = count(array_filter($plan->rows, fn (RowPlan $row): bool => $row->outcome === SourceRecordDraft::MERGED));
        $unchanged = count(array_filter($plan->rows, fn (RowPlan $row): bool => $row->outcome === SourceRecordDraft::UNCHANGED));

        $run->update([
            'status' => ImportRunStatus::Completed, 'rows_read' => $report->counter('rows'),
            'rows_skipped_unchanged' => $unchanged, 'rows_rejected' => $report->counter('rows') - count($plan->rows),
            'persons_created' => $report->counter('people_created'), 'persons_merged' => $merged,
            'invalid_ids' => $report->counter('invalid_ids'), 'missing_ids' => $report->counter('missing_ids'),
            'phones_discarded' => $report->counter('phones_discarded'), 'reviews_created' => $report->counter('reviews_opened'),
            'stats' => $report->toArray(), 'finished_at' => now(),
        ]);

        $this->audit->event(AuditLogName::Import, AuditEvent::Imported, null, ['action' => 'councils_merged'] + array_intersect_key($report->toArray()['counters'], array_flip(self::AUDITED)));
    }
}
