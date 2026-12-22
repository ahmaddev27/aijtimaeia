<?php

namespace App\Services\Import\CaseStudies;

use App\Models\Person;
use App\Services\Import\Diff\ImportDiffRow;

/** A row that passed the checks, with what the commit must do about its person. */
final readonly class CaseImportPlanRow
{
    private const PLACE_FIELDS = ['governorate_id' => true, 'sector_id' => true, 'region_id' => true];

    /**
     * @param  Person|null  $person  the registry person, null when the row adds a new one
     * @param  array<string, mixed>  $personFields  a new person: every field of the row; a registry person: only the fields that were empty
     * @param  ImportDiffRow|null  $diff  how the row differs from the registry, when it does (#264)
     * @param  int|null  $fileGovernorateId  set when the file's governorate cannot go to the person: the study takes it when the file's values are chosen
     * @param  bool  $useFile  the user chose the file's values: the differing fields of the registry person are overwritten
     */
    public function __construct(
        public CaseImportRow $row,
        public ?Person $person,
        public array $personFields,
        public ?ImportDiffRow $diff = null,
        public ?int $fileGovernorateId = null,
        public bool $useFile = false,
    ) {}

    public function withFile(): self
    {
        return new self($this->row, $this->person, $this->personFields, $this->diff, $this->fileGovernorateId, true);
    }

    /** @return bool whether choosing the file writes anything to the registry person: a study-only row writes only when a field other than the place differs */
    public function overwritesPerson(): bool
    {
        if (! $this->useFile || $this->person === null) {
            return false;
        }

        $fields = array_column($this->diff->fields ?? [], 'field');

        return $this->fileGovernorateId === null || array_diff($fields, array_keys(self::PLACE_FIELDS)) !== [];
    }

    /**
     * The person's place is left alone when the study alone takes the file's governorate.
     *
     * @param  array<string, mixed>  $fields  what the commit would write to the registry person
     * @return array<string, mixed>
     */
    public function withoutPlaceWhenStudyOnly(array $fields): array
    {
        return $this->studyGovernorateId() === null ? $fields : array_diff_key($fields, self::PLACE_FIELDS);
    }

    /** @return int|null the file's governorate when the study takes it and the person keeps their place (owner request 2026-12-22) */
    public function studyGovernorateId(): ?int
    {
        return $this->useFile ? $this->fileGovernorateId : null;
    }
}
