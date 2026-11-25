<?php

namespace App\Services\Export\Definitions;

use App\Enums\AuditEvent;
use App\Enums\AuditLogName;
use App\Enums\AuditSubjectType;
use App\Enums\Permission;
use App\Models\User;
use App\Repositories\Contracts\AuditLogRepository;
use App\Services\Audit\AuditFilters;
use App\Services\Audit\AuditRowPresenter;
use App\Services\Export\ExcelOnlyDefinition;
use App\Services\Export\ExportCriteria;
use Illuminate\Validation\Rule;

/** The audit trail (FR-AUD-03): newest first, filtered by the same period and fields as the screen. */
final class AuditLogExport extends ExcelOnlyDefinition
{
    public const KEY = 'activity_log';

    private const COLUMN_KEYS = ['time', 'causer', 'log', 'event', 'subject', 'details'];

    public function __construct(
        private readonly AuditLogRepository $entries,
        private readonly AuditRowPresenter $presenter,
    ) {}

    public function key(): string
    {
        return self::KEY;
    }

    public function title(): string
    {
        return (string) __('audit.export_title');
    }

    public function fileStem(): string
    {
        return 'audit-log';
    }

    public function permissions(): array
    {
        return [Permission::AuditView->value];
    }

    public function rules(): array
    {
        return [
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'log_name' => ['nullable', Rule::enum(AuditLogName::class)],
            'event' => ['nullable', Rule::enum(AuditEvent::class)],
            'causer_id' => ['nullable', 'integer', 'min:1'],
            'subject_type' => ['nullable', Rule::enum(AuditSubjectType::class)],
        ];
    }

    public function criteria(array $input, User $user): ExportCriteria
    {
        return $this->forFilters(AuditFilters::fromInput($input));
    }

    public function forFilters(AuditFilters $filters): ExportCriteria
    {
        return new ExportCriteria(query: $filters);
    }

    public function columns(ExportCriteria $criteria): array
    {
        return array_values((array) __('audit.columns'));
    }

    public function columnKeys(ExportCriteria $criteria): array
    {
        return self::COLUMN_KEYS;
    }

    public function textColumns(ExportCriteria $criteria): array
    {
        return [];
    }

    public function filterLines(ExportCriteria $criteria): array
    {
        $filters = $this->filters($criteria);
        $values = [
            'from' => $filters->from->toDateString(),
            'to' => $filters->to->toDateString(),
            'log_name' => $filters->logName?->label(),
            'event' => $filters->event?->label(),
            'causer_id' => $filters->causerId,
            'subject_type' => $filters->subjectType?->label(),
        ];

        $lines = [];
        foreach (array_filter($values, fn (mixed $value): bool => $value !== null) as $key => $value) {
            $lines[] = __("audit.filters.$key").' '.$value;
        }

        return $lines;
    }

    public function auditFilters(ExportCriteria $criteria): array
    {
        return $this->filters($criteria)->used();
    }

    public function rows(ExportCriteria $criteria): iterable
    {
        return $this->entries->stream($this->filters($criteria))->map($this->presenter->forExport(...));
    }

    private function filters(ExportCriteria $criteria): AuditFilters
    {
        /** @var AuditFilters */
        return $criteria->query;
    }
}
