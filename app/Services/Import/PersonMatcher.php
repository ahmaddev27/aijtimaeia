<?php

namespace App\Services\Import;

/**
 * Finds the person a row belongs to: by national id first, then, for rows without a usable id, by the
 * position the row had in an earlier run and by name together with phone. Never by name alone.
 */
final class PersonMatcher
{
    public function __construct(
        private readonly ImportState $state,
        private readonly ImportReport $report,
    ) {}

    public function match(RowInput $input): PersonMatch
    {
        return $input->id->normalized === null ? $this->withoutId($input) : $this->byNationalId($input, $input->id->normalized);
    }

    private function byNationalId(RowInput $input, string $nationalId): PersonMatch
    {
        $owner = $this->state->byNationalId[$nationalId] ?? null;
        $positioned = $this->positioned($input->row);

        if ($owner === null) {
            $this->noteSeen($input, $nationalId);

            return $positioned !== null && $positioned->nationalId === null
                ? new PersonMatch(PersonMatch::MERGE, $positioned, adoptId: true)
                : new PersonMatch(PersonMatch::NEW);
        }

        $orphan = $positioned !== null && $positioned !== $owner && $positioned->nationalId === null ? $positioned : null;

        return $this->sameSheet($input, $nationalId, $owner, $orphan);
    }

    /** A second row with the same id in the same sheet: same name merges, a different name stays out. */
    private function sameSheet(RowInput $input, string $nationalId, PersonState $owner, ?PersonState $orphan): PersonMatch
    {
        $key = $this->sheetKey($input, $nationalId);
        $first = $this->state->seenInSheet[$key] ?? null;

        if ($first === null) {
            $this->noteSeen($input, $nationalId);

            return new PersonMatch(PersonMatch::MERGE, $owner, orphan: $orphan);
        }

        if ($first !== self::fingerprint($input->nameKey)) {
            return new PersonMatch(PersonMatch::DUPLICATE_NOT_MERGED, $owner);
        }

        if (! isset($this->state->duplicateCounted[$key])) {
            $this->state->duplicateCounted[$key] = true;
            $this->report->count('duplicate_id_groups');
        }

        return new PersonMatch(PersonMatch::MERGE, $owner);
    }

    private function withoutId(RowInput $input): PersonMatch
    {
        $person = $this->positioned($input->row)
            ?? $this->state->withoutId[ImportState::phoneKey($input->searchName, $input->firstPhone()) ?? ''] ?? null;

        return $person === null ? new PersonMatch(PersonMatch::NEW) : new PersonMatch(PersonMatch::MERGE, $person);
    }

    private function positioned(MappedRow $row): ?PersonState
    {
        $record = $this->state->sourceByPosition[ImportState::positionKey($row->source, $row->sheet, $row->rowNumber)] ?? null;

        return $record === null || $record[2] === null ? null : ($this->state->byId[$record[2]] ?? null);
    }

    private function noteSeen(RowInput $input, string $nationalId): void
    {
        $this->state->seenInSheet[$this->sheetKey($input, $nationalId)] = self::fingerprint($input->nameKey);
    }

    private function sheetKey(RowInput $input, string $nationalId): string
    {
        return $input->row->source->value.'|'.$input->row->sheet.'|'.$nationalId;
    }

    /** Eight bytes instead of the whole name key: this set holds one entry per person. */
    private static function fingerprint(string $nameKey): string
    {
        return hash('xxh3', $nameKey, true);
    }
}
