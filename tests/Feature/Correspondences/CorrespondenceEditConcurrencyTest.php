<?php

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
 * Sends one request per entry at the same time, each in its own process.
 *
 * @param  list<array{0: string, 1: int, 2: array<string, mixed>}>  $requests  script name, record id and request body
 * @return array<string, int> what the processes printed, counted
 */
function sendAtOnce(User $admin, array $requests): array
{
    $environment = ['APP_ENV' => 'testing', 'DB_DATABASE' => DB::connection()->getDatabaseName(), 'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array'];

    $results = Process::pool(function (Pool $pool) use ($requests, $admin, $environment) {
        foreach ($requests as $index => [$script, $id, $body]) {
            $pool->as("worker-{$index}")->path(base_path())->timeout(120)->env($environment)->command([
                PHP_BINARY, base_path("tests/Support/Scripts/{$script}.php"), $id, $admin->id, base64_encode((string) json_encode($body, JSON_UNESCAPED_UNICODE)),
            ]);
        }
    })->start()->wait();

    $failures = collect($results)->reject(fn (ProcessResult $result) => $result->successful());
    expect($failures->map(fn (ProcessResult $result) => $result->errorOutput())->all())->toBe([]);

    return collect($results)->map(fn (ProcessResult $result) => trim($result->output()))->countBy()->all();
}

/** @return list<int> the line ids of a letter */
function lineIds(Correspondence $letter): array
{
    return DB::table('correspondence_case_studies')->where('correspondence_id', $letter->id)->orderBy('id')->pluck('id')->all();
}

it('keeps every role when several people save different lines of one old letter at the same time', function () {
    $admin = AuthorizationHelpers::superAdmin();
    $studies = array_map(fn () => Edit::paid('2026-03-05 09:00:00'), range(1, 4));
    $this->travelTo(Edit::local('2026-03-05 09:30:00'));
    $letter = Edit::letter($admin, ...$studies);
    $this->travelBack();
    $requests = array_map(
        fn (int $lineId): array => ['save_correspondence', (int) $letter->id, ['roles' => [$lineId => "صفة {$lineId}"]]],
        lineIds($letter),
    );

    $outcomes = sendAtOnce($admin, $requests);

    expect($outcomes)->toBe(['saved' => 4]);
    foreach (lineIds($letter) as $lineId) {
        expect(DB::table('correspondence_case_studies')->where('id', $lineId)->value('task'))->toBe("صفة {$lineId}");
    }
});

it('meets an edit of the study at the study row, so both succeed and both changes stay', function () {
    $admin = AuthorizationHelpers::superAdmin();
    $study = Edit::paid('2026-03-05 09:00:00');
    $this->travelTo(Edit::local('2026-03-05 09:30:00'));
    $letter = Edit::letter($admin, $study);
    $this->travelBack();
    [$lineId] = lineIds($letter);
    $edit = Edit::data() + Edit::money($admin, $study, ['amount' => '150']);

    $outcomes = sendAtOnce($admin, [
        ['save_correspondence', (int) $letter->id, ['roles' => [$lineId => 'صفة مكتوبة']]],
        ['edit_disbursed_study', (int) $study->id, $edit],
    ]);

    $line = Edit::line($letter, $study);
    expect($outcomes)->toBe(['saved' => 2])
        ->and($line->task)->toBe('صفة مكتوبة')
        ->and($line->amount)->toBe('150.00');
});
