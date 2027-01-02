<?php

namespace Tests\Support;

use App\Enums\RoleName;
use App\Models\CaseStudy;
use App\Models\User;
use Illuminate\Routing\Route as LaravelRoute;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Role;

final class AuthorizationHelpers
{
    public static function superAdmin(): User
    {
        Role::findOrCreate(RoleName::SuperAdmin->value, 'web');

        return tap(User::factory()->create())->assignRole(RoleName::SuperAdmin->value);
    }

    /**
     * Every route guarded by a permission or a gate, with the permission it needs.
     * A null permission means super admin only (a gate such as viewHorizon).
     * Add a row in the same commit that adds the route, or the route-permissions test fails.
     *
     * @return array<string, array{0: string, 1: ?string, 2: array<string, mixed>}>
     */
    public static function guardedRoutes(): array
    {
        return [
            'horizon dashboard' => ['horizon.index', null, []],
            'horizon stats api' => ['horizon.stats.index', null, []],
            'pulse dashboard' => ['pulse', null, []],
            'roles matrix' => ['roles.index', 'roles.manage', []],
            'roles create' => ['roles.store', 'roles.manage', []],
            'roles matrix save' => ['roles.matrix.update', 'roles.manage', []],
            'roles rename' => ['roles.update', 'roles.manage', ['role' => 999999]],
            'audit screen' => ['audit.index', 'audit.view', []],
            'audit export' => ['audit.export', 'audit.view', []],
            'audit wipe' => ['audit.wipe', null, []],
            'roles delete' => ['roles.destroy', 'roles.manage', ['role' => 999999]],
            'person search' => ['persons.index', 'persons.view', []],
            'person columns update' => ['persons.columns.update', 'persons.view', []],
            'person details' => ['persons.show', 'persons.view', ['person' => 999999]],
            'person export' => ['persons.export', 'persons.export', ['q' => 'اختبار']],
            'person create form' => ['persons.create', 'persons.create', []],
            'person store' => ['persons.store', 'persons.create', []],
            'person edit form' => ['persons.edit', 'persons.update', ['person' => 999999]],
            'person update' => ['persons.update', 'persons.update', ['person' => 999999]],
            'person role add' => ['persons.roles.store', 'persons.update', ['person' => 999999]],
            'person role delete' => ['persons.roles.destroy', 'persons.update', ['person' => 999999, 'role' => 999999]],
            'person delete' => ['persons.destroy', 'persons.delete', ['person' => 999999]],
            'person restore' => ['persons.restore', 'persons.delete', ['person' => 999999]],
            'users list' => ['admin.users.index', 'users.manage', []],
            'users create form' => ['admin.users.create', 'users.manage', []],
            'data reviews list' => ['admin.data-reviews.index', 'data_review.manage', []],
            'data reviews export' => ['admin.data-reviews.export', 'data_review.manage', []],
            'lookups list' => ['admin.lookups.index', 'lookups.manage', []],
            'lookup create' => ['admin.lookups.store', 'lookups.manage', ['type' => 'org_task']],
            'lookup update' => ['admin.lookups.update', 'lookups.manage', ['type' => 'org_task', 'id' => 999999]],
            'lookup delete' => ['admin.lookups.destroy', 'lookups.manage', ['type' => 'org_task', 'id' => 999999]],
            'case study letter' => ['case-studies.letter', 'case_studies.print', ['caseStudy' => fn () => CaseStudy::factory()->create()->getKey()]],
            'martyrs list' => ['martyrs.index', 'martyrs.view', []],
            'martyr show' => ['martyrs.show', 'martyrs.view', ['martyr' => 999999]],
            'martyr create form' => ['martyrs.create', 'martyrs.manage', []],
            'martyr store' => ['martyrs.store', 'martyrs.manage', []],
            'martyr edit' => ['martyrs.edit', 'martyrs.manage', ['martyr' => 999999]],
            'martyr update' => ['martyrs.update', 'martyrs.manage', ['martyr' => 999999]],
            'martyr update approve' => ['martyrs.updates.approve', 'martyrs.manage', ['update' => 999999]],
            'martyr update reject' => ['martyrs.updates.reject', 'martyrs.manage', ['update' => 999999]],
            'data copy page' => ['admin.data-copy.index', 'data.export_full', []],
            'governorate accounts page' => ['admin.governorate-accounts.index', 'users.manage', []],
            'incoming letters list' => ['incoming-letters.index', 'governorate_letters.view', []],
            'incoming letter show' => ['incoming-letters.show', 'governorate_letters.view', ['letter' => 999999]],
            'incoming letter request' => ['incoming-letters.requests.show', 'governorate_letters.view', ['letter' => 999999, 'memberRequest' => 999999]],
            'incoming letter pdf' => ['incoming-letters.pdf', 'governorate_letters.print', ['letter' => 999999]],
            'incoming letter word' => ['incoming-letters.word', 'governorate_letters.print', ['letter' => 999999]],
            'intake tickets page' => ['admin.intake-tickets.index', 'intake_tickets.manage', []],
            'intake generate' => ['admin.intake-tickets.generate', 'intake_tickets.manage', []],
            'intake revoke all' => ['admin.intake-tickets.revoke-all', 'intake_tickets.manage', []],
            'intake ticket note' => ['admin.intake-tickets.note', 'intake_tickets.manage', ['ticket' => 999999]],
            'intake ticket revoke' => ['admin.intake-tickets.revoke', 'intake_tickets.manage', ['ticket' => 999999]],
            'intake ticket reveal' => ['admin.intake-tickets.reveal', 'intake_tickets.manage', ['ticket' => 999999]],
            'budgets report' => ['budgets.index', 'budgets.view', []],
            'governorate budget page' => ['budgets.governorates.show', 'budgets.view', ['governorate' => 999999]],
            'governorate budget entry' => ['budgets.entries.store', 'budgets.manage', ['governorate' => 999999]],
            'fund budget page' => ['budgets.funds.show', 'budgets.view', ['fund' => 999999]],
            'fund budget entry' => ['budgets.funds.entries.store', 'budgets.manage', ['fund' => 999999]],
            'monthly budget page' => ['budgets.monthly.edit', 'budgets.manage', []],
            'monthly budget save' => ['budgets.monthly.update', 'budgets.manage', []],
            'budget funds page' => ['budgets.funds.index', 'budgets.manage', []],
            'budget fund add' => ['budgets.funds.store', 'budgets.manage', []],
            'budget fund switch' => ['budgets.funds.update', 'budgets.manage', ['fund' => 999999]],
            'member intake page' => ['admin.member-intake.index', 'member_requests.toggle_intake', []],
            'member intake switch' => ['admin.member-intake.update', 'member_requests.toggle_intake', ['governorate' => 999999]],
            'letter settings' => ['admin.letter-settings.edit', 'settings.manage', []],
            'letter settings update' => ['admin.letter-settings.update', 'settings.manage', []],
            'letter header image upload' => ['admin.letter-settings.header-image.store', 'settings.manage', []],
            'letter header image delete' => ['admin.letter-settings.header-image.destroy', 'settings.manage', []],
            'letter next number' => ['admin.letter-settings.next-number', 'settings.manage', []],
            'dashboard stats' => ['dashboard.stats', 'reports.view', []],
            'case studies list' => ['case-studies.index', 'case_studies.view', []],
            'case studies export' => ['case-studies.export', 'case_studies.export', []],
            'case studies bulk delete' => ['case-studies.bulk-destroy', 'case_studies.delete', []],
            'case study delete' => ['case-studies.destroy', 'case_studies.delete', ['caseStudy' => 999999]],
            'persons report: structure' => ['reports.structure', 'reports.view', []],
            'persons report: tasks' => ['reports.tasks', 'reports.view', []],
            'persons report: lists' => ['reports.lists', 'reports.view', []],
            'disbursements search' => ['disbursements.index', 'disbursements.view', []],
            'disbursements card' => ['disbursements.show', 'disbursements.view', ['caseStudy' => fn () => CaseStudy::factory()->create()->getKey()]],
            'disbursements approve' => ['disbursements.approve', 'disbursements.approve', ['caseStudy' => fn () => CaseStudy::factory()->create()->getKey()]],
            'disbursements reject' => ['disbursements.reject', 'disbursements.reject', ['caseStudy' => fn () => CaseStudy::factory()->create()->getKey()]],
            'disbursements revert' => ['disbursements.revert', 'disbursements.revert', ['caseStudy' => fn () => CaseStudy::factory()->create()->getKey()]],
            'case study create form' => ['case-studies.create', 'case_studies.create', []],
            'case study edit' => ['case-studies.edit', 'case_studies.update', ['caseStudy' => 999999]],
            'case study update' => ['case-studies.update', 'case_studies.update', ['caseStudy' => 999999]],
            'case study person search' => ['case-studies.person.search', 'case_studies.update', ['caseStudy' => 999999]],
            'case study person replace' => ['case-studies.person.update', 'case_studies.update', ['caseStudy' => 999999]],
            'case study import page' => ['case-studies.import.create', 'case_studies.import', []],
            'case study import template' => ['case-studies.import.template', 'case_studies.import', []],
            'case study import preview' => ['case-studies.import.preview', 'case_studies.import', []],
            'case study import store' => ['case-studies.import.store', 'case_studies.import', []],
            'case study show' => ['case-studies.show', 'case_studies.view', ['caseStudy' => fn () => CaseStudy::factory()->create()->getKey()]],
            'external cases list' => ['external-cases.index', 'external_cases.view', []],
            'external case create form' => ['external-cases.create', 'external_cases.create', []],
            'external case show' => ['external-cases.show', 'external_cases.view', ['externalCase' => 999999]],
            'external case edit' => ['external-cases.edit', 'external_cases.update', ['externalCase' => 999999]],
            'external case update' => ['external-cases.update', 'external_cases.update', ['externalCase' => 999999]],
            'external case delete' => ['external-cases.destroy', 'external_cases.delete', ['externalCase' => 999999]],
            'external case correspondence' => ['external-cases.correspondence.store', 'correspondences.create', ['externalCase' => 999999]],
            'external case letter' => ['external-cases.letter', 'external_cases.print', ['externalCase' => 999999]],
            'external disbursement card' => ['external-disbursements.show', 'disbursements.view', ['externalCase' => 999999]],
            'external disbursement approve' => ['external-disbursements.approve', 'disbursements.approve', ['externalCase' => 999999]],
            'external disbursement reject' => ['external-disbursements.reject', 'disbursements.reject', ['externalCase' => 999999]],
            'external disbursement revert' => ['external-disbursements.revert', 'disbursements.revert', ['externalCase' => 999999]],
            'external case batches list' => ['external-case-batches.index', 'external_cases.view', []],
            'external case batch create form' => ['external-case-batches.create', 'external_cases.batch', []],
            'external case batch show' => ['external-case-batches.show', 'external_cases.view', ['externalCaseBatch' => 999999]],
            'external case batch pdf' => ['external-case-batches.pdf', 'external_cases.print', ['externalCaseBatch' => 999999]],
            'external case batch excel' => ['external-case-batches.excel', 'external_cases.export', ['externalCaseBatch' => 999999]],
            'case study report' => ['reports.case-studies', 'reports.view', []],
            'disbursement report' => ['reports.disbursements', 'reports.view', []],
            'pending list' => ['disbursements.pending', 'disbursements.view', []],
            'correspondences list' => ['correspondences.index', 'correspondences.view', []],
            'correspondence create form' => ['correspondences.create', 'correspondences.create', []],
            'correspondence pdf' => ['correspondences.pdf', 'correspondences.view', ['correspondence' => 999999]],
            'correspondence word' => ['correspondences.word', 'correspondences.view', ['correspondence' => 999999]],
            'correspondence edit' => ['correspondences.edit', 'correspondences.create', ['correspondence' => 999999]],
            'correspondence update' => ['correspondences.update', 'correspondences.create', ['correspondence' => 999999]],
        ];
    }

