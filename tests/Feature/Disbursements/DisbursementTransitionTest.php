<?php

use App\Enums\CaseStudyStatus;
use App\Jobs\RefreshDashboardStatsJob;
use App\Models\CaseStudy;
use App\Models\User;
use App\Repositories\Contracts\DisbursementRepository;
use App\Repositories\Contracts\PersonRepository;
use App\Services\Audit\AuditLogger;
use App\Services\Correspondences\LetterRefreshService;
use App\Services\DisbursementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Permission;
use Tests\Support\AuthorizationHelpers;

uses(RefreshDatabase::class);

function moverWith(string ...$permissions): User
{
    foreach ($permissions as $permission) {
        Permission::findOrCreate($permission, 'web');
    }

    return tap(User::factory()->create())->givePermissionTo($permissions);
}

function studyIn(CaseStudyStatus $status): CaseStudy
{
    return match ($status) {
        CaseStudyStatus::Pending => CaseStudy::factory()->create(),
        CaseStudyStatus::Disbursed => CaseStudy::factory()->disbursed()->create(),
        CaseStudyStatus::Rejected => CaseStudy::factory()->rejected()->create(),
    };
}

/** @return array{amount: string, currency: string} what the approve dialog sends. */
function approvalBody(array $overrides = []): array
{
    return [...['amount' => '250.50', 'currency' => 'ILS'], ...$overrides];
}

/** Calls the action the way the screen does and returns the response. */
function moveTo(CaseStudyStatus $target, CaseStudy $study): TestResponse
{
    return match ($target) {
        CaseStudyStatus::Disbursed => test()->postJson(route('disbursements.approve', $study), approvalBody()),
        CaseStudyStatus::Rejected => test()->postJson(route('disbursements.reject', $study), ['reason' => 'سبب الاختبار']),
        CaseStudyStatus::Pending => test()->postJson(route('disbursements.revert', $study), ['reason' => 'سبب التراجع']),
    };
}

it('runs every ordered pair of states: the allowed ones succeed, the others are refused in Arabic and change nothing', function (CaseStudyStatus $from, CaseStudyStatus $to) {
    $admin = AuthorizationHelpers::superAdmin();
    $study = studyIn($from);
    $this->actingAs($admin);

    $response = moveTo($to, $study);

    if ($from->canTransitionTo($to)) {
        $response->assertRedirect(route('disbursements.show', $study));
        expect($study->fresh()->status)->toBe($to)
            ->and(Activity::query()->where('log_name', 'case_study')->count())->toBe(1);

        return;
    }

    $response->assertUnprocessable()->assertJsonValidationErrors('status');
    expect($response->json('errors.status.0'))->toContain('الدراسة الآن: '.$from->label())
        ->and($study->fresh()->status)->toBe($from)
        ->and(Activity::query()->where('log_name', 'case_study')->count())->toBe(0);
})->with(function () {
    foreach (CaseStudyStatus::cases() as $from) {
        foreach (CaseStudyStatus::cases() as $to) {
            yield "{$from->value} to {$to->value}" => [$from, $to];
        }
    }
});

it('stores the amount and currency entered at disbursement and audits them with the status', function () {
    $user = moverWith('disbursements.approve');
    $study = CaseStudy::factory()->create();

    $this->actingAs($user)->postJson(route('disbursements.approve', $study), approvalBody())->assertRedirect();

    $entry = Activity::query()->where('log_name', 'case_study')->sole();
    expect($study->fresh()->amount)->toBe('250.50')
        ->and($study->fresh()->currency->value)->toBe('ILS')
        ->and($entry->attribute_changes['attributes']['amount'])->toBe('250.50')
        ->and($entry->attribute_changes['attributes']['currency'])->toBe('ILS');
});

