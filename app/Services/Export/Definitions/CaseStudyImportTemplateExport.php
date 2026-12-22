<?php

namespace App\Services\Export\Definitions;

use App\Enums\Currency;
use App\Enums\Gender;
use App\Enums\HousingType;
use App\Enums\MaritalStatus;
use App\Enums\Permission;
use App\Models\BudgetFund;
use App\Models\User;
use App\Repositories\Contracts\BudgetFundRepository;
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
class CaseStudyImportTemplateExport extends ExcelOnlyDefinition implements DedicatedRouteExport, WorkbookDefinition
{
    public const KEY = 'case_study_import_template';

    protected const INSTRUCTION_KEYS = ['column', 'required', 'format', 'allowed', 'example'];

    /** In the order of the lists of `allowedRows()`: the columns of the sheet follow the lists, not this list. */
    protected const ALLOWED_KEYS = ['governorate', 'disbursement_source', 'marital_status', 'gender', 'currency', 'committee'];

    public function __construct(protected readonly LookupMapCache $lookups, protected readonly BudgetFundRepository $funds) {}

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
        return array_values($this->headers());
    }

    public function columnKeys(ExportCriteria $criteria): array
    {
        return array_keys($this->headers());
    }

    public function columnHeadings(): array
    {
        return $this->headers();
    }

    public function filterLabels(): array
    {
        return [];
    }

    public function textColumns(ExportCriteria $criteria): array
    {
        return array_values(array_filter([
            array_search('national_id', $this->columnKeys($criteria), true),
            array_search('phone_primary', $this->columnKeys($criteria), true),
        ], 'is_int'));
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
            new ExportSheet('allowed', $this->sheetName('allowed'), $this->headings('allowed_columns', $this->allowedKeys()), $this->allowedKeys(), $this->allowedRows()),
        ];
    }

    public function auditDetails(array $counts): array
    {
        return ['type' => $this->key(), 'format' => 'xlsx'];
    }

    /** @return array<string, string> column key => header, in the order of the template */
    protected function headers(): array
    {
        return array_combine(CaseImportColumns::TEMPLATE, array_map(fn (string $key): string => CaseImportColumns::HEADERS[$key], CaseImportColumns::TEMPLATE));
    }

    /** @return list<string> the lists of the "allowed values" sheet */
    protected function allowedKeys(): array
    {
        return self::ALLOWED_KEYS;
    }

    /** @return list<list<string>> */
    private function instructionRows(): array
    {
        $rows = [];

        foreach ($this->headers() as $key => $header) {
            $text = (array) __("case_study_import.template.instructions.$key");
            $rows[] = [$header, (string) __('case_study_import.template.required.'.$text['required']), $text['format'], $text['allowed'], $text['example']];
        }

        return $rows;
    }

    /** @return list<list<string|null>> the lists side by side, one value per row */
    private function allowedRows(): array
    {
        $governorates = array_values($this->lookups->governorates());
        $lists = array_values(array_intersect_key([
            'governorate' => $governorates,
            // A «جهة الصرف» is a governorate or a fund, so its column lists both, in the order of the disbursement dialog.
            'disbursement_source' => [...$governorates, ...$this->funds->active()->map(fn (BudgetFund $fund): string => $fund->name)->values()->all()],
            'housing_type' => array_map(fn (HousingType $case): string => $case->label(), HousingType::cases()),
            'marital_status' => array_map(fn (MaritalStatus $case): string => $case->label(), MaritalStatus::cases()),
            'gender' => array_map(fn (Gender $case): string => $case->label(), Gender::cases()),
            'currency' => array_map(fn (Currency $case): string => $case->label(), Currency::cases()),
            'committee' => array_values($this->lookups->activeCommittees()),
        ], array_flip($this->allowedKeys())));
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
