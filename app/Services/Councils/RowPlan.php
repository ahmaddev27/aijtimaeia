<?php

namespace App\Services\Councils;

use App\Enums\IdStatus;
use App\Models\Person;
use App\Services\Import\SourceRecordDraft;

/** What one written row does: create a person, or change an existing one, and what is recorded about it. */
final class RowPlan
{
    /**
     * @param  array<string, string|null>  $changes  columns of the existing person to write
     * @param  ?string  $addedName  the file's spelling, when it becomes an alternate name
     * @param  list<PlannedReview>  $reviews  reviews to open for staff
     * @param  ?string  $resolvedBy  how a row without a usable id found its person ("name", "governorate", "family"), kept on its source record
     */
    public function __construct(
        public readonly CouncilRow $row,
        public readonly string $outcome,
        public ?Person $person,
        public readonly array $changes = [],
        public readonly bool $addRole = false,
        public readonly ?string $addedName = null,
        public readonly ?int $governorateId = null,
        public readonly array $reviews = [],
        public readonly bool $recordChanged = true,
        public readonly ?string $nationalId = null,
        public readonly IdStatus $idStatus = IdStatus::Valid,
        public readonly ?string $nationalIdRaw = null,
        public readonly ?string $resolvedBy = null,
    ) {}

    public function isNew(): bool
    {
        return $this->outcome === SourceRecordDraft::CREATED;
    }

    public function changesAnything(): bool
    {
        return $this->outcome !== SourceRecordDraft::UNCHANGED || $this->recordChanged || $this->reviews !== [];
    }
}
