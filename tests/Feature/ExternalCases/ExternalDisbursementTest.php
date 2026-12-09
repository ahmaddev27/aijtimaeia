<?php

use App\Enums\Currency;
use App\Enums\ExternalCaseStatus;
use App\Models\ExternalCase;
use App\Models\ExternalCaseBatch;
use App\Models\Governorate;
use App\Models\User;
use App\Services\ExternalCases\ExternalCaseDisbursementService;
use App\Support\DataVersion;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\ExternalCaseHelpers as Ext;
use Tests\Support\FakeViteManifest;

uses(RefreshDatabase::class);

const ALL_DISBURSEMENT = ['disbursements.view', 'disbursements.approve', 'disbursements.reject'];

/** A humanitarian case inside a batch of its governorate, with the amount and currency the entry form requires. */
function batchCase(Governorate $governorate, ExternalCaseStatus $status = ExternalCaseStatus::InBatch, array $override = []): ExternalCase
{
    $batch = ExternalCaseBatch::factory()->create(['governorate_id' => $governorate->id]);

    return ExternalCase::factory()->create([
        'governorate_id' => $governorate->id, 'batch_id' => $batch->id, 'status' => $status,
        'amount' => '150.50', 'currency' => Currency::Usd, ...$override,
    ]);
}

beforeEach(function () {
    FakeViteManifest::install();
    $this->alpha = Governorate::factory()->create();
    $this->north = Governorate::factory()->create();
    $this->committee = Ext::user(ALL_DISBURSEMENT, $this->alpha);
    $this->admin = Ext::user([...ALL_DISBURSEMENT, 'disbursements.revert'], $this->alpha);
});

afterEach(fn () => FakeViteManifest::remove());

it('disburses a case in a batch, stamps who and when, audits it and bumps the data version', function () {
    $case = batchCase($this->alpha);
    $before = DataVersion::current();

    $this->actingAs($this->committee)->post(route('external-disbursements.approve', $case))
        ->assertRedirect(route('external-disbursements.show', $case))
        ->assertSessionHas('status', __('external_cases.disbursement.done.approved'));

    $fresh = $case->fresh();
    expect($fresh->status)->toBe(ExternalCaseStatus::Disbursed)
        ->and($fresh->disbursed_by)->toBe($this->committee->id)
        ->and($fresh->disbursed_at)->not->toBeNull()
        ->and((string) $fresh->amount)->toBe('150.50')
        ->and(DataVersion::current())->toBeGreaterThan($before);

    $row = Activity::query()->where('subject_type', ExternalCase::class)->where('event', 'status_changed')->sole();
    expect($row->attribute_changes['old']['status'])->toBe('in_batch')
        ->and($row->attribute_changes['attributes']['status'])->toBe('disbursed');
});

it('rejects with a mandatory reason and keeps the reason', function () {
    $case = batchCase($this->alpha);

    $this->actingAs($this->committee)->postJson(route('external-disbursements.reject', $case), [])->assertUnprocessable()->assertJsonValidationErrors('reason');
    $this->actingAs($this->committee)->postJson(route('external-disbursements.reject', $case), ['reason' => '   '])->assertUnprocessable()->assertJsonValidationErrors('reason');
    expect($case->fresh()->status)->toBe(ExternalCaseStatus::InBatch);

    $this->actingAs($this->committee)->post(route('external-disbursements.reject', $case), ['reason' => 'سبب تجريبي'])
        ->assertSessionHas('status', __('external_cases.disbursement.done.rejected'));

    $fresh = $case->fresh();
    expect($fresh->status)->toBe(ExternalCaseStatus::Rejected)
        ->and($fresh->rejection_reason)->toBe('سبب تجريبي')
        ->and($fresh->rejected_by)->toBe($this->committee->id);
    expect(Activity::query()->where('event', 'status_changed')->sole()->properties['reason'])->toBe('سبب تجريبي');
});

