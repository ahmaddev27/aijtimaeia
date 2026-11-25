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

// The export contracts (ExportDefinition, ProvidesTotals), its format enum and the import writer contract are not classes.
arch('services are classes')
    ->expect('App\Services')
    ->toBeClasses()
    ->ignoring(['App\Services\Export', 'App\Services\Import']);

arch('services have a Service suffix')
    ->expect('App\Services')
    ->toHaveSuffix('Service')
    // The import readers (SheetReader, RowMapper, ...), the audit and export writers (AuditLogger,
    // ExcelStreamWriter) and the search value objects and lookup caches are helpers of one service family,
    // named after their role.
    ->ignoring(['App\Services\Import', 'App\Services\Audit', 'App\Services\Export', 'App\Services\Search', 'App\Services\Lookups']);

arch('no debugging helpers are left in the code')
    ->expect(['dd', 'dump', 'ray', 'var_dump'])
    ->not->toBeUsed();

arch('the App\\Enums namespace holds only enums')
    ->expect('App\Enums')
    ->toBeEnums()
    ->ignoring('App\Enums\Contracts');
