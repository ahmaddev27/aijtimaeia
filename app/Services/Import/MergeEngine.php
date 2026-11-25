<?php

namespace App\Services\Import;

use App\Enums\DataReviewType;
use App\Enums\IdStatus;
use App\Enums\RoleSource;
use App\Support\ArabicNormalizer;

/**
 * The merge rules (docs/DATA_MODEL.md 6.7 to 6.10). It works only on the in-memory maps of ImportState and
 * returns what must be written as a ChangeSet; whether anything is written is the PersonWriter's business.
 * That is why a dry run and a real run take exactly the same decisions.
 */
final class MergeEngine
{
    public function __construct(
        private readonly ImportState $state,
        private readonly LookupResolver $lookups,
        private readonly ImportReport $report,
        private readonly RowResolver $resolver,
        private readonly PersonMatcher $matcher,
        private readonly PersonMerger $merger,
        private readonly RoleBuilder $roles,
        private readonly ReviewCollector $reviews,
    ) {}

    /** @param  list<MappedRow>  $rows */
    public function processBatch(array $rows): ChangeSet
    {
        $set = new ChangeSet;

        foreach ($rows as $row) {
            $this->processRow($row, $set);
        }

        $set->lookups = $this->lookups->takeCreated();

        return $set;
    }

    /** Hands the batch to the writer, then replaces temporary ids by the real ones in every map. */
    public function commit(ChangeSet $set, PersonWriter $writer): void
    {
        $map = $writer->flush($set);

        if ($map === []) {
            return;
        }

        $this->lookups->remap($map, $set->lookups);

        foreach ($set->persons() as $person) {
            $person->governorateId = $map[$person->governorateId] ?? $person->governorateId;
            $person->sectorId = $map[$person->sectorId] ?? $person->sectorId;
            $person->regionId = $map[$person->regionId] ?? $person->regionId;
            $person->orgTaskId = $map[$person->orgTaskId] ?? $person->orgTaskId;
        }
    }

    private function processRow(MappedRow $row, ChangeSet $set): void
    {
        $this->report->count('rows_read');

        if ($this->isUnchanged($row, $set)) {
            return;
        }

        $input = RowInput::from($row);

        if ($input === null) {
            $this->reject($row, $set);

            return;
        }

        $match = $this->matcher->match($input);

        $match->kind === PersonMatch::DUPLICATE_NOT_MERGED
            ? $this->keepOut($input, $match, $set)
            : $this->join($input, $match, $set);
    }

    /** The same position with the same hash, or a hash seen at another position (the row moved). */
    private function isUnchanged(MappedRow $row, ChangeSet $set): bool
    {
        $record = $this->state->sourceByPosition[ImportState::positionKey($row->source, $row->sheet, $row->rowNumber)] ?? null;

        if ($record !== null) {
            return $record[1] === $row->rowHash && $this->skip($row, $set, $record[0], null);
        }

        $hashKey = $row->source->value.'|'.$row->rowHash;
        $personId = $this->state->sourceByHash[$hashKey] ?? null;
        $moved = $personId === null ? null : ($this->state->byId[$personId] ?? null);

        if ($moved === null) {
            return false;
        }

        unset($this->state->sourceByHash[$hashKey]);

        return $this->skip($row, $set, null, $moved);
    }

    private function skip(MappedRow $row, ChangeSet $set, ?int $recordId, ?PersonState $moved): bool
    {
        $recordId === null || $set->unchangedRecordIds[] = $recordId;
        $moved === null || $set->sourceRecords[] = $this->record($row, SourceRecordDraft::UNCHANGED, $moved);
        $this->report->count('rows_skipped_unchanged');
        $this->report->row($row, SourceRecordDraft::UNCHANGED);

        return true;
    }

    private function reject(MappedRow $row, ChangeSet $set): void
    {
        $set->sourceRecords[] = $this->record($row, SourceRecordDraft::REJECTED, null);
        $this->report->count('rows_rejected');
        $this->report->row($row, SourceRecordDraft::REJECTED);
    }

    /** The second row of an id that is already taken in this sheet under another name: recorded, never merged. */
    private function keepOut(RowInput $input, PersonMatch $match, ChangeSet $set): void
    {
        $owner = $match->person;
        $row = $input->row;

        $this->reviews->add($set, new ReviewDraft(
            DataReviewType::DuplicateIdDifferentName, $owner, $row->source, $row->sheet, $row->rowNumber,
            'full_name', ReviewDraft::clip($owner?->fullName), ReviewDraft::clip($input->name), $owner?->ownerOf(PersonState::NAME),
        ));
        $set->sourceRecords[] = $this->record($row, SourceRecordDraft::DUPLICATE_NOT_MERGED, $owner);
        $this->report->row($row, SourceRecordDraft::DUPLICATE_NOT_MERGED);
    }

    private function join(RowInput $input, PersonMatch $match, ChangeSet $set): void
    {
        $row = $input->row;
        $resolved = $this->resolver->resolve($input, $match->person);
        $person = $match->person ?? $this->newPerson($input, $set);
        $outcome = $match->kind === PersonMatch::NEW ? SourceRecordDraft::CREATED : SourceRecordDraft::MERGED;

        $match->kind === PersonMatch::MERGE && $this->prepareExisting($person, $match, $input, $set);
        $this->merger->merge($person, $input, $resolved, $set);
        $this->roles->build($person, $input, $resolved, $set);
        $this->rememberWithoutId($person, $input);
        $this->reviewSideFacts($person, $input, $resolved, $match, $set);
        $this->countRow($input, $outcome);

        $set->sourceRecords[] = $this->record($row, $outcome, $person);
        $this->report->row($row, $outcome);
    }

