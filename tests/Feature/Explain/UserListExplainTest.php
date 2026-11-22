<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\ExplainAssertions;

uses(RefreshDatabase::class, ExplainAssertions::class);

beforeEach(fn () => User::factory()->count(60)->create());

// The name search is a LIKE over a table of tens of accounts: the documented exception. The page
// itself (newest first, status filter) walks the primary key and never scans the whole table.
it('serves the newest-first page from the primary key', function () {
    $query = User::query()->whereNull('deleted_at')->orderByDesc('id')->limit(20);

    $this->assertNoFullScan($query);
    $this->assertUsesIndex($query, 'PRIMARY');
});

it('resolves the role filter through the role assignment indexes', function () {
    $query = DB::table('model_has_roles')
        ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
        ->where('roles.name', 'data_entry')
        ->where('model_has_roles.model_type', User::class)
        ->select('model_has_roles.model_id');

    $this->assertNoFullScan($query);
});
