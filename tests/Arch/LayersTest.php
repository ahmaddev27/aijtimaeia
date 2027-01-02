<?php

use App\Http\Controllers\Admin\GovernorateAccountController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\CaseStudyLetterController;
use App\Http\Controllers\Concerns\StreamsGovernorateLetterFiles;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

arch('controllers do not touch the database directly')
    ->expect('App\Http\Controllers')
    ->not->toUse([DB::class, Builder::class, QueryBuilder::class, Model::class, 'App\Models', 'App\Repositories'])
    // These take the model only as a route-model-binding type hint or a policy class name (no query is built in the controller).
    ->ignoring([UserController::class, CaseStudyLetterController::class, GovernorateAccountController::class, StreamsGovernorateLetterFiles::class]);

arch('models hold no business logic')
    ->expect('App\Models')
    ->not->toUse(['App\Services', 'App\Repositories', 'App\Http', 'Inertia']);

arch('services know nothing about HTTP')
    ->expect('App\Services')
    ->not->toUse(['Illuminate\Http', 'Illuminate\Routing', 'Inertia', 'App\Http']);

arch('repository contracts are interfaces')
    ->expect('App\Repositories\Contracts')
    ->toBeInterfaces();

arch('eloquent repositories are classes with a Repository suffix')
    ->expect('App\Repositories\Eloquent')
    ->toBeClasses()
    ->toHaveSuffix('Repository');

// The export contracts (ExportDefinition, ProvidesTotals), its format enum, the import writer contract and the letter parties contract are not classes.
arch('services are classes')
    ->expect('App\Services')
    ->toBeClasses()
    ->ignoring(['App\Services\Export', 'App\Services\Import', 'App\Services\CaseStudies']);

arch('services have a Service suffix')
    ->expect('App\Services')
    ->toHaveSuffix('Service')
    // Only the top-level services carry the suffix. The sub-namespaces hold the helpers of one service family
    // (import readers, audit and export writers, filter value objects, lookup caches, PDF renderers), named after their role.
    // They stay exempt here because Pest's suffix rule takes one suffix; the role names are pinned per namespace by the
    // test below. `Export` and `Import` stay fully exempt: each is a wide family (definitions, mappers, drafts, readers)
    // with no short role list. `Disbursements` is not exempt: its only class is a *Service.
    ->ignoring([
        'App\Services\Audit',
        'App\Services\Backup',
        'App\Services\Budgets',
        'App\Services\CaseStudies',
        'App\Services\Correspondences',
        'App\Services\Councils',
        'App\Services\DataCopy',
        'App\Services\DataReview',
        'App\Services\Export',
        'App\Services\ExternalCases',
        'App\Services\Governorate',
        'App\Services\GovernorateAccounts',
        'App\Services\Import',
        'App\Services\Intake',
        'App\Services\Lookups',
        'App\Services\Martyrs',
        'App\Services\Pdf',
        'App\Services\Persons',
        'App\Services\Reports',
        'App\Services\SavedLists',
        'App\Services\Search',
        'App\Services\Settings',
        'App\Services\SheetCheck',
        'App\Services\Word',
        'App\Services\StructureCheck',
    ]);

