<?php

use App\Models\Person;
use Database\Seeders\PerformanceSeeder;
use Illuminate\Support\Facades\DB;
use Tests\Support\CaseStudyFormInput as Form;

// NFR-PERF-04. Not in the default suite: run it by hand on an empty test database.
//   DB_DATABASE=aijtimaeia_testing_32 php artisan migrate:fresh && DB_DATABASE=aijtimaeia_testing_32 php artisan test tests/Perf/CaseStudyCreatePerfTest.php
const CREATE_BUDGET_MS = 300;

beforeEach(function () {
    if (DB::table('persons')->count() === 0) {
        (new PerformanceSeeder)->run();
    }
});

it('saves a study in under 300 ms', function () {
    $user = Form::user(['case_studies.create']);
    $ids = Person::query()->inRandomOrder()->limit(21)->pluck('id');
    $post = fn (int $id) => $this->actingAs($user)->post(route('case-studies.store'), Form::body($id, [
        'full_name' => Person::query()->whereKey($id)->value('full_name'),
    ]));
    $post($ids->shift()); // warms the permission and lookup caches

    $samples = [];
    foreach ($ids as $id) {
        $started = hrtime(true);
        $post($id)->assertRedirect();
        $samples[] = (hrtime(true) - $started) / 1e6;
    }
    sort($samples);
    $p95 = $samples[(int) ceil(0.95 * count($samples)) - 1];
    fwrite(STDERR, sprintf("case study save p95 %.1f ms\n", $p95));

    expect($p95)->toBeLessThan(CREATE_BUDGET_MS);
});