it('records who disbursed and when, and the audit entry keeps both states', function () {
    $user = moverWith('disbursements.approve');
    $study = CaseStudy::factory()->create();

    $this->actingAs($user)->postJson(route('disbursements.approve', $study), approvalBody())->assertRedirect();

    $fresh = $study->fresh();
    $entry = Activity::query()->where('log_name', 'case_study')->sole();

    expect($fresh->disbursed_by)->toBe($user->id)->and($fresh->disbursed_at)->not->toBeNull()
        ->and($fresh->updated_by)->toBe($user->id)
        ->and($entry->event)->toBe('status_changed')
        ->and($entry->subject_id)->toBe($study->id)
        ->and($entry->causer_id)->toBe($user->id)
        ->and($entry->attribute_changes['old']['status'])->toBe('pending')
        ->and($entry->attribute_changes['attributes']['status'])->toBe('disbursed')
        ->and($entry->properties['previous']['status'])->toBe('pending');
});

it('records who rejected, when and why', function () {
    $user = moverWith('disbursements.reject');
    $study = CaseStudy::factory()->create();

    $this->actingAs($user)->postJson(route('disbursements.reject', $study), ['reason' => 'بيانات ناقصة'])->assertRedirect();

    $fresh = $study->fresh();
    $entry = Activity::query()->where('log_name', 'case_study')->sole();

    expect($fresh->status)->toBe(CaseStudyStatus::Rejected)
        ->and($fresh->rejected_by)->toBe($user->id)->and($fresh->rejected_at)->not->toBeNull()
        ->and($fresh->rejection_reason)->toBe('بيانات ناقصة')
        ->and($entry->properties['reason'])->toBe('بيانات ناقصة');
});

it('clears the disbursement on revert and keeps the whole previous state in the audit log', function () {
    $admin = AuthorizationHelpers::superAdmin();
    $study = CaseStudy::factory()->disbursed($admin->id)->create();
    $study->forceFill(['rejection_reason' => 'سبب قديم'])->save();

    $this->actingAs($admin)->postJson(route('disbursements.revert', $study), ['reason' => 'خطأ في الصرف'])->assertRedirect();

    $fresh = $study->fresh();
    $previous = Activity::query()->where('log_name', 'case_study')->sole()->properties;

    expect($fresh->status)->toBe(CaseStudyStatus::Pending)
        ->and($fresh->disbursed_at)->toBeNull()->and($fresh->disbursed_by)->toBeNull()
        ->and($fresh->amount)->toBeNull()->and($fresh->currency)->toBeNull()
        ->and($fresh->rejected_at)->toBeNull()->and($fresh->rejected_by)->toBeNull()
        ->and($fresh->rejection_reason)->toBeNull()
        ->and($previous['reason'])->toBe('خطأ في الصرف')
        ->and($previous['previous']['status'])->toBe('disbursed')
        ->and($previous['previous']['disbursed_by'])->toBe($admin->id)
        ->and($previous['previous']['amount'])->toBe('100.00')
        ->and($previous['previous']['currency'])->toBe('USD')
        ->and($previous['previous']['disbursed_at'])->not->toBeNull()
        ->and($previous['previous']['rejection_reason'])->toBe('سبب قديم');
});

it('keeps a rejection reason, who rejected and when in the audit log when a rejected study is reverted', function () {
    $admin = AuthorizationHelpers::superAdmin();
    $study = CaseStudy::factory()->rejected($admin->id)->create();

    $this->actingAs($admin)->postJson(route('disbursements.revert', $study), ['reason' => 'إعادة النظر'])->assertRedirect();

    $previous = Activity::query()->where('log_name', 'case_study')->sole()->properties['previous'];

    expect($study->fresh()->rejection_reason)->toBeNull()
        ->and($previous['rejection_reason'])->toBe('سبب الرفض')
        ->and($previous['rejected_by'])->toBe($admin->id)
        ->and($previous['rejected_at'])->not->toBeNull();
});

it('refuses an approval without a valid amount and currency', function (array $body, array $errors) {
    $study = CaseStudy::factory()->create();

    $this->actingAs(moverWith('disbursements.approve'))->postJson(route('disbursements.approve', $study), $body)
        ->assertUnprocessable()->assertJsonValidationErrors($errors);

    expect($study->fresh()->status)->toBe(CaseStudyStatus::Pending)->and($study->fresh()->amount)->toBeNull();
})->with([
    'nothing' => [[], ['amount', 'currency']],
    'no currency' => [['amount' => '10'], ['currency']],
    'no amount' => [['currency' => 'USD'], ['amount']],
    'zero' => [['amount' => '0', 'currency' => 'USD'], ['amount']],
    'negative' => [['amount' => '-5', 'currency' => 'USD'], ['amount']],
    'not a number' => [['amount' => 'abc', 'currency' => 'USD'], ['amount']],
    'too large' => [['amount' => '10000000000', 'currency' => 'USD'], ['amount']],
    'unknown currency' => [['amount' => '10', 'currency' => 'EUR'], ['currency']],
    'three decimals' => [['amount' => '10.999', 'currency' => 'USD'], ['amount']],
    'exponent' => [['amount' => '1e3', 'currency' => 'USD'], ['amount']],
]);

