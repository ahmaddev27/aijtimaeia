<?php

use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\CaseStudyLetterController;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

arch('controllers do not touch the database directly')
    ->expect('App\Http\Controllers')
    ->not->toUse([DB::class, Builder::class, QueryBuilder::class, Model::class, 'App\Models', 'App\Repositories'])
    // These two take the model only as a route-model-binding type hint (no query is built in the controller).
    ->ignoring([UserController::class, CaseStudyLetterController::class]);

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
    ->ignoring([
        'App\Services\Audit',
        'App\Services\Backup',
        'App\Services\CaseStudies',
        'App\Services\DataReview',
        'App\Services\Export',
        'App\Services\Import',
        'App\Services\Lookups',
        'App\Services\Pdf',
        'App\Services\Persons',
        'App\Services\Reports',
        'App\Services\Search',
        'App\Services\Settings',
    ]);

arch('no debugging helpers are left in the code')
    ->expect(['dd', 'dump', 'ray', 'var_dump'])
    ->not->toBeUsed();

arch('the App\\Enums namespace holds only enums')
    ->expect('App\Enums')
    ->toBeEnums()
    ->ignoring('App\Enums\Contracts');