/** The role words a helper class of each exempt sub-namespace may end in; a new role is a conscious addition here. */
const SERVICE_HELPER_ROLES = [
    'Audit' => ['Service', 'Presenter', 'Logger', 'Filters', 'Translator'],
    'Backup' => ['Service', 'Result', 'Exception', 'Command'],
    'Budgets' => ['Service', 'Calculator', 'Line', 'Month', 'Period', 'Ref', 'Style'],
    'DataCopy' => ['Service', 'Streamer', 'Exception'],
    'CaseStudies' => ['Service', 'Provider', 'Presenter', 'Filters', 'Study', 'Rules', 'Rows', 'Guard', 'Builder', 'Correction'],
    'Correspondences' => ['Service', 'Correspondence', 'Reason', 'Line'],
    'Councils' => ['Service', 'Exception', 'Row', 'File', 'Reader', 'Options', 'Report', 'Plan', 'Writer', 'Loader', 'Planner', 'Review', 'State', 'Context', 'Governorates', 'Ids'],
    'DataReview' => ['Filters'],
    'Governorate' => ['Service', 'Presenter', 'Filters', 'Builder', 'Printer', 'Outcomes', 'Totals'],
    'GovernorateAccounts' => ['Service', 'Presenter'],
    'Intake' => ['Service', 'Codec', 'Filters', 'Access', 'Result', 'Data', 'Input', 'People', 'Loader'],
    'ExternalCases' => ['Service', 'Presenter', 'Filters', 'Rules', 'Builder', 'Case', 'Summary', 'Rows', 'Query'],
    'Lookups' => ['Service', 'Notifier', 'Cache', 'Applier'],
    'Martyrs' => ['Service', 'Filters', 'Data', 'Rules', 'Result', 'Builder', 'Presenter'],
    'Pdf' => ['Renderer', 'Row', 'Data', 'Builder', 'Factory', 'Client', 'Document', 'Line', 'Mpdf'],
    'Persons' => ['Service', 'Presenter', 'Normalizer'],
    'Reports' => ['Service', 'Options', 'Filters', 'Totals', 'Shortcuts', 'Shaper', 'Nodes', 'Links', 'Definition', 'Calculator', 'Cache'],
    'SavedLists' => ['Verdict', 'Plan', 'Rules', 'Matcher', 'Planner', 'Writer', 'Reader', 'Presenter'],
    'Search' => ['Terms', 'Result', 'Query', 'Presenter', 'Ids', 'Filters', 'Criteria', 'Columns', 'Classifier', 'Cache'],
    'Settings' => ['Validator', 'Settings', 'Service'],
    'SheetCheck' => ['Options', 'Exception', 'File', 'Sheet', 'Columns', 'Row', 'Receipt', 'Entity', 'People', 'Result', 'Reader', 'Detector', 'Parser', 'Matcher', 'Index', 'Finder', 'Resolver', 'Presenter'],
    'Word' => ['Renderer', 'Builder'],
    'StructureCheck' => ['Verdict', 'Result', 'Reader', 'Presenter'],
];

it('keeps the helpers of each service sub-namespace to its known role names', function () {
    $bad = [];

    foreach (SERVICE_HELPER_ROLES as $namespace => $roles) {
        foreach (glob(base_path("app/Services/{$namespace}/*.php")) as $file) {
            $class = basename($file, '.php');
            $named = array_filter($roles, fn (string $role): bool => str_ends_with($class, $role));

            if ($named === []) {
                $bad[] = $namespace.'/'.$class;
            }
        }
    }

    expect($bad)->toBe([]);
});

it('keeps the helpers of the martyr import to its known role names', function () {
    $roles = ['Service', 'Columns', 'Detector', 'Exception', 'Options', 'Planner', 'Report', 'Row', 'Mapper', 'Reader', 'Parser'];
    $bad = array_filter(
        array_map(fn (string $file): string => basename($file, '.php'), glob(base_path('app/Services/Martyrs/Import/*.php'))),
        fn (string $class): bool => array_filter($roles, fn (string $role): bool => str_ends_with($class, $role)) === [],
    );

    expect(array_values($bad))->toBe([]);
});

it('knows every sub-namespace of App\Services', function () {
    $directories = array_map('basename', glob(base_path('app/Services/*'), GLOB_ONLYDIR));
    $known = [...array_keys(SERVICE_HELPER_ROLES), 'Export', 'Import', 'Disbursements'];

    expect(array_diff($directories, $known))->toBe([]);
});

arch('no debugging helpers are left in the code')
    ->expect(['dd', 'dump', 'ray', 'var_dump'])
    ->not->toBeUsed();

arch('the App\\Enums namespace holds only enums')
    ->expect('App\Enums')
    ->toBeEnums()
    ->ignoring('App\Enums\Contracts');
