<?php

use App\Services\Reports\DashboardShortcuts;
use App\Services\Reports\PersonReportFilters;
use Illuminate\Support\Facades\Lang;

/** Arrays that are returned whole as validator attribute names, so their dotted keys are looked up by Laravel itself. */
const WHOLE_ARRAY_EXCEPTIONS = [
    'case_study_create.attributes' => 'CaseStudyFieldRules::attributes() returns it whole as validator attribute names',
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
        'applied', 'key', 'action', 'fields', 'exempt', 'roles', 'permissions', 'resolution', 'status', 'person_id',
    ]],
    'audit export filters' => ['audit.filters', ['from', 'to', 'log_name', 'event', 'causer_id', 'subject_type']],
    'case study edit errors' => ['case_studies.errors', ['not_pending_update', 'not_pending_delete']],
    'case study export filters' => ['case_studies.filter_lines', [
        'status', 'date_from', 'date_to', 'governorate_id', 'creator_id', 'outgoing_number', 'outgoing_year', 'currency',
    ]],
    'case study permission errors' => ['case_study_create.errors', ['update_forbidden', 'create_person_forbidden']],
    'person export filters' => ['export.person_filters', [
        'q', 'governorate_id', 'sector_id', 'region_id', 'org_task_id', 'committee_id', 'is_leadership', 'in_allowance_list',
        'case_study_status', 'id_status', 'is_verified', 'gender', 'source',
    ]],
    'lookup alias messages' => ['lookups.messages', [
        'alias_empty', 'target_missing', 'alias_taken', 'scope_invalid', 'target_out_of_scope',
    ]],
    'person update messages' => ['person_update', [
        'unsupported_field', 'full_name_required', 'national_id_invalid', 'national_id_taken', 'phone_invalid',
        'lookup_invalid', 'birth_date_invalid', 'address_too_long', 'gender_invalid', 'marital_status_invalid',
    ]],
    'fortify status slugs' => ['auth.status', ['password-updated', 'profile-information-updated', 'two-factor-authentication-enabled', 'two-factor-authentication-confirmed', 'two-factor-authentication-disabled', 'recovery-codes-generated']],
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
    'The provided two factor authentication code was invalid.',
    'The provided two factor recovery code was invalid.',
    'This action is unauthorized.',
    'Not Found',
    'Server Error',
]);
