<?php

namespace App\Services\Export\Definitions;

use App\Enums\Permission;
use App\Models\User;
use App\Repositories\Contracts\CaseStudyListRepository;
use App\Services\CaseStudies\CaseStudyListFilters;
use App\Services\CaseStudies\CaseStudyListRows;
use App\Services\Export\ExcelOnlyDefinition;
use App\Services\Export\ExportCriteria;
use App\Services\Export\StructureCells;
use Generator;

/**
 * The studies a list filter matches (FR-CS-08). It takes the same filters as the screen (CaseStudyListFilters), so the
 * pending list can reuse it with `forFilters()`. Rows are read in id order in chunks of BATCH_SIZE; names come from
 * `whereIn` queries per chunk, and the governorate, sector, region and task cells from StructureCells (#358). Amount and currency are separate columns and amounts are never added together.
 */
final class CaseStudiesExport extends ExcelOnlyDefinition
{
    public const KEY = 'case_studies';

    public const BATCH_SIZE = 1000;

    private const COLUMN_KEYS = [
        'number', 'letter_date', 'person_name', 'governorate', 'sector', 'region', 'task', 'amount', 'currency', 'status', 'creator', 'created_at', 'sender',
    ];

    public function __construct(
        private readonly CaseStudyListRepository $studies,
        private readonly CaseStudyListRows $rows,
        private readonly StructureCells $structure,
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
        return CaseStudyListFilters::exportRules();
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
            $studies = array_values($chunk->all());
            $structure = $this->structure->forStudies($studies);

            foreach ($this->rows->present($studies) as $index => $row) {
                yield [
                    $row['number'],
                    $row['letter_date'],
                    $row['person_name'],
                    ...$structure[$index],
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
