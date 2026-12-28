<?php

use App\Services\Reports\DashboardShortcuts;
use App\Services\Reports\PersonReportFilters;
use Illuminate\Support\Facades\Lang;

/** Arrays that are returned whole as validator attribute names, so their dotted keys are looked up by Laravel itself. */
const WHOLE_ARRAY_EXCEPTIONS = [
    'case_study_create.attributes' => 'CaseStudyFieldRules::attributes() returns it whole as validator attribute names',
    'external_cases.attributes' => 'ExternalCaseFieldRules::attributes() returns it whole as validator attribute names',
];

/** @return list<string> every dotted key found below the top level, as "group.path" */
function dottedKeys(array $lines, string $path, bool $top = true): array
{
    $found = [];

    foreach ($lines as $key => $value) {
        $here = $path.'.'.$key;
        $isDotted = ! $top && str_contains((string) $key, '.');
        $isDotted && ! array_key_exists($path, WHOLE_ARRAY_EXCEPTIONS) && $found[] = $here;
        is_array($value) && ! array_key_exists($here, WHOLE_ARRAY_EXCEPTIONS) && $found = [...$found, ...dottedKeys($value, $here, false)];
    }

    return $found;
}

it('has no dotted key below the top level of any Arabic language file', function (): void {
    $found = [];

    foreach (glob(lang_path('ar/*.php')) as $file) {
        $found = [...$found, ...dottedKeys(require $file, basename($file, '.php'))];
    }

    expect($found)->toBe([]);
});

it('resolves every dashboard shortcut label to Arabic text, never to its key', function (): void {
    $screens = (new ReflectionClassConstant(DashboardShortcuts::class, 'SCREENS'))->getValue();

    foreach (array_column($screens, 0) as $screenKey) {
        $key = 'dashboard.shortcuts.'.str_replace('.', '_', $screenKey);

        expect(Lang::has($key, 'ar'))->toBeTrue("missing {$key}")
            ->and(__($key))->toMatch('/\p{Arabic}/u');
    }
});

it('resolves every dynamically built translation key', function (string $prefix, array $names): void {
    foreach ($names as $name) {
        expect(Lang::has("{$prefix}.{$name}", 'ar'))->toBeTrue("missing {$prefix}.{$name}");
    }
})->with([
    'disbursement flash' => ['disbursements.done', ['approved', 'rejected', 'reverted']],
    'rejected searches' => ['persons.errors', ['invalid_number', 'name_too_short']],
    'search and write attributes' => ['persons.attributes', [
        'q', 'governorate_id', 'sector_id', 'region_id', 'org_task_id', 'committee_id', 'is_leadership', 'in_allowance_list',
        'id_status', 'is_verified', 'gender', 'source', 'case_study_status', 'sort', 'dir', 'page', 'per_page',
        'full_name', 'national_id', 'birth_date', 'marital_status', 'address', 'phone_primary', 'phone_secondary',
    ]],
    'data review fields' => ['data_reviews.fields', ['full_name', 'phone_primary', 'gender', 'governorate', 'sector', 'region']],
    'data review errors' => ['data_reviews.errors', ['value_missing', 'value_required']],
    'audit details' => ['audit.details', [
        'ip', 'table', 'filter_keys', 'text_lengths', 'rows', 'granted', 'revoked', 'type', 'format', 'columns', 'refused',
        'applied', 'key', 'action', 'fields', 'exempt', 'roles', 'permissions', 'resolution', 'status', 'person_id', 'batch', 'batch_deleted', 'roles_changed',
        'people', 'received', 'not_received', 'review', 'not_found', 'duplicates', 'amount_differs', 'date_differs', 'ignored',
    ]],
    'sheet check receipt types' => ['sheet_check.types', ['study', 'external']],
    'sheet check sheets' => ['sheet_check.export.sheets', ['received', 'not_received', 'review']],
    'sheet check columns' => ['sheet_check.export.columns', [
        'serial', 'row', 'file_name', 'registry_name', 'national_id', 'file_id', 'governorate', 'sector', 'region', 'task',
        'count', 'dates', 'amounts', 'numbers', 'types', 'reason', 'review_reason', 'candidates', 'notes',
    ]],
    'structure check sheets' => ['structure_check.export.sheets', ['summary', 'all', 'differences', 'missing', 'choose', 'repeated']],
    'structure check columns' => ['structure_check.export.columns', [
        'item', 'count', 'row', 'file_name', 'registry_name', 'file_id', 'registry_id', 'id_check', 'name_check', 'status',
        'field', 'file_value', 'registry_value', 'governorate', 'sector', 'region', 'org_task', 'phone_primary', 'reason',
        'candidates', 'repeated_rows',
    ]],
    'external case delete errors' => ['external_cases.errors', ['delete_needs_revert']],
    'case study edit errors' => ['case_studies.errors', [
        'not_pending_update', 'delete_needs_revert', 'disbursement_changed', 'money_not_disbursed',
        'letter_day', 'letter_day_currency', 'letter_currency',
    ]],
    'case study edit flashes' => ['case_studies', ['updated', 'updated_letter']],
    'case study permission errors' => ['case_study_create.errors', ['update_forbidden', 'create_person_forbidden']],
    'person update messages' => ['person_update', [
        'unsupported_field', 'full_name_required', 'national_id_invalid', 'national_id_taken', 'phone_invalid',
        'lookup_invalid', 'birth_date_invalid', 'address_too_long', 'gender_invalid', 'marital_status_invalid',
    ]],
    'fortify status slugs' => ['auth.status', ['password-updated', 'profile-information-updated']],
    'report lists' => ['reports_persons.lists', [PersonReportFilters::LIST_LEADERSHIP, PersonReportFilters::LIST_ALLOWANCE]],
    'unlinked counts' => ['reports_persons.unlinked', ['governorate', 'sector', 'region', 'org_task']],
    'report attributes' => ['reports_persons.attributes', ['governorate_id', 'sector_id', 'committee_id', 'list', 'type', 'status']],
]);

it('has a title and columns for every person report export', function (string $key): void {
    expect(Lang::has("reports_persons.export.{$key}.title", 'ar'))->toBeTrue()
        ->and(Lang::get("reports_persons.export.{$key}.columns", [], 'ar'))->toBeArray()->not->toBeEmpty();
})->with(['persons_structure', 'persons_tasks', 'persons_lists', 'persons_quality']);

it('translates the vendor JSON strings that reach users', function (string $english): void {
    expect(Lang::has($english, 'ar'))->toBeTrue()
        ->and(__($english))->not->toBe($english)->toMatch('/\p{Arabic}/u');
})->with([
    'The provided password was incorrect.',
    'This action is unauthorized.',
    'Not Found',
    'Server Error',
]);
