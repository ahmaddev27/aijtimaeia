<?php

use App\Enums\ExternalCaseStatus;
use App\Models\Correspondence;
use App\Models\ExternalCase;
use App\Models\ExternalCaseBatch;
use App\Models\Governorate;
use App\Models\User;
use App\Repositories\Contracts\CorrespondenceRepository;
use App\Repositories\Eloquent\EloquentCorrespondenceRepository;
use App\Support\BulkUpdateByKey;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\CorrespondenceHelpers as Corr;
use Tests\Support\ExternalCaseHelpers as Ext;
use Tests\Support\FakeNationalId;
use Tests\Support\FakeViteManifest;

uses(RefreshDatabase::class);

beforeEach(function () {
    FakeViteManifest::install();
    Corr::recipient();
    $this->alpha = Governorate::factory()->create();
});
afterEach(fn () => FakeViteManifest::remove());

/** A case of the governorate in the given status, with a person who can be lettered once it is disbursed. */
function rowCase(Governorate $governorate, ExternalCaseStatus $status, array $state = []): ExternalCase
{
    return ExternalCase::factory()->create([
        'governorate_id' => $governorate->id,
        'status' => $status,
        'amount' => '100.00',
        'currency' => 'USD',
        'disbursed_at' => $status === ExternalCaseStatus::Disbursed ? now() : null,
        'person_snapshot' => ['full_name' => 'اسم تجريبي', 'national_id' => FakeNationalId::withChecksum(), 'gender' => 'male'],
        ...$state,
    ]);
}

/** Everything the humanitarian list's icons may need, for one governorate. */
function iconUser(Governorate $governorate, string ...$extra): User
{
    return Ext::user([
        'external_cases.view', 'external_cases.print', 'external_cases.update', 'external_cases.delete',
        'correspondences.create', 'correspondences.view', 'disbursements.approve', ...$extra,
    ], $governorate);
}

it('tells the list what each icon may do, from the status alone', function () {
    $approved = rowCase($this->alpha, ExternalCaseStatus::GovernorateApproved);
    $batch = ExternalCaseBatch::factory()->create(['governorate_id' => $this->alpha->id]);
    $inBatch = rowCase($this->alpha, ExternalCaseStatus::InBatch, ['batch_id' => $batch->id]);
    $disbursed = rowCase($this->alpha, ExternalCaseStatus::Disbursed, ['batch_id' => $batch->id]);
    $rejected = rowCase($this->alpha, ExternalCaseStatus::Rejected);

    $response = $this->actingAs(iconUser($this->alpha))->get(route('external-cases.index'))->assertOk();

    $rows = collect($response->viewData('page')['props']['cases']['data'])->keyBy('id');
    expect($rows[$approved->id]['send_mode'])->toBeNull()->and($rows[$approved->id]['editable'])->toBeTrue()
        ->and($rows[$inBatch->id]['send_mode'])->toBe('disburse')->and($rows[$inBatch->id]['editable'])->toBeFalse()
        ->and($rows[$disbursed->id]['send_mode'])->toBe('create')->and($rows[$disbursed->id]['correspondence'])->toBeNull()
        ->and($rows[$rejected->id]['send_mode'])->toBeNull()->and($rows[$rejected->id]['editable'])->toBeFalse();
});

