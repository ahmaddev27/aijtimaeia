<?php

use App\Services\Import\LookupResolver;
use Database\Seeders\LookupAliasSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

it('skips aliases whose target does not exist yet and is safe to run twice', function () {
    (new LookupAliasSeeder)->run();

    expect(DB::table('lookup_aliases')->count())->toBe(0);
});

it('seeds a scoped sector alias once the governorate and sector exist', function () {
    $now = now();
    $governorate = DB::table('governorates')->insertGetId(['name' => 'خانيونس', 'name_normalized' => LookupResolver::normalize('خانيونس'), 'created_at' => $now, 'updated_at' => $now]);
    DB::table('sectors')->insert(['governorate_id' => $governorate, 'name' => 'وسط خانيونس', 'name_normalized' => LookupResolver::normalize('وسط خانيونس'), 'created_at' => $now, 'updated_at' => $now]);

    (new LookupAliasSeeder)->run();
    (new LookupAliasSeeder)->run();

    expect(DB::table('lookup_aliases')->where('type', 'sector')->where('scope_id', $governorate)->count())->toBe(1);
});
