<?php

namespace App\Services\StructureCheck;

use App\Enums\SavedListWaitReason;
use App\Enums\SheetNameRelation;
use App\Enums\StructureCheckIdState;
use App\Enums\StructureCheckNameState;
use App\Enums\StructureCheckStatus;
use App\Services\SheetCheck\SheetRow;

/**
 * The whole answer of one row.
 *
 * @phpstan-type StructureLook array{candidates: list<array{person_id: int, relation: SheetNameRelation|null, holds_id: bool, deleted: bool}>, outside: list<array{name: string|null, relation: SheetNameRelation|null, holds_id: bool}>, more: int}
 * @phpstan-type StructureCard array{id: int, full_name: string, national_id: string|null, national_id_raw: string|null, birth_date: string|null, phone_primary: string|null, governorate_id: int|null, deleted_at: string|null}
 */
final readonly class StructureCheckRowVerdict
{
    /**
     * @param  list<StructureCheckFieldVerdict>  $fields  every compared value, in the order of StructureCheckFieldReader
     * @param  StructureLook|null  $look  who the row may mean (SavedListPlanner::lookAt()), only when it needs a choice
     * @param  list<int>  $repeatedRows  the first other rows of the same person or ID
     */
    public function __construct(
        public SheetRow $row,
        public StructureCheckStatus $status,
        public StructureCheckIdState $idState,
        public StructureCheckNameState $nameState,
        public array $fields,
        public ?int $personId = null,
        public ?string $registryName = null,
        public ?string $registryId = null,
        public ?SavedListWaitReason $reason = null,
        public ?array $look = null,
        public array $repeatedRows = [],
        public int $repeatedCount = 0,
    ) {}

    /** @param  list<int>  $rows */
    public function repeating(array $rows, int $count): self
    {
        return new self($this->row, $this->status, $this->idState, $this->nameState, $this->fields, $this->personId,
            $this->registryName, $this->registryId, $this->reason, $this->look, $rows, $count);
    }

    /** @return list<StructureCheckFieldVerdict> */
    public function differences(): array
    {
        return array_values(array_filter($this->fields, fn (StructureCheckFieldVerdict $field): bool => $field->state->isDifference()));
    }
}