it('gives the list the permissions, the recipient flag and the words of an icon that is off', function () {
    $this->actingAs(iconUser($this->alpha))->get(route('external-cases.index'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('can.print', true)->where('can.update', true)->where('can.delete', true)
            ->where('can.correspond', true)->where('can.view_letters', true)->where('can.disburse', true)
            ->where('recipient_set', true)
            ->where('send_notes.not_eligible', __('correspondences.external_after_disbursement'))
            ->where('send_notes.needs_approval', __('correspondences.needs_approval_case'))
            ->where('send_notes.not_pending_update', __('external_cases.errors.in_batch_update'))
            ->missing('send_notes.not_pending_delete'));
});

it('gives a made letter to its row, as its number, so the icon prints it', function () {
    $case = rowCase($this->alpha, ExternalCaseStatus::Disbursed);
    $user = iconUser($this->alpha);
    $this->actingAs($user)->post(route('external-cases.correspondence.store', $case));
    $letter = Correspondence::query()->sole();

    $this->actingAs($user)->get(route('external-cases.index'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('cases.data.0.correspondence', ['id' => $letter->id, 'number' => $letter->outgoing_number.'/'.$letter->outgoing_year]));
});

it('sends no letter data and no icon rules to a user who may not make letters', function () {
    rowCase($this->alpha, ExternalCaseStatus::Disbursed);
    $viewer = Ext::user(['external_cases.view'], $this->alpha);

    $this->actingAs($viewer)->get(route('external-cases.index'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('can.correspond', false)
            ->missing('cases.data.0.send_mode')->missing('cases.data.0.correspondence'));
});

it('reads the current letters of the whole page in one query', function () {
    foreach (range(1, 5) as $unused) {
        rowCase($this->alpha, ExternalCaseStatus::Disbursed);
    }
    $this->actingAs($user = iconUser($this->alpha));

    DB::enableQueryLog();
    $this->get(route('external-cases.index'))->assertOk();
    $reads = collect(DB::getQueryLog())->filter(fn (array $q): bool => str_contains($q['query'], 'correspondence_external_cases') && ! str_contains($q['query'], 'information_schema'));

    expect($reads)->toHaveCount(1);
});

/** The probes of the database's schema catalogue that a request made. */
function schemaProbes(): int
{
    return collect(DB::getQueryLog())->filter(fn (array $q): bool => str_contains($q['query'], 'information_schema'))->count();
}

it('asks the database whether the letter table exists at most once per request', function () {
    $case = rowCase($this->alpha, ExternalCaseStatus::Disbursed);
    $this->actingAs(iconUser($this->alpha));

    DB::enableQueryLog();
    $this->get(route('external-cases.index'))->assertOk();
    expect(schemaProbes())->toBeLessThanOrEqual(1);

    DB::flushQueryLog();
    $this->app->forgetScopedInstances();
    $this->get(route('external-cases.show', $case))->assertOk();
    expect(schemaProbes())->toBeLessThanOrEqual(1);
});

it('shares one letter repository inside a request and a new one for the next', function () {
    $first = $this->app->make(CorrespondenceRepository::class);

    expect($this->app->make(CorrespondenceRepository::class))->toBe($first);

    $this->app->forgetScopedInstances();
    expect($this->app->make(CorrespondenceRepository::class))->not->toBe($first);
});

it('turns the letter icon and the case page button off up front for a disbursed case with no gender', function () {
    $noGender = rowCase($this->alpha, ExternalCaseStatus::Disbursed, ['person_snapshot' => ['full_name' => 'اسم تجريبي', 'national_id' => FakeNationalId::withChecksum()]]);
    $withGender = rowCase($this->alpha, ExternalCaseStatus::Disbursed);
    $this->actingAs(iconUser($this->alpha));

    $rows = collect($this->get(route('external-cases.index'))->assertOk()->viewData('page')['props']['cases']['data'])->keyBy('id');
    expect($rows[$noGender->id]['send_blocked'])->toBe(__('correspondences.external_gender_missing'))
        ->and($rows[$withGender->id]['send_blocked'])->toBeNull();

    $this->get(route('external-cases.show', $noGender))->assertInertia(fn (Assert $page) => $page
        ->where('correspondence.mode', 'create')->where('correspondence.disabled_reason', __('correspondences.external_gender_missing')));
    $this->get(route('external-cases.show', $withGender))->assertInertia(fn (Assert $page) => $page
        ->where('correspondence.disabled_reason', null));

    $this->post(route('external-cases.correspondence.store', $noGender))
        ->assertSessionHasErrors(['external_case' => __('correspondences.errors.gender_missing_case')]);
    expect(Correspondence::query()->count())->toBe(0);
});

it('shows the case page its button: make, print, disburse first, or nothing yet', function () {
    $user = iconUser($this->alpha);
    $disbursed = rowCase($this->alpha, ExternalCaseStatus::Disbursed);
    $approved = rowCase($this->alpha, ExternalCaseStatus::GovernorateApproved);
    $inBatch = rowCase($this->alpha, ExternalCaseStatus::InBatch, ['batch_id' => ExternalCaseBatch::factory()->create(['governorate_id' => $this->alpha->id])->id]);
    $this->actingAs($user);

    $this->get(route('external-cases.show', $disbursed))->assertInertia(fn (Assert $page) => $page
        ->where('correspondence.mode', 'create')->where('correspondence.disabled_reason', null)
        ->where('correspondence.letter', null)->where('correspondence.recipient_set', true));
    $this->get(route('external-cases.show', $inBatch))->assertInertia(fn (Assert $page) => $page
        ->where('correspondence.mode', 'disburse')->where('correspondence.disabled_reason', null));
    $this->get(route('external-cases.show', $approved))->assertInertia(fn (Assert $page) => $page
        ->where('correspondence.mode', null)->where('correspondence.disabled_reason', __('correspondences.external_after_disbursement')));

    $this->post(route('external-cases.correspondence.store', $disbursed));
    $letter = Correspondence::query()->sole();
    $this->get(route('external-cases.show', $disbursed))->assertInertia(fn (Assert $page) => $page
        ->where('correspondence.letter', ['id' => $letter->id, 'number' => $letter->outgoing_number.'/'.$letter->outgoing_year])
        ->where('correspondence.letter_viewable', true));
});

it('turns the case page button off for a case in a batch when the user may not approve', function () {
    $user = Ext::user(['external_cases.view', 'correspondences.create'], $this->alpha);
    $inBatch = rowCase($this->alpha, ExternalCaseStatus::InBatch, ['batch_id' => ExternalCaseBatch::factory()->create(['governorate_id' => $this->alpha->id])->id]);

    $this->actingAs($user)->get(route('external-cases.show', $inBatch))->assertInertia(fn (Assert $page) => $page
        ->where('correspondence.mode', 'disburse')->where('correspondence.disabled_reason', __('correspondences.needs_approval_case')));
});

it('sends no button to a user who may not make letters', function () {
    $case = rowCase($this->alpha, ExternalCaseStatus::Disbursed);

    $this->actingAs(Ext::user(['external_cases.view'], $this->alpha))->get(route('external-cases.show', $case))
        ->assertInertia(fn (Assert $page) => $page->where('correspondence', null));
});

it('deletes from the list and comes back to the same filtered page', function () {
    $case = rowCase($this->alpha, ExternalCaseStatus::GovernorateApproved);
    $list = route('external-cases.index', ['status' => 'governorate_approved', 'page' => 1]);

    $this->actingAs(iconUser($this->alpha))->from($list)
        ->delete(route('external-cases.destroy', $case), ['return' => 'list'])
        ->assertRedirect($list)->assertSessionHas('status', __('external_cases.deleted'));

    expect(ExternalCase::query()->find($case->id))->toBeNull();
});

it('deletes from the case page to the plain list, and ignores a foreign Referer', function (array $body, ?string $referer, string $lands) {
    $case = rowCase($this->alpha, ExternalCaseStatus::GovernorateApproved);

    $request = $this->actingAs(iconUser($this->alpha));
    $referer === null || $request->from($referer);

    $request->delete(route('external-cases.destroy', $case), $body)->assertRedirect(route($lands));
})->with([
    'from the case page' => [[], null, 'external-cases.index'],
    'a foreign host asked to return' => [['return' => 'list'], 'https://evil.test/external-cases', 'external-cases.index'],
]);

it('deletes a case in a batch from the list, and refuses an unknown return value', function () {
    $user = iconUser($this->alpha);
    $inBatch = rowCase($this->alpha, ExternalCaseStatus::InBatch, ['batch_id' => ExternalCaseBatch::factory()->create(['governorate_id' => $this->alpha->id])->id]);
    $approved = rowCase($this->alpha, ExternalCaseStatus::GovernorateApproved);

    $this->actingAs($user)->delete(route('external-cases.destroy', $inBatch), ['return' => 'list'])->assertSessionHasNoErrors();
    $this->actingAs($user)->delete(route('external-cases.destroy', $approved), ['return' => 'https://example.test'])
        ->assertSessionHasErrors('return');

    expect(ExternalCase::query()->count())->toBe(1);
});

describe('before the migration has run', function () {
    beforeEach(function () {
        // The table is still there in the test database; the repository is told it is not, which is all the code asks.
        $this->app->bind(CorrespondenceRepository::class, fn () => new class(app(BulkUpdateByKey::class)) extends EloquentCorrespondenceRepository
        {
            public function externalLettersAvailable(): bool
            {
                return false;
            }
        });
    });

    it('opens the list and the case page with every letter icon off, and never reads the table', function () {
        $case = rowCase($this->alpha, ExternalCaseStatus::Disbursed);
        $this->actingAs($user = iconUser($this->alpha));

        DB::enableQueryLog();
        $this->get(route('external-cases.index'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('cases.data.0.send_mode', null)->where('cases.data.0.correspondence', null)
                ->where('send_notes.not_eligible', __('correspondences.external_not_ready')));
        $this->get(route('external-cases.show', $case))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('correspondence.mode', null)->where('correspondence.disabled_reason', __('correspondences.external_not_ready')));

        expect(collect(DB::getQueryLog())->filter(fn (array $q): bool => str_contains($q['query'], 'correspondence_external_cases')))->toBeEmpty();
    });

    it('refuses a letter for a case with a clear message and makes nothing', function () {
        $case = rowCase($this->alpha, ExternalCaseStatus::Disbursed);

        $this->actingAs(iconUser($this->alpha))->post(route('external-cases.correspondence.store', $case))
            ->assertSessionHasErrors(['external_case' => __('correspondences.errors.external_not_ready')]);

        expect(Correspondence::query()->count())->toBe(0);
    });

    it('still makes, lists, edits and reprints a study letter without reading the table', function () {
        $study = Corr::study($this->alpha);
        $user = Corr::user(['case_studies.view', 'correspondences.view', 'correspondences.create']);
        $this->actingAs($user);

        DB::enableQueryLog();
        $this->post(route('correspondences.store'), ['kind' => 'individual', 'study_ids' => [$study->id]])->assertSessionHasNoErrors();
        $letter = Correspondence::query()->sole();
        $this->get(route('correspondences.index'))->assertOk();
        $this->get(route('case-studies.index'))->assertOk();
        $this->get(route('case-studies.show', $study))->assertOk();
        $this->get(route('correspondences.pdf', $letter))->assertOk();
        $this->get(route('correspondences.edit', $letter))->assertOk();
        $this->put(route('correspondences.update', $letter), ['reason' => 'نص مكتوب'])->assertSessionHasNoErrors();

        expect(collect(DB::getQueryLog())->filter(fn (array $q): bool => str_contains($q['query'], 'correspondence_external_cases')))->toBeEmpty();
    });
});
