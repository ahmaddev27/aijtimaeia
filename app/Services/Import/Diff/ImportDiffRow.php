<?php

namespace App\Services\Import\Diff;

use App\Enums\ImportChoice;
use App\Enums\ImportDiffKind;

/** One Excel row that differs from the registry: its kind, the choices it allows and the differing fields (ours against the file's). */
final readonly class ImportDiffRow
{
    /**
     * @param  list<ImportChoice>  $allowed
     * @param  list<array{field: string, label: string, ours: string|null, file: string|null}>  $fields
     * @param  bool  $studyGovernorateOnly  «بيانات الملف» puts the study on the file's governorate and leaves the person's place alone
     */
    public function __construct(
        public int $row,
        public ImportDiffKind $kind,
        public array $allowed,
        public array $fields,
        public bool $studyGovernorateOnly = false,
    ) {}

    public function allows(ImportChoice $choice): bool
    {
        return in_array($choice, $this->allowed, true);
    }

    /**
     * What an unknown id does when the request carries no choice for it: it is added as a new person where the import
     * may add people (#253's behaviour), and skipped where it may not. A differing row has no default.
     */
    public function defaultChoice(): ?ImportChoice
    {
        if ($this->kind !== ImportDiffKind::Missing) {
            return null;
        }

        return $this->allows(ImportChoice::File) ? ImportChoice::File : ImportChoice::Skip;
    }

    /** @return array{row: int, kind: string, allowed: list<string>, fields: list<array{field: string, label: string, ours: string|null, file: string|null}>, study_governorate_only: bool} */
    public function toArray(): array
    {
        return [
            'row' => $this->row,
            'kind' => $this->kind->value,
            'allowed' => array_map(fn (ImportChoice $choice): string => $choice->value, $this->allowed),
            'fields' => $this->fields,
            'study_governorate_only' => $this->studyGovernorateOnly,
        ];
    }
}
