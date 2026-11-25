<?php

use App\Models\Person;
use App\Models\User;
use Database\Seeders\PerformanceSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Spatie\Permission\Models\Permission;
use Tests\Support\FakeViteManifest;

// NFR-PERF-03. Not in the default suite: run it by hand on an empty test database.
//   DB_DATABASE=aijtimaeia_testing_28 php artisan migrate:fresh && DB_DATABASE=aijtimaeia_testing_28 php artisan test tests/Perf/PersonDetailsPerfTest.php
const DETAILS_BUDGET_MS = 200;

beforeEach(function () {
    FakeViteManifest::install();
    if (DB::table('persons')->count() === 0) {
        (new PerformanceSeeder)->run();
    }
});

afterEach(fn () => FakeViteManifest::remove());

it('serves the first details request in under 200 ms', function () {
    Queue::fake();
    Permission::findOrCreate('persons.view', 'web');
    $user = User::factory()->create()->givePermissionTo('persons.view');
    $id = Person::query()->inRandomOrder()->value('id');
    $this->actingAs($user)->get(route('persons.show', $id))->assertOk(); // warms permission and lookup caches

    $samples = [];
    foreach (Person::query()->inRandomOrder()->limit(20)->pluck('id') as $personId) {
        $started = hrtime(true);
        $this->get(route('persons.show', $personId))->assertOk();
        $samples[] = (hrtime(true) - $started) / 1e6;
    }
    sort($samples);
    $p95 = $samples[(int) ceil(0.95 * count($samples)) - 1];
    fwrite(STDERR, sprintf("details p95 %.1f ms\n", $p95));

    expect($p95)->toBeLessThan(DETAILS_BUDGET_MS);
});
