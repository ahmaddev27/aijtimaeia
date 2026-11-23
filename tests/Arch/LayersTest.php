<?php

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

arch('controllers do not touch the database directly')
    ->expect('App\Http\Controllers')
    ->not->toUse([DB::class, Builder::class, QueryBuilder::class, Model::class, 'App\Models', 'App\Repositories']);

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

arch('services are classes with a Service suffix')
    ->expect('App\Services')
    ->toBeClasses()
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