    private function prepareExisting(PersonState $person, PersonMatch $match, RowInput $input, ChangeSet $set): void
    {
        if ($person->deleted) {
            $person->deleted = false;
            $person->restored = true;
            $set->touch($person);
        }

        $match->adoptId && $this->adopt($person, $input, $set);
    }

    private function adopt(PersonState $person, RowInput $input, ChangeSet $set): void
    {
        $this->merger->adoptId($person, $input, $set);
        $this->state->byNationalId[(string) $input->id->normalized] = $person;

        $key = ImportState::phoneKey(ArabicNormalizer::forSearch($person->fullName), $person->phonePrimary);
        $key === null || $this->state->withoutId[$key] !== $person || $this->forget($key);
    }

    private function forget(string $key): void
    {
        unset($this->state->withoutId[$key]);
    }

    private function newPerson(RowInput $input, ChangeSet $set): PersonState
    {
        $ref = $this->state->nextTempRef();
        $person = new PersonState($ref, $ref, $input->id->normalized, $input->id->raw, $input->id->status, '', isNew: true);

        $person->nationalId === null || $this->state->byNationalId[$person->nationalId] = $person;
        $set->newPersons[] = $person;
        $this->report->count('persons_created');

        return $person;
    }

    /** People without a usable id are matched later by name together with phone. */
    private function rememberWithoutId(PersonState $person, RowInput $input): void
    {
        $key = $person->nationalId === null ? ImportState::phoneKey($input->searchName, $person->phonePrimary) : null;

        $key === null || $this->state->withoutId[$key] = $person;
    }

    /** Reviews that come from the row itself: bad ids, values that did not resolve, a stolen id. */
    private function reviewSideFacts(PersonState $person, RowInput $input, ResolvedRow $resolved, PersonMatch $match, ChangeSet $set): void
    {
        $row = $input->row;
        $status = $input->id->status;

        $status === IdStatus::Valid || $this->reviews->add($set, new ReviewDraft(
            $status === IdStatus::Missing ? DataReviewType::MissingId : DataReviewType::InvalidId,
            $person, $row->source, $row->sheet, $row->rowNumber, 'national_id', null, ReviewDraft::clip($input->id->raw),
        ));

        $match->orphan === null || $this->reviews->add($set, new ReviewDraft(
            DataReviewType::InvalidId, $match->orphan, $row->source, $row->sheet, $row->rowNumber, 'national_id', null,
            ReviewDraft::clip($input->id->normalized),
        ));

        $this->reviewUnresolved($person, $row, $resolved, $set);
    }

    private function reviewUnresolved(PersonState $person, MappedRow $row, ResolvedRow $resolved, ChangeSet $set): void
    {
        foreach ($resolved->unresolved as [$type, $raw]) {
            $created = $this->reviews->add($set, new ReviewDraft(
                DataReviewType::LookupUnresolved, $person, $row->source, $row->sheet, $row->rowNumber, $type, null, ReviewDraft::clip($raw),
            ));

            $created && $this->hasValue($person, $type) && $this->report->note(ImportReport::UNRESOLVED_ON_KNOWN_FIELD);
        }

        $this->noteCommittee($row, $resolved);
    }

    /** Measurement only: the person already holds this field, from an earlier (higher priority) source. */
    private function hasValue(PersonState $person, string $type): bool
    {
        return match ($type) {
            LookupResolver::GOVERNORATE => $person->governorateId !== null,
            LookupResolver::SECTOR => $person->sectorId !== null,
            LookupResolver::REGION => $person->regionId !== null,
            LookupResolver::TASK => $person->orgTaskId !== null,
            default => false,
        };
    }

    /** The committee each leadership sheet maps to, for the report (names of committees only). */
    private function noteCommittee(MappedRow $row, ResolvedRow $resolved): void
    {
        $name = $this->lookups->name(LookupResolver::COMMITTEE, $resolved->committeeId);

        $row->source === RoleSource::Leadership && $name !== null && $this->report->committee($row->sheet, $name);
    }

    private function countRow(RowInput $input, string $outcome): void
    {
        $outcome === SourceRecordDraft::CREATED || $this->report->count('persons_merged');
        $this->report->count('phones_discarded', $input->phonesDiscarded);
        $this->report->idStatus($input->id->status);

        match ($input->id->status) {
            IdStatus::InvalidChecksum, IdStatus::InvalidFormat => $this->report->count('invalid_ids'),
            IdStatus::Missing => $this->report->count('missing_ids'),
            IdStatus::Valid => null,
        };
    }

    private function record(MappedRow $row, string $outcome, ?PersonState $person): SourceRecordDraft
    {
        return new SourceRecordDraft(
            $row->source, $this->state->files[$row->source->value] ?? '', $row->sheet, $row->rowNumber,
            $row->rowHash, $row->cells, $outcome, $person,
        );
    }
}
