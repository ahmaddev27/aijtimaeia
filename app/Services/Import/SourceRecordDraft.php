<?php

namespace App\Services\Import;

use App\Enums\RoleSource;

/** One row for source_records: where a spreadsheet row went and what became of it. */
final readonly class SourceRecordDraft
{
    public const CREATED = 'created';

    public const MERGED = 'merged';

    public const UNCHANGED = 'unchanged';

    public const DUPLICATE_NOT_MERGED = 'duplicate_not_merged';

    public const REJECTED = 'rejected';

    /** @param  array<string, mixed>  $rawCells */
    public function __construct(
        public RoleSource $source,
        public string $sourceFile,
        public string $sheet,
        public int $rowNumber,
        public string $rowHash,
        public array $rawCells,
        public string $outcome,
        public ?PersonState $person,
    ) {}
}
