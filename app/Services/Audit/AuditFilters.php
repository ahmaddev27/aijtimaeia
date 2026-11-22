<?php

namespace App\Services\Audit;

use App\Enums\AuditEvent;
use App\Enums\AuditLogName;
use App\Enums\AuditSubjectType;
use Carbon\CarbonImmutable;

/**
 * The filters of the audit screen. The period is always present, so every query is bounded by `created_at`
 * and can use an index (DATA_MODEL Q17).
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
        $to = filled($input['to'] ?? null) ? CarbonImmutable::parse($input['to']) : CarbonImmutable::now();
        $from = filled($input['from'] ?? null) ? CarbonImmutable::parse($input['from']) : $to->subDays(6);

        return new self(
            from: $from->startOfDay(),
            to: $to->endOfDay(),
            logName: filled($input['log_name'] ?? null) ? AuditLogName::from($input['log_name']) : null,
            event: filled($input['event'] ?? null) ? AuditEvent::from($input['event']) : null,
            causerId: filled($input['causer_id'] ?? null) ? (int) $input['causer_id'] : null,
            subjectType: filled($input['subject_type'] ?? null) ? AuditSubjectType::from($input['subject_type']) : null,
        );
    }

    /**
     * The filters in use, keyed by name: what the export logs (keys only) and prints in its header.
     *
     * @return array<string, string|int>
     */
    public function used(): array
    {
        return array_filter([
            'from' => $this->from->toDateString(),
            'to' => $this->to->toDateString(),
            'log_name' => $this->logName?->value,
            'event' => $this->event?->value,
            'causer_id' => $this->causerId,
            'subject_type' => $this->subjectType?->value,
        ], fn (mixed $value): bool => $value !== null);
    }
}
