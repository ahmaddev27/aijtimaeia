<?php

use App\Models\CaseStudy;
use App\Models\Correspondence;
use App\Models\User;
use Illuminate\Contracts\Process\ProcessResult;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Process\Pool;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Tests\Support\AuthorizationHelpers;
use Tests\Support\CommittedData;
use Tests\Support\EditStudyKit as Edit;
use Tests\Support\FakeViteManifest;

// Separate processes need committed rows, so this suite cannot run inside a rolled-back transaction.
uses(DatabaseTruncation::class);

beforeEach(function () {
    CommittedData::track();
    FakeViteManifest::install();
});
afterEach(fn () => FakeViteManifest::remove());
afterAll(fn () => CommittedData::purge());

/**
 * Sends one save per entry at the same time, each in its own process.
 *
 * @param  list<array{0: CaseStudy, 1: array<string, mixed>}>  $saves  the study and the request body
 * @return array<string, int> what the processes printed, counted
 */
function saveAtOnce(User $admin, array $saves): array
{
    $script = base_path('tests/Support/Scripts/edit_disbursed_study.php');
    $environment = ['APP_ENV' => 'testing', 'DB_DATABASE' => DB::connection()->getDatabaseName(), 'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array'];

    $results = Process::pool(function (Pool $pool) use ($script, $saves, $admin, $environment) {
        foreach ($saves as $index => [$study, $body]) {
            $pool->as("worker-{$index}")->path(base_path())->timeout(120)->env($environment)->command([
                PHP_BINARY, $script, $study->id, $admin->id, base64_encode((string) json_encode($body, JSON_UNESCAPED_UNICODE)),
            ]);
        }
    })->start()->wait();

    $failures = collect($results)->reject(fn (ProcessResult $result) => $result->successful());
    expect($failures->map(fn (ProcessResult $result) => $result->errorOutput())->all())->toBe([]);

    return collect($results)->map(fn (ProcessResult $result) => trim($result->output()))->countBy()->all();
}

it('adds every difference to the total when studies of one letter are saved at the same time', function () {
    $admin = AuthorizationHelpers::superAdmin();
    $studies = array_map(fn (): CaseStudy => Edit::paid('2026-03-05 09:00:00'), range(1, 4));
    $this->travelTo(Edit::local('2026-03-05 09:30:00'));
    $letter = Edit::letter($admin, ...$studies);
    $this->travelBack();
    $saves = array_map(fn (CaseStudy $study): array => [$study, Edit::data() + Edit::money($admin, $study, ['amount' => '150'])], $studies);

    $outcomes = saveAtOnce($admin, $saves);

    expect($outcomes)->toBe(['saved' => 4])
        ->and(Correspondence::query()->findOrFail($letter->id)->total_amount)->toBe('600.00');
    foreach ($studies as $study) {
        expect($study->fresh()->amount)->toBe('150.00')->and(Edit::line($letter, $study)->amount)->toBe('150.00');
    }
});

it('lets one of several saves made from the same page change the money', function () {
    $admin = AuthorizationHelpers::superAdmin();
    $study = Edit::paid('2026-03-05 09:00:00');
    $body = Edit::data() + Edit::money($admin, $study, ['amount' => '150']);

    $outcomes = saveAtOnce($admin, array_fill(0, 4, [$study, $body]));

    expect($outcomes['saved'] ?? 0)->toBe(1)
        ->and($outcomes['refused status'] ?? 0)->toBe(3)
        ->and($study->fresh()->amount)->toBe('150.00');
});
