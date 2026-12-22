<?php

namespace App\Services\Export\Definitions;

use App\Enums\Permission;
use App\Services\Governorate\Cases\GovernorateCaseColumns;
use App\Services\Import\CaseStudies\CaseImportColumns;
use App\Services\Import\CaseStudies\ImportAllowedValues;

/**
 * The template of the governorate's own case import (#263): the same sheet, instructions and allowed values as the
 * case-study template, with the columns of the manual form only. It holds no personal data and has its own route in
 * the governorate portal, so the shared `exports/{type}` route answers 404 for it.
 */
final class GovernorateCaseImportTemplateExport extends CaseStudyImportTemplateExport
{
    public const KEY = 'governorate_case_import_template';

    public function key(): string
    {
        return self::KEY;
    }

    public function title(): string
    {
        return (string) __('governorate_cases.template.title');
    }

    public function fileStem(): string
    {
        return 'governorate-cases-import-template';
    }

    public function permissions(): array
    {
        return [Permission::MemberRequestsAdd->value];
    }

    protected function headers(): array
    {
        return array_intersect_key(CaseImportColumns::HEADERS, array_flip(GovernorateCaseColumns::KEYS));
    }

    protected function allowedKeys(): array
    {
        return ImportAllowedValues::GOVERNORATE_KEYS;
    }
}
