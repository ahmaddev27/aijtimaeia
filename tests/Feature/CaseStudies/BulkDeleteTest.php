<?php

use App\Enums\CorrespondenceKind;
use App\Enums\Currency;
use App\Models\CaseStudy;
use App\Models\Correspondence;
use App\Models\Governorate;
use App\Models\User;
use App\Services\Budgets\BudgetMonth;
use App\Services\Budgets\BudgetPeriod;
use App\Services\Budgets\BudgetReportService;
use App\Support\DataVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Permission;
use Tests\Support\BudgetTestKit as Kit;
use Tests\Support\FakeViteManifest;

uses(RefreshDatabase::class);

beforeEach(function () {
    Cache::flush();
    FakeViteManifest::install();
});

afterEach(fn () => FakeViteManifest::remove());

function bulkDeleter(bool $mayRevert = true): User
{
    foreach (['case_studies.delete', 'disbursements.revert'] as $name) {
        Permission::findOrCreate($name, 'web');
    }

    return User::factory()->create()->givePermissionTo($mayRevert ? ['case_studies.delete', 'disbursements.revert'] : ['case_studies.delete']);
}

function bulkLetterOf(int $number, CaseStudy $study): Correspondence
{
    $letter = Correspondence::query()->create([
        'kind' => CorrespondenceKind::Individual, 'outgoing_number' => $number, 'outgoing_year' => 2026, 'letter_date' => '2026-03-12',
        'governorate_id' => $study->governorate_id, 'governorate_name' => 'محافظة تجريبية', 'currency' => Currency::Ils,
        'total_amount' => '100.00', 'studies_count' => 1, 'recipient_name' => 'مستلم', 'signatory_name' => 'موقّع',
    ]);
    DB::table('correspondence_case_studies')->insert([
        'correspondence_id' => $letter->id, 'case_study_id' => $study->id, 'amount' => '100.00', 'currency' => 'ILS',
        'full_name' => 'اسم تجريبي', 'national_id' => 'x',
    ]);

    return $letter;
}

function bulkDelete(mixed $test, User $user, array $ids, array $extra = [])
{
    return $test->actingAs($user)->postJson(route('case-studies.bulk-destroy'), ['ids' => $ids, ...$extra]);
}

it('deletes pending and disbursed studies together with one reason, one audit row each, and bumps the data version once', function () {
    $governorate = Governorate::factory()->create();
    $pending = Kit::pendingStudy($governorate->id);
    $paid = Kit::study($governorate->id, Currency::Ils, '250.50', '2026-03-10 09:00:00');
    $letter = bulkLetterOf(7, $paid);
    $before = DataVersion::current();

    bulkDelete($this, bulkDeleter(), [$pending->id, $paid->id], ['reason' => 'طلب إدارة اللجنة'])->assertRedirect(route('case-studies.index'));

    expect(CaseStudy::query()->whereKey([$pending->id, $paid->id])->count())->toBe(0)
        ->and(Correspondence::query()->find($letter->id))->toBeNull()
        ->and(DataVersion::current())->toBe($before + 1);

    $entries = Activity::query()->where('event', 'deleted')->orderBy('subject_id')->get();
    expect($entries)->toHaveCount(2)
        ->and($entries->pluck('subject_id')->all())->toBe([$pending->id, $paid->id])
        ->and($entries->every(fn (Activity $entry): bool => $entry->properties['reason'] === 'طلب إدارة اللجنة'))->toBeTrue();
});

it('needs no reason when nothing chosen is disbursed', function () {
    $ids = CaseStudy::factory()->count(2)->create()->pluck('id')->all();

    bulkDelete($this, bulkDeleter(), $ids)->assertRedirect();

    expect(CaseStudy::query()->count())->toBe(0);
});

it('requires a reason when any chosen study is disbursed, and deletes nothing without it', function (array $extra) {
    $governorate = Governorate::factory()->create();
    $pending = Kit::pendingStudy($governorate->id);
    $paid = Kit::study($governorate->id, Currency::Ils, '10.00');

    bulkDelete($this, bulkDeleter(), [$pending->id, $paid->id], $extra)
        ->assertUnprocessable()
        ->assertJsonPath('errors.reason.0', __('case_studies.delete.reason_required'));

    expect(CaseStudy::query()->count())->toBe(2)->and(Activity::query()->where('event', 'deleted')->count())->toBe(0);
})->with(['no reason' => [[]], 'blank reason' => [['reason' => '   ']]]);