it('stores the amount with two decimals, from Arabic digits and separators too', function (string $typed, string $stored) {
    $study = CaseStudy::factory()->create();

    $this->actingAs(moverWith('disbursements.approve'))->postJson(route('disbursements.approve', $study), approvalBody(['amount' => $typed]))->assertRedirect();

    $entry = Activity::query()->where('log_name', 'case_study')->sole();
    expect($study->fresh()->amount)->toBe($stored)->and($entry->attribute_changes['attributes']['amount'])->toBe($stored);
})->with([
    'one decimal' => ['250.5', '250.50'],
    'whole number' => ['250', '250.00'],
    'Arabic digits and decimal mark' => ['١٥٠٫٥', '150.50'],
    'Arabic thousands separator' => ['١٬٢٠٠٫٧٥', '1200.75'],
]);

it('overwrites the amount a legacy pending study holds and audits the old value', function () {
    $study = CaseStudy::factory()->create(['amount' => 80, 'currency' => 'USD']);

    $this->actingAs(moverWith('disbursements.approve'))->postJson(route('disbursements.approve', $study), approvalBody())->assertRedirect();

    $changes = Activity::query()->where('log_name', 'case_study')->sole()->attribute_changes;
    expect($study->fresh()->amount)->toBe('250.50')->and($study->fresh()->currency->value)->toBe('ILS')
        ->and($changes['old']['amount'])->toBe('80.00')->and($changes['old']['currency'])->toBe('USD')
        ->and($changes['attributes']['amount'])->toBe('250.50')->and($changes['attributes']['currency'])->toBe('ILS');
});

it('audits the old amount and currency of a reverted study and nulls them in the new values', function () {
    $admin = AuthorizationHelpers::superAdmin();
    $study = CaseStudy::factory()->disbursed($admin->id)->create(['amount' => 75.5, 'currency' => 'ILS']);

    $this->actingAs($admin)->postJson(route('disbursements.revert', $study), ['reason' => 'خطأ في الصرف'])->assertRedirect();

    $changes = Activity::query()->where('log_name', 'case_study')->sole()->attribute_changes;
    expect($changes['old']['amount'])->toBe('75.50')->and($changes['old']['currency'])->toBe('ILS')
        ->and($changes['attributes'])->toHaveKeys(['amount', 'currency'])
        ->and($changes['attributes']['amount'])->toBeNull()->and($changes['attributes']['currency'])->toBeNull();
});

it('refuses a rejection or a revert without a reason, or with one over 500 characters', function (string $route, string $permission, array $body) {
    $study = $route === 'disbursements.revert' ? CaseStudy::factory()->disbursed()->create() : CaseStudy::factory()->create();

    $this->actingAs(moverWith($permission))->postJson(route($route, $study), $body)
        ->assertUnprocessable()->assertJsonValidationErrors('reason');
})->with([
    'reject without' => ['disbursements.reject', 'disbursements.reject', []],
    'reject blank' => ['disbursements.reject', 'disbursements.reject', ['reason' => '   ']],
    'reject too long' => ['disbursements.reject', 'disbursements.reject', ['reason' => str_repeat('ب', 501)]],
    'revert without' => ['disbursements.revert', 'disbursements.revert', []],
    'revert too long' => ['disbursements.revert', 'disbursements.revert', ['reason' => str_repeat('ب', 501)]],
]);

it('accepts a reason of exactly 500 characters', function () {
    $study = CaseStudy::factory()->disbursed()->create();

    $this->actingAs(moverWith('disbursements.revert'))
        ->postJson(route('disbursements.revert', $study), ['reason' => str_repeat('ب', 500)])->assertRedirect();
});

