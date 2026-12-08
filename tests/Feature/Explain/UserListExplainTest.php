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

// The accounts of the governorates are read by the key of the generated column: a few rows among many staff.
it('reads the governorate accounts through the unique key of the generated column', function () {
    User::factory()->governorateAccount()->count(3)->create();
    $query = User::query()->select(['id', 'name', 'governorate_id'])->whereNotNull('governorate_account_key');

    $this->assertNoFullScan($query);
    $this->assertUsesIndex($query, 'uq_users_governorate_account');
});

it('serves the staff page, which leaves the governorate accounts out, from the primary key', function () {
    $query = User::query()->whereNull('deleted_at')->where('account_type', 'staff')->orderByDesc('id')->limit(20);

    $this->assertNoFullScan($query);
    $this->assertUsesIndex($query, 'PRIMARY');
});
