<?php

use App\Enums\Gender;
use App\Enums\HousingType;
use App\Enums\MaritalStatus;
use App\Models\CaseStudy;
use App\Models\Person;
use App\Models\User;
use App\Repositories\Contracts\CaseStudyRepository;
use App\Services\CaseStudies\CaseStudyLetterService;
use App\Services\Pdf\CaseStudyLetterRenderer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

function printer(): User
{
    Permission::findOrCreate('case_studies.print', 'web');

    return tap(User::factory()->create())->givePermissionTo('case_studies.print');
}

function snapshot(array $extra = []): array
{
    return ['full_name' => 'فلان الفلاني', 'national_id' => '900000001', 'gender' => Gender::Female->value, 'marital_status' => MaritalStatus::Widowed->value, ...$extra]; // @fake-pii
}

it('streams the letter as a pdf named by number and year only', function () {
    $study = CaseStudy::factory()->create(['outgoing_number' => 15, 'outgoing_year' => 2026, 'person_snapshot' => snapshot()]);
    $before = glob(storage_path('{,app/,framework/}*'), GLOB_BRACE);

    $response = $this->actingAs(printer())->get(route('case-studies.letter', $study));

    $response->assertOk();
    expect($response->headers->get('Content-Type'))->toContain('application/pdf')
        ->and($response->headers->get('Content-Disposition'))->toContain('15-2026.pdf')->not->toContain('فلان')
        ->and(substr($response->streamedContent(), 0, 5))->toBe('%PDF-')
        ->and(glob(storage_path('{,app/,framework/}*'), GLOB_BRACE))->toBe($before);
});

it('forbids the letter without case_studies.print', function () {
    $study = CaseStudy::factory()->create();

    $this->actingAs(User::factory()->create())->get(route('case-studies.letter', $study))->assertForbidden();
});

it('answers 404 for a deleted study', function () {
    $study = CaseStudy::factory()->create();
    $study->delete();

    $this->actingAs(printer())->get(route('case-studies.letter', $study->id))->assertNotFound();
});

it('prints the first letter without history and the second with the first and its amount', function () {
    $person = Person::factory()->create();
    $first = CaseStudy::factory()->for($person)->disbursed()->create(['amount' => 150, 'currency' => 'ILS', 'person_snapshot' => snapshot()]);
    $second = CaseStudy::factory()->for($person)->create(['amount' => 777, 'currency' => 'USD', 'person_snapshot' => snapshot()]);
    $service = app(CaseStudyLetterService::class);
    $renderer = app(CaseStudyLetterRenderer::class);

    $firstHtml = $renderer->html($service->data($first));
    $secondHtml = $renderer->html($service->data($second));

    expect($firstHtml)->toContain('لم يسجل طرفنا أي مساعدة اجتماعية')->not->toContain('777')->not->toContain('150')
        ->and($secondHtml)->toContain('150 ILS')->toContain('تم الصرف')->not->toContain('777')->not->toContain('لم يسجل طرفنا');
});

it('lists only live earlier studies, at most 50, oldest first', function () {
    $person = Person::factory()->create();
    $old = CaseStudy::factory()->for($person)->count(52)->create();
    $old->first()->delete();
    $current = CaseStudy::factory()->for($person)->create();
    CaseStudy::factory()->for($person)->create();

    $rows = app(CaseStudyRepository::class)->previousForPerson($person->id, $current->id, 50);

    expect($rows)->toHaveCount(50)->and($rows->first()->id)->toBe($old[2]->id)->and($rows->last()->id)->toBe($old->last()->id);
});

it('uses the frozen snapshot, not the live person', function () {
    $person = Person::factory()->create(['full_name' => 'اسم جديد']);
    $study = CaseStudy::factory()->for($person)->create(['person_snapshot' => snapshot(), 'housing_type' => HousingType::Owned]);

    $html = app(CaseStudyLetterRenderer::class)->html(app(CaseStudyLetterService::class)->data($study));

    expect($html)->toContain('فلان الفلاني')->not->toContain('اسم جديد')->toContain('الأخت');
});

it('rate limits the letter at 120 a minute and not in the export limiter', function () {
    expect(Route::getRoutes()->getByName('case-studies.letter')->gatherMiddleware())
        ->toContain('throttle:letter')->not->toContain('throttle:export');
});
