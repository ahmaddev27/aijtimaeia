<?php

use App\Enums\CaseStudyStatus;
use App\Models\CaseStudy;
use Illuminate\Contracts\Process\ProcessResult;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Process\Pool;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\AuthorizationHelpers;
use Tests\Support\CommittedData;

// Separate processes need committed rows, so this suite cannot run inside a rolled-back transaction.
uses(DatabaseTruncation::class);

beforeEach(fn () => CommittedData::track());

afterAll(fn () => CommittedData::purge());

it('lets exactly one of eight parallel approvals of the same study succeed', function () {
    $admin = AuthorizationHelpers::superAdmin();
    $study = CaseStudy::factory()->create();
    $script = base_path('tests/Support/Scripts/approve_case_study.php');
    $environment = ['APP_ENV' => 'testing', 'DB_DATABASE' => DB::connection()->getDatabaseName(), 'CACHE_STORE' => 'array'];

    $results = Process::pool(function (Pool $pool) use ($script, $study, $admin, $environment) {
        for ($worker = 1; $worker <= 8; $worker++) {
            $pool->as("worker-{$worker}")->path(base_path())->timeout(120)->env($environment)->command([PHP_BINARY, $script, $study->id, $admin->id]);
        }
    })->start()->wait();

    $failures = collect($results)->reject(fn (ProcessResult $result) => $result->successful());
    expect($failures->map(fn (ProcessResult $result) => $result->errorOutput())->all())->toBe([]);

    $outcomes = collect($results)->map(fn (ProcessResult $result) => trim($result->output()))->countBy();

    expect($outcomes->get('approved'))->toBe(1)
        ->and($outcomes->get('refused'))->toBe(7)
        ->and($study->fresh()->status)->toBe(CaseStudyStatus::Disbursed)
        ->and(Activity::query()->where('log_name', 'case_study')->count())->toBe(1);
});
