<?php

namespace App\Services\Search;

use App\Enums\CaseStudyStatus;
use App\Enums\Gender;
use App\Enums\IdStatus;
use App\Enums\PersonSource;

/**
 * The structured filters of the person search. Filters served by an index can
 * stand alone; is_verified, gender, source and the "valid" id status cannot.
 */
final readonly class PersonSearchFilters
{
    public function __construct(
        public ?int $governorateId = null,
        public ?int $sectorId = null,
        public ?int $regionId = null,
        public ?int $orgTaskId = null,
        public ?int $committeeId = null,
        public bool $isLeadership = false,
        public bool $inAllowanceList = false,
        public ?IdStatus $idStatus = null,
        public ?bool $isVerified = null,
        public ?Gender $gender = null,
        public ?PersonSource $source = null,
        public ?CaseStudyStatus $caseStudyStatus = null,
        public bool $hasOpenReview = false,
    ) {}

    public function hasIndexedFilter(): bool
    {
        return $this->governorateId !== null
            || $this->sectorId !== null
            || $this->regionId !== null
            || $this->orgTaskId !== null
            || $this->committeeId !== null
            || $this->isLeadership
            || $this->inAllowanceList
            || $this->caseStudyStatus !== null
            || $this->hasOpenReview
            || $this->isIndexedIdStatus();
    }

    public function hasSecondaryFilter(): bool
    {
        return $this->isVerified !== null
            || $this->gender !== null
            || $this->source !== null
            || ($this->idStatus === IdStatus::Valid);
    }

    public function isEmpty(): bool
    {
        return ! $this->hasIndexedFilter() && ! $this->hasSecondaryFilter();
    }

    /** Only the statuses that need review are rare enough for the id_status index. */
    private function isIndexedIdStatus(): bool
    {
        return $this->idStatus !== null && $this->idStatus !== IdStatus::Valid;
    }

    /**
     * Only the active filters, to echo them back to the page.
     *
     * @return array<string, int|bool|string>
     */
    public function toArray(): array
    {
        return array_filter([
            'governorate_id' => $this->governorateId,
            'sector_id' => $this->sectorId,
            'region_id' => $this->regionId,
            'org_task_id' => $this->orgTaskId,
            'committee_id' => $this->committeeId,
            'is_leadership' => $this->isLeadership ?: null,
            'in_allowance_list' => $this->inAllowanceList ?: null,
            'id_status' => $this->idStatus?->value,
            'is_verified' => $this->isVerified,
            'gender' => $this->gender?->value,
            'source' => $this->source?->value,
            'case_study_status' => $this->caseStudyStatus?->value,
            'has_open_review' => $this->hasOpenReview ?: null,
        ], fn (mixed $value): bool => $value !== null);
    }
}
