<?php

use App\Enums\AuditLogName;
use App\Models\CaseStudy;
use App\Models\DocumentSequence;
use App\Models\Person;
use App\Models\User;
use App\Services\OutgoingNumberService;
use App\Support\DataVersion;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

function studyDeleter(): User
{
    Permission::findOrCreate('case_studies.delete', 'web');

    return User::factory()->create()->givePermissionTo('case_studies.delete');
}

it('soft-deletes a pending study, audits it and bumps the data version', function () {
    $study = CaseStudy::factory()->create();
    $before = DataVersion::current();

    $this->actingAs(studyDeleter())->delete(route('case-studies.destroy', $study))
        ->assertRedirect(route('case-studies.index'));

    expect(CaseStudy::query()->find($study->id))->toBeNull()
        ->and(CaseStudy::withTrashed()->find($study->id)?->deleted_at)->not->toBeNull()
        ->and(DataVersion::current())->toBeGreaterThan($before);

    $entry = Activity::query()->where('log_name', AuditLogName::CaseStudy->value)->where('event', 'deleted')->first();
    expect($entry)->not->toBeNull()->and($entry->subject_id)->toBe($study->id);
});

it('lands back on the list with its filters after a delete made from the list', function () {
    $study = CaseStudy::factory()->create();
    $list = route('case-studies.index', ['status' => 'pending', 'per_page' => 25, 'page' => 2], absolute: false);

    $this->actingAs(studyDeleter())->from($list)
        ->delete(route('case-studies.destroy', $study), ['return' => 'list'])
        ->assertRedirect($list)
        ->assertSessionHas('status', __('case_studies.deleted'));
});

it('goes to the plain list for a delete from the study page or a Referer that is not the list', function (?string $referer, ?string $return) {
    $study = CaseStudy::factory()->create();

    $this->actingAs(studyDeleter())->from($referer ?? '/')
        ->delete(route('case-studies.destroy', $study), $return === null ? [] : ['return' => $return])
        ->assertRedirect(route('case-studies.index'));
})->with([
    'no return flag' => ['/case-studies?status=pending', null],
    'another host' => ['https://evil.test/case-studies', 'list'],
    'the study page' => ['/case-studies/12', 'list'],
]);

it('refuses an unknown return value', function () {
    $study = CaseStudy::factory()->create();

    $this->actingAs(studyDeleter())->deleteJson(route('case-studies.destroy', $study), ['return' => 'http://evil.test'])
        ->assertUnprocessable();
});

it('refuses to delete a disbursed or a rejected study with an Arabic message', function (string $state) {
    $study = CaseStudy::factory()->{$state}()->create();

    $this->actingAs(studyDeleter())->deleteJson(route('case-studies.destroy', $study))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['status'])
        ->assertJsonPath('errors.status.0', __('case_studies.errors.not_pending_delete'));

    expect(CaseStudy::query()->find($study->id))->not->toBeNull();
    expect(Activity::query()->where('event', 'deleted')->count())->toBe(0);
})->with(['disbursed', 'rejected']);

it('answers 404 for a study that does not exist or is deleted already', function () {
    $study = CaseStudy::factory()->create();
    $study->delete();
    $user = studyDeleter();

    $this->actingAs($user)->deleteJson(route('case-studies.destroy', $study->id))->assertNotFound();
    $this->actingAs($user)->deleteJson(route('case-studies.destroy', 999999))->assertNotFound();
});

it('keeps the number reserved: the next study never reuses it and last_number does not go down', function () {
    $moment = CarbonImmutable::parse('2026-03-10 09:00:00', 'UTC');
    $reserve = fn (): CaseStudy => DB::transaction(function () use ($moment) {
        $reserved = app(OutgoingNumberService::class)->next($moment);

        return CaseStudy::factory()->create([
            'person_id' => Person::factory()->create()->id,
            'outgoing_number' => $reserved->number,
            'outgoing_year' => $reserved->year,
        ]);
    });

    $first = $reserve();
    $this->actingAs(studyDeleter())->delete(route('case-studies.destroy', $first))->assertRedirect();
    $second = $reserve();

    expect($first->outgoing_number)->toBe(1)
        ->and($second->outgoing_number)->toBe(2)
        ->and(DocumentSequence::query()->where('name', 'case_study_outgoing')->where('year', 2026)->value('last_number'))->toBe(2)
        ->and(CaseStudy::withTrashed()->where('outgoing_number', 1)->where('outgoing_year', 2026)->exists())->toBeTrue();
});

it('refuses a user without case_studies.delete', function () {
    $study = CaseStudy::factory()->create();

    $this->actingAs(User::factory()->create())->delete(route('case-studies.destroy', $study))->assertForbidden();

    expect(CaseStudy::query()->find($study->id))->not->toBeNull();
});