    /**
     * Guarded routes that need a route parameter or a request body, so the shared dataset cannot
     * call them. Each is covered by its own 403 test (see tests/Feature/Admin/UserRoutePermissionsTest.php).
     *
     * @return list<string>
     */
    public static function guardedRoutesTestedElsewhere(): array
    {
        return [
            'admin.users.store',
            'admin.users.show',
            'admin.users.update',
            'admin.users.access.update',
            'admin.users.activate',
            'admin.users.deactivate',
            'admin.users.reset-password',
            'admin.governorate-accounts.store',
            'admin.governorate-accounts.reset-password',
            'admin.governorate-accounts.activate',
            'admin.governorate-accounts.deactivate',
            'governorate.member-requests.index',
            'governorate.member-requests.show',
            'governorate.member-requests.approve',
            'governorate.member-requests.reject',
            'governorate.cases.create',
            'governorate.cases.lookup',
            'governorate.cases.store',
            'governorate.cases.import.create',
            'governorate.cases.import.template',
            'governorate.cases.import.preview',
            'governorate.cases.import.store',
            'governorate.letters.index',
            'governorate.letters.create',
            'governorate.letters.store',
            'governorate.letters.show',
            'governorate.letters.pdf',
            'governorate.letters.word',
            'admin.data-reviews.resolve',
            'exports.download',
            'admin.data-copy.excel',
            'admin.data-copy.sql',
            'reports.quality',
            'case-studies.store',
            'case-studies.lookup-person',
            'case-studies.close-names',
            'case-studies.store-with-update',
            'case-studies.repeat',
            'external-cases.store',
            'external-cases.lookup-person',
            'external-case-batches.store',
            'correspondences.store',
            'external-cases.export',
            // Two and three permissions: tests/Feature/SheetCheck/SheetCheckRoutesTest.php.
            'sheet-check.index',
            'sheet-check.check',
            'sheet-check.export',
            // One and two permissions: tests/Feature/StructureCheck/StructureCheckTest.php.
            'structure-check.index',
            'structure-check.check',
            'structure-check.export',
            // Two to five permissions: tests/Feature/SavedLists/SavedListRoutesTest.php.
            'saved-lists.index',
            'saved-lists.create',
            'saved-lists.preview',
            'saved-lists.store',
            'saved-lists.show',
            'saved-lists.update',
            'saved-lists.destroy',
            'saved-lists.export',
            'saved-lists.rows.candidates',
            'saved-lists.rows.search',
            'saved-lists.rows.link',
            'saved-lists.rows.add',
            'saved-lists.rows.unlink',
            'saved-lists.rows.update',
            'saved-lists.rows.destroy',
            'saved-lists.add-missing',
            'saved-lists.settle-all',
            'saved-lists.rows.differences',
            'saved-lists.rows.differences.settle',
        ];
    }

    /**
     * Names of the application routes guarded by a `permission:` or `can:` middleware.
     *
     * @return list<string>
     */
    public static function protectedRouteNames(): array
    {
        $names = [];

        foreach (Route::getRoutes()->getRoutes() as $route) {
            if (self::isPermissionGuarded($route)) {
                $names[] = $route->getName() ?? $route->uri();
            }
        }

        return array_values(array_unique($names));
    }

    private static function isPermissionGuarded(LaravelRoute $route): bool
    {
        foreach ($route->gatherMiddleware() as $middleware) {
            if (is_string($middleware) && preg_match('/^(permission|can):/', $middleware)) {
                return true;
            }
        }

        return false;
    }
}
