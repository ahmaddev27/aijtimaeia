<?php

namespace App\Services\Export\Definitions;

use App\Enums\CaseStudyStatus;
use App\Enums\Currency;
use App\Enums\ListDateBasis;
use App\Enums\Permission;
use App\Models\User;
use App\Repositories\Contracts\CaseStudyListRepository;
use App\Services\CaseStudies\CaseStudyListFilters;
use App\Services\CaseStudies\CaseStudyListRows;
use App\Services\Export\ExcelOnlyDefinition;
use App\Services\Export\ExportCriteria;
use Generator;
use Illuminate\Validation\Rule;

/**
 * The studies a list filter matches (FR-CS-08). It takes the same filters as the screen (CaseStudyListFilters), so the
 * pending list can reuse it with `forFilters()`. Rows are read in id order in chunks of BATCH_SIZE; names come from two
 * `whereIn` queries per chunk. Amount and currency are separate columns and amounts are never added together.
 */
final class CaseStudiesExport extends ExcelOnlyDefinition
{
    public const KEY = 'case_studies';

    public const BATCH_SIZE = 1000;

    private const COLUMN_KEYS = [
        'number', 'letter_date', 'person_name', 'governorate', 'amount', 'currency', 'status', 'creator', 'created_at', 'sender',
    ];

    public function __construct(
        private readonly CaseStudyListRepository $studies,
        private readonly CaseStudyListRows $rows,
    ) {}

    public function key(): string
    {
        return self::KEY;
    }

    public function title(): string
    {
        return (string) __('case_studies.export_title');
    }

    public function fileStem(): string
    {
        return 'case-studies';
    }

    public function permissions(): array
    {
        return [Permission::CaseStudiesExport->value];
    }

    public function rules(): array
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
        ];
    }

    public function criteria(array $input, User $user): ExportCriteria
    {
        return $this->forFilters(CaseStudyListFilters::fromInput($input));
    }

    public function forFilters(CaseStudyListFilters $filters): ExportCriteria
    {
        return new ExportCriteria(query: $filters);
    }

    public function columns(ExportCriteria $criteria): array
    {
        return array_values((array) __('case_studies.columns'));
    }

    public function columnKeys(ExportCriteria $criteria): array
    {
        return self::COLUMN_KEYS;
    }

    /** @return array<string, string> every column key the definition can write, with its Arabic heading */
    public function columnHeadings(): array
    {
        return (array) __('case_studies.columns');
    }

    public function textColumns(ExportCriteria $criteria): array
    {
        return [];
    }

    /** @return array<string, string> the Arabic name of every filter this table can use, the one the filter screen already shows */
    public function filterLabels(): array
    {
        return (array) __('case_studies.attributes');
    }

    public function auditFilters(ExportCriteria $criteria): array
    {
        return array_map(fn (): bool => true, $this->filters($criteria)->used());
    }

    /** @return Generator<int, list<scalar|null>> */
    public function rows(ExportCriteria $criteria): iterable
    {
        foreach ($this->studies->stream($this->filters($criteria), self::BATCH_SIZE)->chunk(self::BATCH_SIZE) as $chunk) {
            foreach ($this->rows->present($chunk->all()) as $row) {
                yield [
                    $row['number'],
                    $row['letter_date'],
                    $row['person_name'],
                    $row['governorate'],
                    $row['amount'] === null ? null : (float) $row['amount'],
                    $row['currency_label'],
                    $row['status']['label'],
                    $row['creator'],
                    $row['created_at'],
                    $row['sender'],
                ];
            }
        }
    }

    private function filters(ExportCriteria $criteria): CaseStudyListFilters
    {
        /** @var CaseStudyListFilters */
        return $criteria->query;
    }
}
