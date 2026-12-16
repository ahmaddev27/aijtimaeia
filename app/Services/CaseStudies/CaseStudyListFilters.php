<?php

namespace App\Services\CaseStudies;

use App\Enums\CaseStudySenderType;
use App\Enums\CaseStudyStatus;
use App\Enums\Currency;
use App\Enums\ListDateBasis;
use App\Enums\SearchType;
use App\Services\Search\SearchQuery;
use App\Services\Search\SearchQueryClassifier;
use App\Support\BusinessTime;
use Carbon\CarbonImmutable;
use Illuminate\Validation\Rule;

/**
 * The filters of the case-study list, shared by the screen, the export and wave 13's pending list.
 *
 * An outgoing number alone means the current year in the business time zone, never every year (DATA_MODEL Q8);
 * with a year it matches both columns, so the unique index serves the lookup.
 */
final readonly class CaseStudyListFilters
{
    public function __construct(
        public ?CaseStudyStatus $status = null,
        public ?CarbonImmutable $dateFrom = null,
        public ?CarbonImmutable $dateTo = null,
        public ?int $governorateId = null,
        public ?int $creatorId = null,
        public ?int $outgoingNumber = null,
        public ?int $outgoingYear = null,
        public ?Currency $currency = null,
        public ?CaseStudySenderType $senderType = null,
        public ?int $senderCommitteeId = null,
        public ListDateBasis $dateBasis = ListDateBasis::LetterDate,
        public ?int $importId = null,
        public ?string $search = null,
    ) {}

    /**
     * The rules of the filter inputs the exports share with the screen.
     *
     * @return array<string, array<int, mixed>>
     */
    public static function exportRules(): array
    {
        return [
            'status' => ['nullable', Rule::enum(CaseStudyStatus::class)],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'date_basis' => ['nullable', Rule::enum(ListDateBasis::class)],
            'governorate_id' => ['nullable', 'integer', 'min:1'],
            'creator_id' => ['nullable', 'integer', 'min:1'],
            'outgoing_number' => ['nullable', 'integer', 'min:1', 'max:99999999'],
            'outgoing_year' => ['nullable', 'integer', 'between:2000,2100'],
            'currency' => ['nullable', Rule::enum(Currency::class)],
            'sender' => ['nullable', 'string', 'regex:/^(other|[1-9][0-9]{0,4})$/'],
            'search' => ['nullable', 'string', 'max:100'],
        ];
    }

    /**
     * @param  array<string, mixed>  $input  validated request input
     */
    public static function fromInput(array $input): self
    {
        return new self(
            status: filled($input['status'] ?? null) ? CaseStudyStatus::from($input['status']) : null,
            dateFrom: filled($input['date_from'] ?? null) ? CarbonImmutable::parse($input['date_from'])->startOfDay() : null,
            dateTo: filled($input['date_to'] ?? null) ? CarbonImmutable::parse($input['date_to'])->startOfDay() : null,
            governorateId: filled($input['governorate_id'] ?? null) ? (int) $input['governorate_id'] : null,
            creatorId: filled($input['creator_id'] ?? null) ? (int) $input['creator_id'] : null,
            outgoingNumber: filled($input['outgoing_number'] ?? null) ? (int) $input['outgoing_number'] : null,
            outgoingYear: filled($input['outgoing_year'] ?? null) ? (int) $input['outgoing_year'] : null,
            currency: filled($input['currency'] ?? null) ? Currency::from($input['currency']) : null,
            senderType: self::senderOther($input) ? CaseStudySenderType::Other : null,
            senderCommitteeId: self::senderOther($input) || ! filled($input['sender'] ?? null) ? null : (int) $input['sender'],
            dateBasis: ListDateBasis::tryFrom((string) ($input['date_basis'] ?? '')) ?? ListDateBasis::LetterDate,
            importId: filled($input['import_id'] ?? null) ? (int) $input['import_id'] : null,
            search: filled($input['search'] ?? null) ? trim((string) $input['search']) : null,
        );
    }

    /**
     * The sender filter is «other» or a committee id; anything else is refused by the request.
     *
     * @param  array<string, mixed>  $input
     */
    private static function senderOther(array $input): bool
    {
        return ($input['sender'] ?? null) === CaseStudySenderType::Other->value;
    }

    /** The year the number is looked up in: the one typed, or the current business year. */
    public function effectiveYear(): int
    {
        return $this->outgoingYear ?? BusinessTime::year();
    }

    /** What the search box means (a national id or a name), by the persons search rules; null when nothing usable was typed. */
    public function person(): ?SearchQuery
    {
        $query = $this->search === null ? null : (new SearchQueryClassifier)->classify($this->search);

        return $query?->type === SearchType::None ? null : $query;
    }

    /** Typed text that is neither an id (3 to 12 digits) nor a name of two letters: the list answers it with a message. */
    public function hasUnsearchableText(): bool
    {
        $type = $this->person()?->type;

        return $type !== null && ! in_array($type, [SearchType::Name, SearchType::NationalId, SearchType::IdPrefix], true);
    }

    public function hasOutgoingNumber(): bool
    {
        return $this->outgoingNumber !== null;
    }

    public function isEmpty(): bool
    {
        return $this->used() === [];
    }

    /**
     * The filters in use by name, to echo back to the page and to log in an export (keys only).
     *
     * @return array<string, string|int>
     */
    public function used(): array
    {
        return array_filter([
            'status' => $this->status?->value,
            'date_from' => $this->dateFrom?->toDateString(),
            'date_to' => $this->dateTo?->toDateString(),
            'governorate_id' => $this->governorateId,
            'creator_id' => $this->creatorId,
            'outgoing_number' => $this->outgoingNumber,
            'outgoing_year' => $this->outgoingNumber === null ? null : $this->effectiveYear(),
            'currency' => $this->currency?->value,
            'import_id' => $this->importId,
            'search' => $this->search,
            'sender' => $this->senderType !== null ? $this->senderType->value : $this->senderCommitteeId,
            // The default basis is not a filter: it is what a period means when none is chosen.
            'date_basis' => $this->dateBasis === ListDateBasis::LetterDate ? null : $this->dateBasis->value,
        ], fn (mixed $value): bool => $value !== null);
    }
}
