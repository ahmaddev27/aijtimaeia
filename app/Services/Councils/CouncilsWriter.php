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
        $this->updatePeople($plan);
        $this->addRoles($plan, $options);
        $this->writeRecords($plan, $file, $run, $options);
        $this->otherNames->refresh($this->namedPeople($plan));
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

    private function updatePeople(CouncilsPlan $plan): void
    {
        foreach ($plan->rows as $row) {
            $person = $row->person;

            if ($row->isNew() || $person === null || ($row->changes === [] && $row->addedName === null)) {
                continue;
            }

            $old = array_intersect_key($person->getAttributes(), $row->changes);
            $new = $row->changes;

            if ($row->addedName !== null) {
                [$old['other_names'], $new['other_names']] = $this->otherNamesAudit($person, $row->addedName);
            }

            $row->changes === [] || $person->update($row->changes);
            $this->audit->updated(AuditLogName::Person, $person, $old, $new);
        }
    }

    /** @return array{0: ?string, 1: string} the alternate names before and after, as the history shows them */
    private function otherNamesAudit(Person $person, string $added): array
    {
        /** @var list<string> $known the column is cast to an array, which static analysis reads as the raw JSON string */
        $known = $person->other_names ?? [];

        return [$known === [] ? null : implode('، ', $known), implode('، ', [...$known, $added])];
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
                'raw_data' => json_encode($row->row->raw, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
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
