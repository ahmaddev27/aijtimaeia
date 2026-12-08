<?php

use App\Models\Governorate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ExplainAssertions;

uses(RefreshDatabase::class, ExplainAssertions::class);

beforeEach(function () {
    $governorates = Governorate::factory()->count(12)->create();
    foreach ($governorates as $governorate) {
        User::factory()->count(40)->create(['governorate_id' => $governorate->id]);
    }
    DB::statement('ANALYZE TABLE users');
    $this->governorateId = $governorates->first()->id;
});

// The governorate filter of the admin users list reads the single-column index on users.governorate_id.
it('serves the governorate filter from idx_users_governorate', function () {
    $query = User::query()->select('id')->whereNull('deleted_at')->where('governorate_id', $this->governorateId)->orderByDesc('id')->limit(20);

    $this->assertNoFullScan($query);
    $this->assertUsesIndex($query, 'idx_users_governorate');
});