it('refuses the whole batch when a disbursed study needs a permission the user lacks, and names the study', function () {
    $governorate = Governorate::factory()->create();
    $pending = Kit::pendingStudy($governorate->id);
    $paid = Kit::study($governorate->id, Currency::Ils, '10.00');

    $response = bulkDelete($this, bulkDeleter(mayRevert: false), [$pending->id, $paid->id], ['reason' => 'سبب'])->assertUnprocessable();

    expect($response->json('errors.ids.0'))->toContain($paid->outgoing_number.'/'.$paid->outgoing_year)
        ->and($response->json('errors.ids.0'))->toContain(__('case_studies.bulk_delete.not_allowed'))
        ->and(CaseStudy::query()->count())->toBe(2)
        ->and(Activity::query()->where('event', 'deleted')->count())->toBe(0);
});

it('refuses the whole batch when one letter holds other studies, and changes nothing', function () {
    $governorate = Governorate::factory()->create();
    $pending = Kit::pendingStudy($governorate->id);
    $first = Kit::study($governorate->id, Currency::Ils, '10.00');
    $second = Kit::study($governorate->id, Currency::Ils, '20.00');
    $letter = bulkLetterOf(7, $first);
    DB::table('correspondence_case_studies')->insert([
        'correspondence_id' => $letter->id, 'case_study_id' => $second->id, 'amount' => '20.00', 'currency' => 'ILS', 'full_name' => 'اسم', 'national_id' => 'x',
    ]);

    bulkDelete($this, bulkDeleter(), [$pending->id, $first->id], ['reason' => 'سبب'])->assertUnprocessable()->assertJsonValidationErrors(['ids']);

    expect(CaseStudy::query()->count())->toBe(3)
        ->and(Correspondence::query()->find($letter->id))->not->toBeNull()
        ->and(Activity::query()->where('event', 'deleted')->count())->toBe(0);
});

it('gives every amount back to the month it was disbursed in and deletes the letters', function () {
    Kit::seedFunds();
    $governorate = Governorate::factory()->create();
    $line = Kit::governorateLine($governorate->id);
    Kit::monthly($line, Currency::Ils, '1000.00', '2026-03');
    $keep = Kit::study($governorate->id, Currency::Ils, '100.00', '2026-03-10 09:00:00');
    $first = Kit::study($governorate->id, Currency::Ils, '250.00', '2026-03-12 09:00:00');
    $second = Kit::study($governorate->id, Currency::Ils, '50.00', '2026-03-13 09:00:00');
    bulkLetterOf(7, $first);
    bulkLetterOf(8, $second);
    $spent = fn (): string => collect(app(BudgetReportService::class)->report(new BudgetPeriod(new BudgetMonth(2026, 3), Currency::Ils))['rows'])->firstWhere('key', $line->key())['spent'];

    expect($spent())->toBe('400.00');

    bulkDelete($this, bulkDeleter(), [$first->id, $second->id], ['reason' => 'رفض الصرف'])->assertRedirect();

    expect($spent())->toBe('100.00')
        ->and(Correspondence::query()->count())->toBe(0)
        ->and(CaseStudy::query()->find($keep->id))->not->toBeNull();
});

it('validates the ids: required, a list, distinct, existing and at most 200', function (array $body, string $field) {
    $this->actingAs(bulkDeleter())->postJson(route('case-studies.bulk-destroy'), $body)->assertUnprocessable()->assertJsonValidationErrors([$field]);
})->with([
    'none' => [[], 'ids'],
    'empty' => [['ids' => []], 'ids'],
    'not a list' => [['ids' => 'x'], 'ids'],
    'a word' => [['ids' => ['x']], 'ids.0'],
    'a missing study' => [['ids' => [999999]], 'ids'],
    'a nested list' => [['ids' => [[1]]], 'ids.0'],
    'a nested object' => [['ids' => [['a' => 1]]], 'ids.0'],
    'an object' => [['ids' => ['a' => 1]], 'ids'],
    'zero' => [['ids' => [0]], 'ids.0'],
    'a repeated id' => [['ids' => [1, 1]], 'ids.0'],
    'too many' => [['ids' => range(1, 201)], 'ids'],
    'a reason that is too long' => [['ids' => [1], 'reason' => str_repeat('ا', 501)], 'reason'],
]);