it('lets only the admin revert, with a reason, back into the batch', function (ExternalCaseStatus $from) {
    $case = batchCase($this->alpha, $from, $from === ExternalCaseStatus::Disbursed
        ? ['disbursed_at' => now(), 'disbursed_by' => $this->committee->id]
        : ['rejected_at' => now(), 'rejected_by' => $this->committee->id, 'rejection_reason' => 'سبب']);

    $this->actingAs($this->committee)->postJson(route('external-disbursements.revert', $case), ['reason' => 'تصحيح'])->assertForbidden();
    expect($case->fresh()->status)->toBe($from);

    $this->actingAs($this->admin)->postJson(route('external-disbursements.revert', $case), [])->assertUnprocessable()->assertJsonValidationErrors('reason');
    $this->actingAs($this->admin)->post(route('external-disbursements.revert', $case), ['reason' => 'تصحيح'])
        ->assertSessionHas('status', __('external_cases.disbursement.done.reverted'));

    $fresh = $case->fresh();
    expect($fresh->status)->toBe(ExternalCaseStatus::InBatch)
        ->and($fresh->disbursed_at)->toBeNull()->and($fresh->disbursed_by)->toBeNull()
        ->and($fresh->rejected_at)->toBeNull()->and($fresh->rejection_reason)->toBeNull()
        ->and($fresh->batch_id)->not->toBeNull();
})->with([ExternalCaseStatus::Disbursed, ExternalCaseStatus::Rejected]);

it('refuses a case outside a batch, even one marked in_batch', function (ExternalCaseStatus $status) {
    $case = ExternalCase::factory()->create([
        'governorate_id' => $this->alpha->id, 'status' => $status, 'batch_id' => null, 'amount' => 10, 'currency' => Currency::Usd,
    ]);
    $before = DataVersion::current();

    $this->actingAs($this->committee)->postJson(route('external-disbursements.approve', $case))
        ->assertUnprocessable()->assertJsonValidationErrors(['status' => __('external_cases.disbursement.not_in_batch')]);
    $this->actingAs($this->committee)->postJson(route('external-disbursements.reject', $case), ['reason' => 'سبب'])->assertUnprocessable();

    expect($case->fresh()->status)->toBe($status)
        ->and(Activity::query()->where('event', 'status_changed')->count())->toBe(0)
        ->and(DataVersion::current())->toBe($before);
})->with([ExternalCaseStatus::GovernorateApproved, ExternalCaseStatus::InBatch]);

it('refuses a move the status table does not allow', function (ExternalCaseStatus $status, string $route, array $body) {
    $case = batchCase($this->alpha, $status);

    $this->actingAs($this->admin)->postJson(route($route, $case), $body)->assertUnprocessable()->assertJsonValidationErrors('status');

    expect($case->fresh()->status)->toBe($status);
})->with([
    'disburse a disbursed case' => [ExternalCaseStatus::Disbursed, 'external-disbursements.approve', []],
    'reject a disbursed case' => [ExternalCaseStatus::Disbursed, 'external-disbursements.reject', ['reason' => 'سبب']],
    'disburse a rejected case' => [ExternalCaseStatus::Rejected, 'external-disbursements.approve', []],
    'revert a case still in the batch' => [ExternalCaseStatus::InBatch, 'external-disbursements.revert', ['reason' => 'سبب']],
    'disburse an approved case' => [ExternalCaseStatus::GovernorateApproved, 'external-disbursements.approve', []],
]);

it('refuses to disburse a case that has no amount and currency', function () {
    $case = batchCase($this->alpha, override: ['amount' => null, 'currency' => null]);

    $this->actingAs($this->committee)->postJson(route('external-disbursements.approve', $case))
        ->assertUnprocessable()->assertJsonValidationErrors(['status' => __('external_cases.disbursement.no_amount')]);
});

it('answers 403 for another governorate, and for a user with no governorate, on every route', function () {
    $case = batchCase($this->alpha);
    $north = Ext::user([...ALL_DISBURSEMENT, 'disbursements.revert'], $this->north);
    $nowhere = Ext::user([...ALL_DISBURSEMENT, 'disbursements.revert']);

    foreach ([$north, $nowhere] as $user) {
        $this->actingAs($user)->get(route('external-disbursements.show', $case))->assertForbidden();
        $this->actingAs($user)->postJson(route('external-disbursements.approve', $case))->assertForbidden();
        $this->actingAs($user)->postJson(route('external-disbursements.reject', $case), ['reason' => 'سبب'])->assertForbidden();
        $this->actingAs($user)->postJson(route('external-disbursements.revert', $case), ['reason' => 'سبب'])->assertForbidden();
    }

    expect($case->fresh()->status)->toBe(ExternalCaseStatus::InBatch);
});

