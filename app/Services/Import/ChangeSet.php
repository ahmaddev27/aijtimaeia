<?php

namespace App\Services\Import;

/**
 * Everything one batch of rows decided, handed to the PersonWriter in one piece (docs/DATA_MODEL.md 6.4).
 */
final class ChangeSet
{
    /** @var list<LookupDraft> */
    public array $lookups = [];

    /** @var list<PersonState> */
    public array $newPersons = [];

    /** @var array<int, PersonState> ref => person already in the database whose values were filled */
    public array $updatedPersons = [];

    /** @var list<RoleDraft> */
    public array $roles = [];

    /** @var list<SourceRecordDraft> */
    public array $sourceRecords = [];

    /** @var list<ReviewDraft> */
    public array $reviews = [];

    /** @var list<int> source_records ids of rows that were read again unchanged */
    public array $unchangedRecordIds = [];

    public function touch(PersonState $person): void
    {
        if (! $person->isNew) {
            $this->updatedPersons[$person->ref] = $person;
        }
    }

    /** @return list<PersonState> every person whose ids may need remapping after the flush */
    public function persons(): array
    {
        return [...$this->newPersons, ...array_values($this->updatedPersons)];
    }
}
