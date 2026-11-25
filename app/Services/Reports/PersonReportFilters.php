<?php

namespace App\Services\Reports;

use App\Enums\DataReviewStatus;
use App\Enums\DataReviewType;
use Illuminate\Validation\Rule;

/**
 * Every filter of the four persons reports. Each report reads the ones that apply to it
 * (structure: governorate and sector; tasks: governorate; lists: list, committee, governorate;
 * quality: governorate, review type, review status).
 */
final readonly class PersonReportFilters
{
    public const LIST_LEADERSHIP = 'leadership';

    public const LIST_ALLOWANCE = 'allowance';

    public function __construct(
        public ?int $governorateId = null,
        public ?int $sectorId = null,
        public ?int $committeeId = null,
        public ?string $list = null,
        public ?DataReviewType $reviewType = null,
        public ?DataReviewStatus $reviewStatus = null,
    ) {}

    /** @return array<string, array<int, mixed>> validation rules of every filter, by query parameter */
    public static function rules(): array
    {
        return [
            'governorate_id' => ['nullable', 'integer', 'min:1'],
            'sector_id' => ['nullable', 'integer', 'min:1'],
            'committee_id' => ['nullable', 'integer', 'min:1'],
            'list' => ['nullable', Rule::in([self::LIST_LEADERSHIP, self::LIST_ALLOWANCE])],
            'type' => ['nullable', Rule::enum(DataReviewType::class)],
            'status' => ['nullable', Rule::enum(DataReviewStatus::class)],
        ];
    }

    /** @param  array<string, mixed>  $input  validated by `rules()` */
    public static function fromInput(array $input): self
    {
        $id = fn (string $key): ?int => ($input[$key] ?? '') === '' ? null : (int) $input[$key];

        return new self(
            $id('governorate_id'),
            $id('sector_id'),
            $id('committee_id'),
            ($input['list'] ?? null) ?: null,
            DataReviewType::tryFrom((string) ($input['type'] ?? '')),
            DataReviewStatus::tryFrom((string) ($input['status'] ?? '')),
        );
    }

    /**
     * The active filters only: the cache key, the export header and the echo to the page.
     *
     * @return array<string, int|string>
     */
    public function toArray(): array
    {
        return array_filter([
            'governorate_id' => $this->governorateId,
            'sector_id' => $this->sectorId,
            'committee_id' => $this->committeeId,
            'list' => $this->list,
            'type' => $this->reviewType?->value,
            'status' => $this->reviewStatus?->value,
        ], fn (mixed $value): bool => $value !== null);
    }

    /**
     * The same filters under the names the persons search page understands, for the links of every number.
     *
     * @return array<string, int>
     */
    public function searchQuery(): array
    {
        return array_filter([
            'governorate_id' => $this->governorateId,
        ], fn (mixed $value): bool => $value !== null);
    }
}
