<?php

namespace App\Services\Audit;

use App\Enums\AuditEvent;
use App\Enums\AuditLogName;
use App\Enums\AuditSubjectType;
use App\Exceptions\ExportLimitReached;
use App\Repositories\Contracts\AuditLogRepository;
use App\Services\Export\ExcelStreamWriter;
use App\Services\Export\ExportConcurrencyGuard;
use Carbon\CarbonImmutable;

/** Reads the audit trail for the screen and its export (FR-AUD-03, FR-AUD-04). It never changes an entry. */
class AuditLogService
{
    private const PER_PAGE = 50;

    public function __construct(
        private readonly AuditLogRepository $entries,
        private readonly AuditRowPresenter $presenter,
        private readonly ExcelStreamWriter $writer,
        private readonly AuditLogger $logger,
        private readonly ExportConcurrencyGuard $guard,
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

    /**
     * Streams the filtered entries as .xlsx to $output then records the export itself with the rows written.
     */
    public function export(AuditFilters $filters, string $exporter, string $output = 'php://output'): int
    {
        $rows = $this->writer->write(
            $output,
            __('audit.export_title'),
            $this->filterLines($filters),
            $exporter,
            CarbonImmutable::now(),
            array_values(__('audit.columns')),
            $this->entries->stream($filters)->map($this->presenter->forExport(...)),
        );
        // Logged after the stream so the export entry is not part of its own sheet and `rows` matches the file.
        $this->logger->exported('activity_log', $filters->used(), $rows);

        return $rows;
    }

    /**
     * The export as a stream callback that already holds the user's lock and a system slot (FR-EXP-04), so a
     * refusal is answered, and logged, before the response starts.
     *
     * @return \Closure(): mixed
     *
     * @throws ExportLimitReached
     */
    public function guardedExport(AuditFilters $filters, string $exporter, int $userId): \Closure
    {
        try {
            return $this->guard->guarded($userId, fn () => $this->export($filters, $exporter));
        } catch (ExportLimitReached $refused) {
            $this->logger->exportRefused('activity_log', $filters->used(), $refused->reason);

            throw $refused;
        }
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

    /**
     * @return list<string>
     */
    private function filterLines(AuditFilters $filters): array
    {
        $values = [
            'from' => $filters->from->toDateString(),
            'to' => $filters->to->toDateString(),
            'log_name' => $filters->logName?->label(),
            'event' => $filters->event?->label(),
            'causer_id' => $filters->causerId,
            'subject_type' => $filters->subjectType?->label(),
        ];

        $lines = [];
        foreach (array_filter($values, fn (mixed $v): bool => $v !== null) as $key => $value) {
            $lines[] = __("audit.filters.$key").' '.$value;
        }

        return $lines;
    }
}
