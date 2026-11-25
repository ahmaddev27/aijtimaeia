<?php

namespace App\Services\CaseStudies;

use App\Enums\Currency;
use App\Support\BusinessTime;
use Carbon\CarbonImmutable;
use Illuminate\Validation\Rule;

/**
 * The filters of the pending queue, shared by the screen and the export. The order is fixed (oldest first), so
 * there is no sort here. The period is given as business days and turned into a UTC range on `created_at`, so
 * the ordering index `(status, created_at)` still serves it.
 */
final readonly class PendingQueueFilters
{
    public const DEFAULT_PER_PAGE = 50;

    public const MAX_PER_PAGE = 100;

    public function __construct(
        public ?int $governorateId = null,
        public ?Currency $currency = null,
        public ?int $createdBy = null,
        public ?string $from = null,
        public ?string $to = null,
    ) {}

    /** @return array<string, array<int, mixed>> the filter rules, the same for the screen and the export */
    public static function rules(): array
    {
        return [
            'governorate_id' => ['nullable', 'integer', 'min:1'],
            'currency' => ['nullable', Rule::enum(Currency::class)],
            'created_by' => ['nullable', 'integer', 'min:1'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ];
    }

    /** @param  array<string, mixed>  $input  validated by `rules()` */
    public static function fromInput(array $input): self
    {
        return new self(
            filled($input['governorate_id'] ?? null) ? (int) $input['governorate_id'] : null,
            Currency::tryFrom((string) ($input['currency'] ?? '')),
            filled($input['created_by'] ?? null) ? (int) $input['created_by'] : null,
            filled($input['from'] ?? null) ? (string) $input['from'] : null,
            filled($input['to'] ?? null) ? (string) $input['to'] : null,
        );
    }

    /** First instant of the "from" day in Gaza, as UTC; null without a lower bound. */
    public function createdFrom(): ?CarbonImmutable
    {
        return $this->from === null ? null : CarbonImmutable::parse($this->from, BusinessTime::zone())->startOfDay()->utc();
    }

    /** First instant after the "to" day in Gaza, as UTC (exclusive); null without an upper bound. */
    public function createdBefore(): ?CarbonImmutable
    {
        return $this->to === null ? null : CarbonImmutable::parse($this->to, BusinessTime::zone())->addDay()->startOfDay()->utc();
    }

    /** @return array<string, int|string> the filters in use, keyed like the request */
    public function toQuery(): array
    {
        return array_filter([
            'governorate_id' => $this->governorateId,
            'currency' => $this->currency?->value,
            'created_by' => $this->createdBy,
            'from' => $this->from,
            'to' => $this->to,
        ], fn (mixed $value): bool => $value !== null);
    }
}
