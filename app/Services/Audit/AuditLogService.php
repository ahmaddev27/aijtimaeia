<?php

namespace App\Services\Audit;

use App\Enums\AuditEvent;
use App\Enums\AuditLogName;
use App\Enums\AuditSubjectType;
use App\Exceptions\ExportLimitReached;
use App\Repositories\Contracts\AuditLogRepository;
use App\Services\Export\Definitions\AuditLogExport;
use App\Services\Export\ExportActor;
use App\Services\Export\ExportFormat;
use App\Services\Export\ExportManager;
use Closure;

/** Reads the audit trail for the screen and its export (FR-AUD-03, FR-AUD-04). It never changes an entry. */
class AuditLogService
{
    private const PER_PAGE = 50;

    public function __construct(
        private readonly AuditLogRepository $entries,
        private readonly AuditRowPresenter $presenter,
        private readonly ExportManager $exports,
        private readonly AuditLogExport $export,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function screen(AuditFilters $filters): array
    {
        $page = $this->entries->paginate($filters, self::PER_PAGE);

        return [
            'entries' => $page->through($this->presenter->forScreen(...)),
            'filters' => $this->filtersForForm($filters),
            'options' => $this->options(),
        ];
    }

    /** Streams the filtered entries as .xlsx to $output and audits the export with the rows written. */
    public function export(AuditFilters $filters, string $exporter, string $output = 'php://output'): int
    {
        return $this->exports->write($this->export, ExportFormat::Xlsx, $this->export->forFilters($filters), $exporter, $output);
    }

    /**
     * The export as a stream callback that already holds the user's lock and a system slot (FR-EXP-04), so a
     * refusal is answered, and logged, before the response starts.
     *
     * @return Closure(): mixed
     *
     * @throws ExportLimitReached
     */
    public function guardedExport(AuditFilters $filters, string $exporter, int $userId): Closure
    {
        return $this->exports->prepare(
            $this->export,
            ExportFormat::Xlsx,
            $this->export->forFilters($filters),
            ExportActor::trusted($userId, $exporter),
        )->stream;
    }

    /**
     * @return array<string, mixed>
     */
    private function filtersForForm(AuditFilters $filters): array
    {
        return [
            'from' => $filters->from->toDateString(),
            'to' => $filters->to->toDateString(),
            'log_name' => $filters->logName?->value,
            'event' => $filters->event?->value,
            'causer_id' => $filters->causerId,
            'subject_type' => $filters->subjectType?->value,
        ];
    }

    /**
     * @return array<string, list<array{value: string|int, label: string}>>
     */
    private function options(): array
    {
        return [
            'log_names' => array_map(fn (AuditLogName $c): array => ['value' => $c->value, 'label' => $c->label()], AuditLogName::cases()),
            'events' => array_map(fn (AuditEvent $c): array => ['value' => $c->value, 'label' => $c->label()], AuditEvent::cases()),
            'subject_types' => array_map(fn (AuditSubjectType $c): array => ['value' => $c->value, 'label' => $c->label()], AuditSubjectType::cases()),
            'users' => array_map(fn (array $u): array => ['value' => $u['id'], 'label' => $u['name']], $this->entries->causerOptions()),
        ];
    }
}
