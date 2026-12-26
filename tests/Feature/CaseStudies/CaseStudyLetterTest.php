<?php

use App\Enums\AuditEvent;
use App\Enums\AuditLogName;
use App\Enums\Gender;
use App\Enums\HousingType;
use App\Enums\MaritalStatus;
use App\Exceptions\InvalidLetterSnapshot;
use App\Models\CaseStudy;
use App\Models\Person;
use App\Models\User;
use App\Repositories\Contracts\CaseStudyRepository;
use App\Services\CaseStudies\CaseStudyLetterService;
use App\Services\Export\ExportConcurrencyGuard;
use App\Services\Pdf\CaseStudyLetterRenderer;
use App\Services\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Permission;
use Tests\Support\AuthorizationHelpers;
use Tests\Support\EditStudyKit as Edit;
use Tests\Support\FakeViteManifest;
use Tests\Support\StorageSnapshot;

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
    $before = StorageSnapshot::files();

    $response = $this->actingAs(printer())->get(route('case-studies.letter', $study));

    $response->assertOk();
    expect($response->headers->get('Content-Type'))->toContain('application/pdf')
        ->and($response->headers->get('Content-Disposition'))->toContain('15-2026.pdf')->not->toContain('فلان')
        ->and(substr($response->streamedContent(), 0, 5))->toBe('%PDF-')
        ->and(StorageSnapshot::files())->toBe($before);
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
        ->and($secondHtml)->toContain('<span dir="ltr">150</span> شيكل')->not->toContain('ILS')->toContain('رقم الهوية')->toContain('#92D050')->not->toContain('#4CAF50')->toContain('تم الصرف')->not->toContain('777')->not->toContain('لم يسجل طرفنا');
});

it('shows a dash for an earlier study that has no amount yet', function () {
    $person = Person::factory()->create();
    CaseStudy::factory()->for($person)->create(['person_snapshot' => snapshot()]);
    $second = CaseStudy::factory()->for($person)->create(['person_snapshot' => snapshot()]);

    $data = app(CaseStudyLetterService::class)->data($second);

    expect($data->previousLetters)->toHaveCount(1)
        ->and($data->previousLetters[0]->amountWithCurrency)->toBe('—');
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

it('never prints the correspondence recipient on the case-study letter', function () {
    app(SettingsService::class)->update([
        SettingsService::RECIPIENT_NAME => 'مستلم المراسلة التجريبي',
        SettingsService::RECIPIENT_TITLE => 'منصب المراسلة التجريبي',
    ], null);
    $study = CaseStudy::factory()->for(Person::factory()->create())->create(['person_snapshot' => snapshot(), 'housing_type' => HousingType::Owned]);

    $html = app(CaseStudyLetterRenderer::class)->html(app(CaseStudyLetterService::class)->data($study));

    expect($html)->not->toContain('مستلم المراسلة التجريبي')->not->toContain('منصب المراسلة التجريبي');
});

it('uses the frozen snapshot, not the live person', function () {
    $person = Person::factory()->create(['full_name' => 'اسم جديد']);
    $study = CaseStudy::factory()->for($person)->create(['person_snapshot' => snapshot(), 'housing_type' => HousingType::Owned]);

    $html = app(CaseStudyLetterRenderer::class)->html(app(CaseStudyLetterService::class)->data($study));

    expect($html)->toContain('فلان الفلاني')->not->toContain('اسم جديد')->toContain('الأخت');
});

it('refuses to make the letter when the snapshot has no valid gender or marital status', function (array $snapshot, string $key) {
    $study = CaseStudy::factory()->create(['person_snapshot' => $snapshot]);

    try {
        app(CaseStudyLetterService::class)->data($study);
        $this->fail('The letter was made from an incomplete snapshot.');
    } catch (InvalidLetterSnapshot $e) {
        expect($e->getMessage())->toContain((string) $study->id)->toContain($key)
            ->not->toContain('فلان');
    }
})->with([
    'no gender' => [['full_name' => 'فلان الفلاني', 'marital_status' => 'single'], 'gender'],
    'bad gender' => [['full_name' => 'فلان الفلاني', 'gender' => 'x', 'marital_status' => 'single'], 'gender'],
    'no marital status' => [['full_name' => 'فلان الفلاني', 'gender' => 'male'], 'marital_status'],
    'bad marital status' => [['full_name' => 'فلان الفلاني', 'gender' => 'male', 'marital_status' => 'x'], 'marital_status'],
]);

it('answers a bad snapshot with a 422 and an Arabic message for a fetch', function () {
    $study = CaseStudy::factory()->create(['person_snapshot' => ['full_name' => 'فلان الفلاني']]);

    $this->actingAs(printer())->getJson(route('case-studies.letter', $study))
        ->assertStatus(422)->assertJsonPath('message', __('case_studies.letter_snapshot_invalid'));
});

it('sends a browser back to the study page with the Arabic message and logs only the study id', function () {
    Log::spy();
    $study = CaseStudy::factory()->create(['person_snapshot' => ['full_name' => 'فلان الفلاني']]);

    $this->actingAs(printer())->get(route('case-studies.letter', $study))
        ->assertRedirect(route('case-studies.show', $study))
        ->assertSessionHas('error', __('case_studies.letter_snapshot_invalid'))
        ->assertSessionMissing('status');
    Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message, array $context): bool => $context === ['case_study_id' => $study->id]
        && ! str_contains($message.json_encode($context), 'فلان'));
});

