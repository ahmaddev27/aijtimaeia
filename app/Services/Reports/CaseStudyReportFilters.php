<?php

namespace App\Services\Reports;

use App\Enums\CaseStudyStatus;
use App\Enums\Currency;
use App\Support\BusinessTime;
use Carbon\CarbonImmutable;
use Illuminate\Validation\Rule;

/**
 * The filters of the case-study and disbursement reports. The period is always set: with none given it is the
 * current month in the business zone, so every report query is a range on an indexed date column and never a table scan.
 */
final readonly class CaseStudyReportFilters
{
    /** @param  string  $from  Y-m-d, a business day in the business zone (inclusive) */
    public function __construct(
        public string $from,
        public string $to,
        public ?int $governorateId = null,
        public ?CaseStudyStatus $status = null,
        public ?Currency $currency = null,
    ) {}

    /** @param  array<string, mixed>  $input  validated by `CaseStudyReportRequest::rules()` */
    public static function fromInput(array $input): self
    {
        $from = (string) ($input['from'] ?? '');
        $to = (string) ($input['to'] ?? '');
        $today = BusinessTime::today();

        return new self(
            $from !== '' ? $from : ($to !== '' ? self::monthStart($to) : $today->startOfMonth()->toDateString()),
            $to !== '' ? $to : ($from !== '' ? max($from, $today->toDateString()) : $today->toDateString()),
            self::id($input['governorate_id'] ?? null),
            CaseStudyStatus::tryFrom((string) ($input['status'] ?? '')),
            Currency::tryFrom((string) ($input['currency'] ?? '')),
        );
    }

    /**
     * Validation rules of the filter query parameters, shared by the report pages and their exports.
     *
     * @return array<string, array<int, mixed>>
     */
    public static function rules(bool $withStatus): array
    {
        return [
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'governorate_id' => ['nullable', 'integer', 'min:1', 'exists:governorates,id'],
            'currency' => ['nullable', Rule::enum(Currency::class)],
            ...($withStatus ? ['status' => ['nullable', Rule::enum(CaseStudyStatus::class)]] : []),
        ];
    }

    /** The first instant of the period in UTC, converted from the start of `from` in the business zone. */
    public function startUtc(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->from, BusinessTime::zone())->startOfDay()->utc();
    }

    /** Exclusive end: the start of the day after `to` in the business zone, in UTC. */
    public function endUtc(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->to, BusinessTime::zone())->addDay()->startOfDay()->utc();
    }

    /**
     * The filters in use as plain keys: the cache hash and the audit entry. Dates and ids only.
     *
     * @return array<string, string|int>
     */
    public function toArray(): array
    {
        return array_filter([
            'from' => $this->from,
            'to' => $this->to,
            'governorate_id' => $this->governorateId,
            'status' => $this->status?->value,
            'currency' => $this->currency?->value,
        ], fn (mixed $value): bool => $value !== null);
    }

    private static function monthStart(string $date): string
    {
        return CarbonImmutable::parse($date)->startOfMonth()->toDateString();
    }

    private static function id(mixed $value): ?int
    {
        return $value === null || $value === '' ? null : (int) $value;
    }
}
