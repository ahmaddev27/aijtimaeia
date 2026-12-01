<?php

namespace App\Services\Audit;

use App\Enums\AuditEvent;
use App\Enums\AuditLogName;
use App\Enums\AuditSubjectType;
use App\Support\BusinessTime;
use Carbon\CarbonImmutable;

/**
 * The filters of the audit screen. The period is always present, so every query is bounded by `created_at`
 * and can use an index (DATA_MODEL Q17).
 *
 * The user picks days of the business time zone (Asia/Gaza); `from` and `to` hold the matching UTC instants,
 * because `created_at` is stored in UTC.
 */
final readonly class AuditFilters
{
    public function __construct(
        public CarbonImmutable $from,
        public CarbonImmutable $to,
        public ?AuditLogName $logName = null,
        public ?AuditEvent $event = null,
        public ?int $causerId = null,
        public ?AuditSubjectType $subjectType = null,
    ) {}

    /**
     * @param  array<string, mixed>  $input  validated request input
     */
    public static function fromInput(array $input): self
    {
        $to = filled($input['to'] ?? null) ? CarbonImmutable::parse($input['to'], BusinessTime::zone()) : BusinessTime::now();
        $from = filled($input['from'] ?? null) ? CarbonImmutable::parse($input['from'], BusinessTime::zone()) : $to->subDays(6);

        return new self(
            from: $from->startOfDay()->utc(),
            to: $to->endOfDay()->utc(),
            logName: filled($input['log_name'] ?? null) ? AuditLogName::from($input['log_name']) : null,
            event: filled($input['event'] ?? null) ? AuditEvent::from($input['event']) : null,
            causerId: filled($input['causer_id'] ?? null) ? (int) $input['causer_id'] : null,
            subjectType: filled($input['subject_type'] ?? null) ? AuditSubjectType::from($input['subject_type']) : null,
        );
    }

    /** The first day of the period as the user picked it (business time zone). */
    public function fromDay(): string
    {
        return BusinessTime::fromUtc($this->from)->toDateString();
    }

    /** The last day of the period as the user picked it (business time zone). */
    public function toDay(): string
    {
        return BusinessTime::fromUtc($this->to)->toDateString();
    }

    /**
     * The filters in use, keyed by name: what the export logs (keys only) and prints in its header.
     *
     * @return array<string, string|int>
     */
    public function used(): array
    {
        return array_filter([
            'from' => $this->fromDay(),
            'to' => $this->toDay(),
            'log_name' => $this->logName?->value,
            'event' => $this->event?->value,
            'causer_id' => $this->causerId,
            'subject_type' => $this->subjectType?->value,
        ], fn (mixed $value): bool => $value !== null);
    }
}