it('rate limits the letter at 120 a minute with a real 429 on the next request', function () {
    expect(Route::getRoutes()->getByName('case-studies.letter')->gatherMiddleware())
        ->toContain('throttle:letter')->not->toContain('throttle:export');

    // Missing studies answer 404 cheaply; the limiter counts every request that reaches it.
    $this->actingAs(printer());
    foreach (range(1, 120) as $_) {
        $this->get(route('case-studies.letter', 0))->assertNotFound();
    }

    $this->get(route('case-studies.letter', 0))->assertStatus(429);
});

it('refuses a second concurrent letter download of the same user like an export and logs the refusal', function () {
    $study = CaseStudy::factory()->create(['person_snapshot' => snapshot()]);
    $user = printer();
    $lease = app(ExportConcurrencyGuard::class)->lease($user->id);

    $this->actingAs($user)->get(route('case-studies.letter', $study))->assertStatus(429)->assertSee('لديك تصدير قيد التنفيذ');
    $lease->release();

    $entry = Activity::query()->where('log_name', 'export')->sole();
    expect($entry->properties['refused'])->toBe('user_busy')->and($entry->properties['rows'])->toBe(0);
});

it('frees the lock after a letter so the next download works', function () {
    $study = CaseStudy::factory()->create(['person_snapshot' => snapshot()]);
    $user = printer();

    $this->actingAs($user)->get(route('case-studies.letter', $study))->assertOk()->streamedContent();

    $this->actingAs($user)->get(route('case-studies.letter', $study))->assertOk();
});

it('refuses the letter when the three system export slots are taken', function () {
    $study = CaseStudy::factory()->create(['person_snapshot' => snapshot()]);
    $guard = app(ExportConcurrencyGuard::class);
    $leases = array_map(fn (int $id) => $guard->lease($id), [9001, 9002, 9003]);

    $this->actingAs(printer())->get(route('case-studies.letter', $study))->assertStatus(429)->assertSee('حاول بعد قليل');
    array_map(fn ($lease) => $lease->release(), $leases);
});

it('takes the birth date, governorate and sector from the frozen snapshot', function () {
    $study = CaseStudy::factory()->create(['person_snapshot' => snapshot(['birth_date' => '1980-02-01', 'governorate' => 'الجبل', 'sector' => 'قطاع ص'])]);

    $data = app(CaseStudyLetterService::class)->data($study);

    expect($data->birthDate)->toBe('01-02-1980')->and($data->governorate)->toBe('الجبل')->and($data->sector)->toBe('قطاع ص');
});

it('leaves the optional identity parts empty when the snapshot has none', function () {
    $study = CaseStudy::factory()->create(['person_snapshot' => snapshot(['birth_date' => 'not-a-date'])]);

    $data = app(CaseStudyLetterService::class)->data($study);

    expect($data->birthDate)->toBeNull()->and($data->governorate)->toBeNull()->and($data->sector)->toBeNull();
});

it('prints the current signatory on a study made before they changed, pending or disbursed', function () {
    $settings = app(SettingsService::class);
    $pending = CaseStudy::factory()->create(['person_snapshot' => snapshot()]);
    $disbursed = CaseStudy::factory()->disbursed()->create(['person_snapshot' => snapshot()]);
    $settings->update([SettingsService::SIGNATORY_NAME => 'موقّع أول'], null);

    $settings->update([SettingsService::SIGNATORY_NAME => 'موقّع ثان'], null);

    foreach ([$pending, $disbursed] as $study) {
        $data = app(CaseStudyLetterService::class)->data($study);
        $html = app(CaseStudyLetterRenderer::class)->html($data);
        expect($data->signatoryName)->toBe('موقّع ثان')
            ->and($html)->toContain('موقّع ثان')->not->toContain('موقّع أول');
    }
});

it('audits a printed letter as one export with the study id and no personal data', function () {
    $study = CaseStudy::factory()->create(['person_snapshot' => snapshot()]);

    $response = $this->actingAs(printer())->get(route('case-studies.letter', $study));
    $response->streamedContent();

    $row = Activity::query()->where('log_name', AuditLogName::Export->value)->sole();
    expect($row->event)->toBe(AuditEvent::Exported->value)
        ->and($row->properties['table'])->toBe('case_study_letter')
        ->and($row->properties['format'])->toBe('pdf')
        ->and($row->properties['case_study_id'])->toBe($study->id)
        ->and($row->properties['rows'])->toBe(1)
        ->and(json_encode($row->getAttributes()))->not->toContain('فلان')->not->toContain('900000001'); // @fake-pii
});

it('writes no print entry when the letter could not be built', function () {
    $study = CaseStudy::factory()->create(['person_snapshot' => ['full_name' => 'فلان الفلاني']]);

    $this->actingAs(printer())->get(route('case-studies.letter', $study))->assertRedirect();

    expect(Activity::query()->where('event', AuditEvent::Exported->value)->count())->toBe(0);
});

it('lists the corrected amount of an earlier disbursed study on the next letter', function () {
    FakeViteManifest::install();
    $person = Person::factory()->create();
    $first = CaseStudy::factory()->for($person)->disbursed()->create(['amount' => 100, 'currency' => 'ILS', 'person_snapshot' => snapshot()]);
    $second = CaseStudy::factory()->for($person)->create(['person_snapshot' => snapshot()]);
    $admin = AuthorizationHelpers::superAdmin();

    Edit::save($admin, $first, Edit::money($admin, $first, ['amount' => '200']))->assertSessionHasNoErrors();

    $html = app(CaseStudyLetterRenderer::class)->html(app(CaseStudyLetterService::class)->data($second->fresh()));
    expect($html)->toContain('<span dir="ltr">200</span> شيكل');
    FakeViteManifest::remove();
});