it('answers 403 to a revert without disbursements.revert even with approve and reject', function () {
    $study = CaseStudy::factory()->disbursed()->create();

    $this->actingAs(moverWith('disbursements.view', 'disbursements.approve', 'disbursements.reject'))
        ->postJson(route('disbursements.revert', $study), ['reason' => 'سبب'])->assertForbidden();

    expect($study->fresh()->status)->toBe(CaseStudyStatus::Disbursed);
});

it('lets only a super admin revert by default', function () {
    $study = CaseStudy::factory()->rejected()->create();

    $this->actingAs(AuthorizationHelpers::superAdmin())
        ->postJson(route('disbursements.revert', $study), ['reason' => 'سبب'])->assertRedirect();
});

it('answers 403 to approve and reject without their permission', function () {
    $study = CaseStudy::factory()->create();
    $this->actingAs(moverWith('disbursements.view'));

    $this->postJson(route('disbursements.approve', $study), approvalBody())->assertForbidden();
    $this->postJson(route('disbursements.reject', $study), ['reason' => 'سبب'])->assertForbidden();
});

it('refuses the second of two identical requests with the current status and writes one entry', function () {
    $admin = AuthorizationHelpers::superAdmin();
    $study = CaseStudy::factory()->create();
    $this->actingAs($admin);

    $this->postJson(route('disbursements.approve', $study), approvalBody())->assertRedirect();
    $second = $this->postJson(route('disbursements.approve', $study), approvalBody());

    $second->assertUnprocessable();
    expect($second->json('errors.status.0'))->toContain('الدراسة الآن: تم الصرف')
        ->and(Activity::query()->where('log_name', 'case_study')->count())->toBe(1);

    $this->postJson(route('disbursements.revert', $study), ['reason' => 'سبب'])->assertRedirect();
    $this->postJson(route('disbursements.revert', $study), ['reason' => 'سبب'])->assertUnprocessable();

    expect(Activity::query()->where('log_name', 'case_study')->count())->toBe(2);
});

it('answers 404 for a deleted study', function () {
    $study = CaseStudy::factory()->create();
    $study->delete();

    $this->actingAs(AuthorizationHelpers::superAdmin())
        ->postJson(route('disbursements.approve', $study->id), approvalBody())->assertNotFound();
});

it('rolls the status change back when the audit entry fails', function () {
    $study = CaseStudy::factory()->create();
    $audit = Mockery::mock(AuditLogger::class);
    $audit->shouldReceive('statusTransition')->andThrow(new RuntimeException('audit failed'));
    $service = new DisbursementService(app(DisbursementRepository::class), $audit, app(PersonRepository::class), app(LetterRefreshService::class));

    expect(fn () => $service->approve($study->id, AuthorizationHelpers::superAdmin(), '100.00', 'USD'))->toThrow(RuntimeException::class);

    $fresh = $study->fresh();
    expect($fresh->status)->toBe(CaseStudyStatus::Pending)->and($fresh->disbursed_at)->toBeNull()->and($fresh->amount)->toBeNull();
});

it('keeps the rejection reason and the previous state in the stored audit properties', function () {
    expect(config('activitylog.default_except_attributes'))->not->toContain('rejection_reason', 'properties', 'disbursed_by');
});

it('pushes the dashboard refresh after each transition', function (CaseStudyStatus $from, CaseStudyStatus $to) {
    Queue::fake();
    $this->actingAs(AuthorizationHelpers::superAdmin());

    moveTo($to, studyIn($from))->assertRedirect();

    Queue::assertPushed(RefreshDashboardStatsJob::class);
})->with([
    'approve' => [CaseStudyStatus::Pending, CaseStudyStatus::Disbursed],
    'reject' => [CaseStudyStatus::Pending, CaseStudyStatus::Rejected],
    'revert' => [CaseStudyStatus::Disbursed, CaseStudyStatus::Pending],
]);

it('pushes nothing when the transition is refused', function () {
    Queue::fake();
    $this->actingAs(AuthorizationHelpers::superAdmin());

    moveTo(CaseStudyStatus::Disbursed, studyIn(CaseStudyStatus::Disbursed))->assertUnprocessable();

    Queue::assertNothingPushed();
});
