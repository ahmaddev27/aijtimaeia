<?php

namespace App\Services\Budgets;

use App\Enums\Currency;
use App\Support\BusinessTime;
use Carbon\CarbonImmutable;

/**
 * What a budget figure is computed over: an optional period (business days in Asia/Gaza, both ends inclusive) and,
 * for the disbursement card and the governorate page, one governorate and one currency. Without a period every figure
 * is cumulative to date.
 */
final readonly class BudgetFilters
{
    /** @param  string|null  $from  Y-m-d */
    public function __construct(
        public ?string $from = null,
        public ?string $to = null,
        public ?int $governorateId = null,
        public ?Currency $currency = null,
    ) {}

    /** @param  array<string, mixed>  $input  validated by `rules()` */
    public static function fromInput(array $input): self
    {
        $from = (string) ($input['from'] ?? '');
        $to = (string) ($input['to'] ?? '');

        return new self($from !== '' ? $from : null, $to !== '' ? $to : null);
    }

    /** @return array<string, array<int, mixed>> */
    public static function rules(): array
    {
        return [
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ];
    }

    public function forGovernorate(int $governorateId): self
    {
        return new self($this->from, $this->to, $governorateId, $this->currency);
    }

    /** The first instant of the period in UTC, or null when the period has no start. */
    public function startUtc(): ?CarbonImmutable
    {
        return $this->from === null ? null : CarbonImmutable::parse($this->from, BusinessTime::zone())->startOfDay()->utc();
    }

    /** Exclusive end: the start of the day after `to` in Asia/Gaza, in UTC; null when the period has no end. */
    public function endUtc(): ?CarbonImmutable
    {
        return $this->to === null ? null : CarbonImmutable::parse($this->to, BusinessTime::zone())->addDay()->startOfDay()->utc();
    }

    /**
     * The filters in use as plain keys, for the audit entry of an export: dates only.
     *
     * @return array<string, string>
     */
    public function toArray(): array
    {
        return array_filter(['from' => $this->from, 'to' => $this->to], fn (?string $value): bool => $value !== null);
    }
}
