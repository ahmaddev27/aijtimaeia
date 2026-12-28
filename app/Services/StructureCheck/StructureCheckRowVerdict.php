<?php

namespace App\Services\StructureCheck;

use App\Enums\SavedListWaitReason;
use App\Enums\StructureCheckIdState;
use App\Enums\StructureCheckNameState;
use App\Enums\StructureCheckStatus;
use App\Services\SheetCheck\SheetRow;

/** The whole answer of one row. */
final readonly class StructureCheckRowVerdict
{
    /**
     * @param  list<StructureCheckFieldVerdict>  $fields  every compared value, in the order of StructureCheckFieldReader
     * @param  array<string, mixed>|null  $look  who the row may mean (SavedListPlanner::lookAt()), only when it needs a choice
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
