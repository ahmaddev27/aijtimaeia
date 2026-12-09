<?php

use App\Models\ExternalCase;
use App\Models\ExternalPerson;
use App\Models\Governorate;
use App\Services\ExternalCases\ExternalCaseLetterService;
use App\Services\Pdf\CaseStudyLetterRenderer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\ExternalCaseHelpers as Ext;
use Tests\Support\StorageSnapshot;

uses(RefreshDatabase::class);

function letterSnapshot(array $extra = []): array
{
    // The marker comes first on the line: the scanner splits a line inside some Arabic letters.
    return /* @fake-pii */ ['full_name' => 'فلان الفلاني', 'national_id' => '900000001', 'gender' => 'male', 'marital_status' => 'married', 'governorate' => 'الجبل', ...$extra];
}

beforeEach(function () {
    $this->alpha = Governorate::factory()->create();
    $this->north = Governorate::factory()->create();
    $this->case = ExternalCase::factory()->create([
        'governorate_id' => $this->alpha->id, 'outgoing_number' => 15, 'outgoing_year' => 2026, 'person_snapshot' => letterSnapshot(),
    ]);
});

it('streams the letter as a pdf named by number and year only, and stores nothing', function () {
    $before = StorageSnapshot::files();

    $response = $this->actingAs(Ext::clerk($this->alpha))->get(route('external-cases.letter', $this->case))->assertOk();

    expect($response->headers->get('Content-Type'))->toContain('application/pdf')
        ->and($response->headers->get('Content-Disposition'))->toContain('15-2026.pdf')->not->toContain('فلان')
        ->and(substr($response->streamedContent(), 0, 5))->toBe('%PDF-')
        ->and(StorageSnapshot::files())->toBe($before);
});

it('audits the print with the request id only', function () {
    $this->actingAs(Ext::clerk($this->alpha))->get(route('external-cases.letter', $this->case))->assertOk()->streamedContent();

    $row = Activity::query()->where('log_name', 'export')->firstOrFail();
    expect($row->properties['external_case_id'])->toBe($this->case->id)
        ->and($row->properties['type'])->toBe('external_case_letter')
        ->and(json_encode($row->properties))->not->toContain('فلان');
});

it('refuses the letter of another governorate and a user without print', function () {
    $this->actingAs(Ext::clerk($this->north))->get(route('external-cases.letter', $this->case))->assertForbidden();
    $this->actingAs(Ext::user(['external_cases.view'], $this->alpha))->get(route('external-cases.letter', $this->case))->assertForbidden();
});

it('prints the letter without the task line and with the external number', function () {
    $data = app(ExternalCaseLetterService::class)->data($this->case);
    $html = app(CaseStudyLetterRenderer::class)->html($data);

    expect($data->task)->toBe('')->and($data->outgoingNumber)->toBe('15/2026')
        ->and($html)->not->toContain('المهمة')
        ->and($html)->toContain('15/2026')->toContain('الموضوع : دراسة حالة لــ فلان الفلاني')->not->toContain('بخصوص');
});

it('lists the same person\'s other requests as the previous letters', function () {
    $person = ExternalPerson::factory()->create(['governorate_id' => $this->alpha->id]);
    $other = ExternalPerson::factory()->create(['governorate_id' => $this->alpha->id]);
    $current = ExternalCase::factory()->create(['external_person_id' => $person->id, 'governorate_id' => $this->alpha->id, 'person_snapshot' => letterSnapshot()]);
    ExternalCase::factory()->disbursed()->create(['external_person_id' => $person->id, 'governorate_id' => $this->alpha->id, 'person_snapshot' => letterSnapshot(['full_name' => 'سجل سابق'])]);
    ExternalCase::factory()->disbursed()->create(['external_person_id' => $other->id, 'governorate_id' => $this->alpha->id, 'person_snapshot' => letterSnapshot(['full_name' => 'شخص آخر'])]);

    $rows = app(ExternalCaseLetterService::class)->data($current)->previousLetters;

    expect($rows)->toHaveCount(1)->and($rows[0]->name)->toBe('سجل سابق');
});

it('refuses a letter whose snapshot lacks the gender', function () {
    $case = ExternalCase::factory()->create(['governorate_id' => $this->alpha->id, 'person_snapshot' => letterSnapshot(['gender' => null])]);

    $this->actingAs(Ext::clerk($this->alpha))->get(route('external-cases.letter', $case))->assertSessionHasErrors('letter');
});