it('lets a user with the all-governorates permission act on any governorate', function () {
    $case = batchCase($this->north);
    $everywhere = Ext::user([...ALL_DISBURSEMENT, 'external_cases.all_governorates']);

    $this->actingAs($everywhere)->post(route('external-disbursements.approve', $case))->assertRedirect();

    expect($case->fresh()->status)->toBe(ExternalCaseStatus::Disbursed);
});

it('re-checks the governorate inside the service, on the locked row', function () {
    $case = batchCase($this->north);

    expect(fn () => app(ExternalCaseDisbursementService::class)->disburse($case->id, $this->committee))->toThrow(AuthorizationException::class);
    expect($case->fresh()->status)->toBe(ExternalCaseStatus::InBatch);
});

it('refuses the second of two identical requests under the row lock and audits once', function () {
    $case = batchCase($this->alpha);
    $service = app(ExternalCaseDisbursementService::class);

    $service->disburse($case->id, $this->committee);

    expect(fn () => $service->disburse($case->id, $this->committee))->toThrow(ValidationException::class)
        ->and(fn () => $service->reject($case->id, $this->committee, 'سبب'))->toThrow(ValidationException::class)
        ->and(Activity::query()->where('event', 'status_changed')->count())->toBe(1);
});

it('answers 403 to each route without its permission', function (string $route, string $permission, array $body) {
    $case = batchCase($this->alpha);
    $others = array_values(array_diff([...ALL_DISBURSEMENT, 'disbursements.revert'], [$permission]));

    $this->actingAs(Ext::user($others, $this->alpha));
    $response = str_ends_with($route, 'show') ? $this->get(route($route, $case)) : $this->postJson(route($route, $case), $body);

    $response->assertForbidden();
    expect($case->fresh()->status)->toBe(ExternalCaseStatus::InBatch);
})->with([
    ['external-disbursements.show', 'disbursements.view', []],
    ['external-disbursements.approve', 'disbursements.approve', []],
    ['external-disbursements.reject', 'disbursements.reject', ['reason' => 'سبب']],
    ['external-disbursements.revert', 'disbursements.revert', ['reason' => 'سبب']],
]);

it('answers 404 for a case that does not exist and for a non-numeric id', function () {
    $this->actingAs($this->committee)->postJson(route('external-disbursements.approve', 999999))->assertNotFound();
    $this->actingAs($this->committee)->postJson('/external-disbursements/abc/approve')->assertNotFound();
});

it('draws only the buttons the user may press in the card', function () {
    $case = batchCase($this->alpha);

    $page = fn (User $user) => $this->actingAs($user)->get(route('external-disbursements.show', $case))->assertOk()
        ->viewData('page')['props']['card'];

    expect($page($this->committee)['actions'])->toBe(['approve' => true, 'reject' => true, 'revert' => false])
        ->and($page($this->committee)['batch'])->toContain('/')
        ->and($page($this->committee)['section'])->toBe('external');

    app(ExternalCaseDisbursementService::class)->disburse($case->id, $this->committee);

    expect($page($this->committee)['actions'])->toBe(['approve' => false, 'reject' => false, 'revert' => false])
        ->and($page($this->admin)['actions'])->toBe(['approve' => false, 'reject' => false, 'revert' => true]);
});

it('explains why a case outside a batch has no buttons', function () {
    $case = ExternalCase::factory()->governorateApproved()->create(['governorate_id' => $this->alpha->id]);

    $card = $this->actingAs($this->committee)->get(route('external-disbursements.show', $case))->assertOk()->viewData('page')['props']['card'];

    expect($card['actions'])->toBe(['approve' => false, 'reject' => false, 'revert' => false])
        ->and($card['hint'])->toBe(__('external_cases.disbursement.not_in_batch'));
});
