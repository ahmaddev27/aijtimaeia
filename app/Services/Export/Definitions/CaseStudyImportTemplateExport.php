<?php

namespace App\Services\Export\Definitions;

use App\Enums\Currency;
use App\Enums\Gender;
use App\Enums\HousingType;
use App\Enums\MaritalStatus;
use App\Enums\Permission;
use App\Models\User;
use App\Services\Export\DedicatedRouteExport;
use App\Services\Export\ExcelOnlyDefinition;
use App\Services\Export\ExportCriteria;
use App\Services\Export\ExportSheet;
use App\Services\Export\WorkbookDefinition;
use App\Services\Import\CaseStudies\CaseImportColumns;
use App\Services\Lookups\LookupMapCache;

/**
 * The template of the case-study import (issue #253): the sheet to fill (a header row only), the instructions of each
 * column, and the allowed values. It holds no personal data. It is a workbook with its own route, so the shared
 * `exports/{type}` route answers 404 for it, like the registry copy.
 */
final class CaseStudyImportTemplateExport extends ExcelOnlyDefinition implements DedicatedRouteExport, WorkbookDefinition
{
    public const KEY = 'case_study_import_template';

    private const INSTRUCTION_KEYS = ['column', 'required', 'format', 'allowed', 'example'];

    private const ALLOWED_KEYS = ['governorate', 'housing_type', 'marital_status', 'gender', 'currency'];

    public function __construct(private readonly LookupMapCache $lookups) {}

    public function key(): string
    {
        return self::KEY;
    }

    public function title(): string
    {
        return (string) __('case_study_import.template.title');
    }

    public function fileStem(): string
    {
        return 'case-study-import-template';
    }

    public function permissions(): array
    {
        return [Permission::CaseStudiesImport->value];
    }

    public function rules(): array
    {
        return [];
    }

    public function criteria(array $input, User $user): ExportCriteria
    {
        return new ExportCriteria;
    }

    public function columns(ExportCriteria $criteria): array
    {
        return array_values(CaseImportColumns::HEADERS);
    }

    public function columnKeys(ExportCriteria $criteria): array
    {
        return array_keys(CaseImportColumns::HEADERS);
    }

    public function columnHeadings(): array
    {
        return CaseImportColumns::HEADERS;
    }

    public function filterLabels(): array
    {
        return [];
    }

    public function textColumns(ExportCriteria $criteria): array
    {
        return [0, 5];
    }

    public function auditFilters(ExportCriteria $criteria): array
    {
        return [];
    }

    public function rows(ExportCriteria $criteria): iterable
    {
        return [];
    }

    public function sheets(ExportCriteria $criteria): array
    {
        return [
            new ExportSheet('cases', $this->sheetName('cases'), $this->columns($criteria), $this->columnKeys($criteria), [], $this->textColumns($criteria)),
            new ExportSheet('instructions', $this->sheetName('instructions'), $this->headings('instruction_columns', self::INSTRUCTION_KEYS), self::INSTRUCTION_KEYS, $this->instructionRows()),
            new ExportSheet('allowed', $this->sheetName('allowed'), $this->headings('allowed_columns', self::ALLOWED_KEYS), self::ALLOWED_KEYS, $this->allowedRows()),
        ];
    }

    public function auditDetails(array $counts): array
    {
        return ['type' => self::KEY, 'format' => 'xlsx'];
    }

    /** @return list<list<string>> */
    private function instructionRows(): array
    {
        $rows = [];

        foreach (CaseImportColumns::HEADERS as $key => $header) {
            $text = (array) __("case_study_import.template.instructions.$key");
            $rows[] = [$header, (string) __('case_study_import.template.required.'.$text['required']), $text['format'], $text['allowed'], $text['example']];
        }

        return $rows;
    }

    /** @return list<list<string|null>> the lists side by side, one value per row */
    private function allowedRows(): array
    {
        $lists = [
            array_values($this->lookups->governorates()),
            array_map(fn (HousingType $case): string => $case->label(), HousingType::cases()),
            array_map(fn (MaritalStatus $case): string => $case->label(), MaritalStatus::cases()),
            array_map(fn (Gender $case): string => $case->label(), Gender::cases()),
            array_map(fn (Currency $case): string => $case->label(), Currency::cases()),
        ];
        $height = max(array_map('count', $lists));

        return array_map(fn (int $line): array => array_map(fn (array $list): ?string => $list[$line] ?? null, $lists), range(0, $height - 1));
    }

    /**
     * @param  list<string>  $keys
     * @return list<string>
     */
    private function headings(string $group, array $keys): array
    {
        return array_map(fn (string $key): string => (string) __("case_study_import.template.$group.$key"), $keys);
    }

    private function sheetName(string $key): string
    {
        return (string) __("case_study_import.template.sheets.$key");
    }
}