it('takes exactly 200 studies in one request', function () {
    $ids = CaseStudy::factory()->count(200)->create()->pluck('id')->all();

    bulkDelete($this, bulkDeleter(), $ids)->assertRedirect();

    expect(CaseStudy::query()->count())->toBe(0)->and(Activity::query()->where('event', 'deleted')->count())->toBe(200);
});

it('refuses a study that is already deleted', function () {
    $gone = CaseStudy::factory()->create();
    $gone->delete();

    bulkDelete($this, bulkDeleter(), [$gone->id])->assertUnprocessable()->assertJsonValidationErrors(['ids']);
});

it('answers 403 without the delete permission', function () {
    $study = CaseStudy::factory()->create();
    Permission::findOrCreate('case_studies.view', 'web');

    bulkDelete($this, User::factory()->create()->givePermissionTo('case_studies.view'), [$study->id])->assertForbidden();

    expect(CaseStudy::query()->find($study->id))->not->toBeNull();
});

function bulkGroupLetter(int $number, CaseStudy ...$studies): Correspondence
{
    $letter = bulkLetterOf($number, $studies[0]);

    foreach (array_slice($studies, 1) as $study) {
        DB::table('correspondence_case_studies')->insert([
            'correspondence_id' => $letter->id, 'case_study_id' => $study->id, 'amount' => '20.00', 'currency' => 'ILS', 'full_name' => 'اسم', 'national_id' => 'x',
        ]);
    }

    return $letter;
}

it('deletes a group letter together with all of its studies and lists it once in the audit', function () {
    $governorate = Governorate::factory()->create();
    $first = Kit::study($governorate->id, Currency::Ils, '10.00');
    $second = Kit::study($governorate->id, Currency::Ils, '20.00');
    $letter = bulkGroupLetter(9, $first, $second);

    bulkDelete($this, bulkDeleter(), [$second->id, $first->id], ['reason' => 'سبب'])->assertRedirect();

    $listed = Activity::query()->where('event', 'deleted')->get()
        ->flatMap(fn (Activity $row) => (array) ($row->properties['letters'] ?? []));

    expect(CaseStudy::query()->count())->toBe(0)
        ->and(Correspondence::query()->find($letter->id))->toBeNull()
        ->and(DB::table('correspondence_case_studies')->count())->toBe(0)
        ->and(Activity::query()->where('event', 'deleted')->count())->toBe(2)
        ->and($listed)->toHaveCount(1);
});

it('refuses a letter that is only partly selected, names the other studies and changes nothing', function () {
    $governorate = Governorate::factory()->create();
    $first = Kit::study($governorate->id, Currency::Ils, '10.00');
    $second = Kit::study($governorate->id, Currency::Ils, '20.00');
    $third = Kit::study($governorate->id, Currency::Ils, '30.00');
    $letter = bulkGroupLetter(9, $first, $second, $third);

    $response = bulkDelete($this, bulkDeleter(), [$first->id, $second->id], ['reason' => 'سبب'])->assertUnprocessable();

    expect($response->json('errors.ids.0'))->toContain('9/2026')
        ->and($response->json('errors.ids.0'))->toContain($third->outgoing_number.'/'.$third->outgoing_year)
        ->and(CaseStudy::query()->count())->toBe(3)
        ->and(Correspondence::query()->find($letter->id))->not->toBeNull()
        ->and(Activity::query()->where('event', 'deleted')->count())->toBe(0);
});

it('reads the letters of the whole batch in one statement, not one per study', function () {
    $governorate = Governorate::factory()->create();
    $studies = collect(range(1, 5))->map(fn (int $n) => Kit::study($governorate->id, Currency::Ils, '10.00'));
    $studies->each(fn (CaseStudy $study, int $i) => bulkLetterOf(20 + $i, $study));
    $user = bulkDeleter();
    DB::enableQueryLog();

    bulkDelete($this, $user, $studies->pluck('id')->all(), ['reason' => 'سبب'])->assertRedirect();

    $reads = collect(DB::getQueryLog())->filter(fn (array $q): bool => str_contains($q['query'], 'correspondence_case_studies') && str_starts_with($q['query'], 'select'));
    DB::disableQueryLog();

    expect($reads)->toHaveCount(1);
});
