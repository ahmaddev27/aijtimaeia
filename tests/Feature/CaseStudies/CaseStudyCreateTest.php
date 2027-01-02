<?php

use App\Enums\CaseStudyStatus;
use App\Enums\Gender;
use App\Enums\IdStatus;
use App\Enums\PersonSource;
use App\Jobs\RefreshDashboardStatsJob;
use App\Models\CaseStudy;
use App\Models\Person;
use App\Repositories\Contracts\CaseStudyRepository;
use App\Repositories\Eloquent\EloquentCaseStudyRepository;
use App\Support\BusinessTime;
use App\Support\DataVersion;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\CaseStudyFormInput as Form;
use Tests\Support\FakeNationalId;
use Tests\Support\FakeViteManifest;

uses(RefreshDatabase::class);

beforeEach(fn () => FakeViteManifest::install());
afterEach(fn () => FakeViteManifest::remove());

function saver(array $extra = [])
{
    return Form::user(['case_studies.create', 'case_studies.view', ...$extra]);
}

it('creates a pending study with a number and a snapshot, and fills the empty person fields', function () {
    $person = Person::factory()->create(['gender' => null, 'marital_status' => null]);
    $versionBefore = DataVersion::current();

    $response = $this->actingAs(saver())->post(route('case-studies.store'), Form::body($person->id, ['full_name' => $person->full_name]));

    $study = CaseStudy::query()->firstOrFail();
    $response->assertRedirect(route('case-studies.show', $study->id))
        ->assertSessionHas('status', fn (string $text) => str_contains($text, '1/'.BusinessTime::year()));
    expect($study->status)->toBe(CaseStudyStatus::Pending)
        ->and($study->outgoing_number)->toBe(1)
        ->and($study->outgoing_year)->toBe(BusinessTime::year())
        ->and($study->letter_date->toDateString())->toBe(BusinessTime::today()->toDateString())
        ->and($study->person_snapshot['national_id'])->toBe($person->national_id)
        ->and($study->person_snapshot['gender'])->toBe('male')
        ->and($study->amount)->toBeNull()
        ->and($study->currency)->toBeNull()
        ->and($person->fresh()->gender)->toBe(Gender::Male)
        ->and(DataVersion::current())->toBeGreaterThan($versionBefore);

    $audit = Activity::query()->where('log_name', 'person')->where('event', 'updated')->get();
    expect($audit)->toHaveCount(1)
        ->and(array_keys($audit->first()->attribute_changes['attributes']))->toContain('gender', 'marital_status');
    expect(Activity::query()->where('log_name', 'case_study')->where('event', 'created')->count())->toBe(1);
});

it('ignores an amount and a currency sent at creation', function () {
    $person = Person::factory()->create();

    $this->actingAs(saver())->post(route('case-studies.store'), Form::body($person->id, ['full_name' => $person->full_name], ['amount' => '500', 'currency' => 'ILS']))
        ->assertSessionHasNoErrors();

    $study = CaseStudy::query()->firstOrFail();
    expect($study->amount)->toBeNull()->and($study->currency)->toBeNull();
});

it('numbers the studies one after the other', function () {
    $user = saver();

    foreach (Person::factory()->count(2)->create() as $person) {
        $this->actingAs($user)->post(route('case-studies.store'), Form::body($person->id, ['full_name' => $person->full_name]));
    }

    expect(CaseStudy::query()->orderBy('id')->pluck('outgoing_number')->all())->toBe([1, 2]);
});

it('enters a person once a month and again in another month', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-20 10:00:00', BusinessTime::zone()));
    $person = Person::factory()->create();
    $user = saver();
    $enter = fn (string $day) => $this->actingAs($user)
        ->post(route('case-studies.store'), Form::body($person->id, ['full_name' => $person->full_name], ['study_date' => $day]));

    $enter('2026-12-01')->assertSessionHasNoErrors();
    $enter('2026-12-20')->assertSessionHasErrors(['study_date' => __('case_study_create.errors.same_month', ['month' => 'ديسمبر 2026'])]);
    expect(CaseStudy::query()->count())->toBe(1);

    $enter('2026-11-30')->assertSessionHasNoErrors();
    $this->travelTo(CarbonImmutable::parse('2027-01-01 10:00:00', BusinessTime::zone()));
    $enter('2027-01-01')->assertSessionHasNoErrors();
    expect(CaseStudy::query()->count())->toBe(3);
});

it('enters a person again in the month when the earlier study does not count in it', function (Closure $earlier) {
    $this->travelTo(CarbonImmutable::parse('2026-12-20 10:00:00', BusinessTime::zone()));
    $person = Person::factory()->create();
    $earlier($person);

    $this->actingAs(saver())
        ->post(route('case-studies.store'), Form::body($person->id, ['full_name' => $person->full_name]))
        ->assertSessionHasNoErrors();
})->with([
    'rejected' => [fn (Person $person) => CaseStudy::factory()->rejected()->create(['person_id' => $person->id])],
    'deleted' => [fn (Person $person) => CaseStudy::factory()->create(['person_id' => $person->id])->delete()],
    'paid in another month' => [fn (Person $person) => CaseStudy::factory()->disbursed()->create(['person_id' => $person->id, 'disbursed_at' => '2026-11-10 09:00:00'])],
]);

it('refuses with 422 a change to a field that already has a value', function () {
    $person = Person::factory()->create(['gender' => Gender::Male, 'marital_status' => 'married']);

    $this->actingAs(saver())->post(route('case-studies.store'), Form::body($person->id, ['gender' => 'female']))
        ->assertSessionHasErrors('person.gender');

    expect(CaseStudy::query()->count())->toBe(0)->and($person->fresh()->gender)->toBe(Gender::Male);
});

it('accepts the same value for a locked field', function () {
    $person = Person::factory()->create(['gender' => Gender::Male, 'marital_status' => 'married']);

    $this->actingAs(saver())->post(route('case-studies.store'), Form::body($person->id, ['full_name' => $person->full_name]))
        ->assertSessionHasNoErrors();

    expect(CaseStudy::query()->count())->toBe(1);
});

it('refuses the update button without persons.update with 403 and changes nothing', function () {
    $person = Person::factory()->create(['gender' => Gender::Male]);

    $this->actingAs(saver())->post(route('case-studies.store-with-update'), Form::body($person->id, ['gender' => 'female']))
        ->assertForbidden();

    expect(CaseStudy::query()->count())->toBe(0)->and($person->fresh()->gender)->toBe(Gender::Male);
});

it('updates every field of the person with persons.update', function () {
    $person = Person::factory()->create(['gender' => Gender::Male, 'marital_status' => 'married']);

    $this->actingAs(saver(['persons.update']))
        ->post(route('case-studies.store-with-update'), Form::body($person->id, ['gender' => 'female', 'full_name' => $person->full_name]))
        ->assertSessionHasNoErrors();

    $study = CaseStudy::query()->firstOrFail();
    expect($person->fresh()->gender)->toBe(Gender::Female)->and($study->person_snapshot['gender'])->toBe('female');
});

it('requires an existing person for the update button', function () {
    $this->actingAs(saver(['persons.update']))->post(route('case-studies.store-with-update'), Form::body(null))
        ->assertSessionHasErrors('person_id');
});

it('adds a manual person with the study and needs persons.create', function () {
    $id = FakeNationalId::withChecksum();
    $body = Form::body(null, ['national_id' => $id]);

    $this->actingAs(saver())->post(route('case-studies.store'), $body)->assertForbidden();

    $this->actingAs(saver(['persons.create']))->post(route('case-studies.store'), $body)->assertSessionHasNoErrors();

    $person = Person::query()->where('national_id', $id)->firstOrFail();
    expect($person->source)->toBe(PersonSource::Social)
        ->and(CaseStudy::query()->firstOrFail()->person_id)->toBe($person->id);
});

it('allows a manual person with an id that is not sound and keeps it as typed', function () {
    $id = FakeNationalId::withChecksum(false);

    $this->actingAs(saver(['persons.create']))->post(route('case-studies.store'), Form::body(null, ['national_id' => $id]))
        ->assertSessionHasNoErrors();

    $person = Person::query()->where('national_id_raw', $id)->firstOrFail();
    expect($person->id_status)->toBe(IdStatus::InvalidChecksum)
        ->and($person->national_id)->toBeNull()
        ->and(CaseStudy::query()->firstOrFail()->person_snapshot['national_id'])->toBe($id);
});

it('audits the raw id and its status in the single created entry of a manual person', function () {
    $id = FakeNationalId::withChecksum(false);

    $this->actingAs(saver(['persons.create']))->post(route('case-studies.store'), Form::body(null, ['national_id' => $id]))
        ->assertSessionHasNoErrors();

    $person = Person::query()->where('national_id_raw', $id)->firstOrFail();
    $entries = Activity::query()->where('log_name', 'person')->where('subject_id', $person->id)->get();
    expect($entries)->toHaveCount(1)
        ->and($entries->first()->event)->toBe('created')
        ->and($entries->first()->attribute_changes['attributes'])->toMatchArray([
            'national_id_raw' => $id,
            'id_status' => IdStatus::InvalidChecksum->value,
            'updated_by' => auth()->id(),
        ]);
});

it('allows a manual person without an id', function () {
    $this->actingAs(saver(['persons.create']))->post(route('case-studies.store'), Form::body(null))->assertSessionHasNoErrors();

    expect(Person::query()->firstOrFail()->id_status)->toBe(IdStatus::Missing);
});

it('refuses a manual person whose id belongs to someone else', function () {
    $holder = Person::factory()->create();

    $this->actingAs(saver(['persons.create']))->post(route('case-studies.store'), Form::body(null, ['national_id' => $holder->national_id]))
        ->assertSessionHasErrors('person.national_id');

    expect(CaseStudy::query()->count())->toBe(0);
});

it('refuses a manual person whose id belongs to a deleted person', function () {
    $holder = Person::factory()->create();
    $holder->delete();

    $this->actingAs(saver(['persons.create']))->post(route('case-studies.store'), Form::body(null, ['national_id' => $holder->national_id]))
        ->assertSessionHasErrors('person.national_id');

    expect(CaseStudy::query()->count())->toBe(0);
});

it('refreshes the dashboard stats after a study is created', function () {
    Queue::fake();
    $person = Person::factory()->create();

    $this->actingAs(saver())->post(route('case-studies.store'), Form::body($person->id, ['full_name' => $person->full_name]))->assertRedirect();

    Queue::assertPushed(RefreshDashboardStatsJob::class, 1);
});

it('refuses a person who was deleted', function () {
    $person = Person::factory()->create();
    $person->delete();

    $this->actingAs(saver())->post(route('case-studies.store'), Form::body($person->id))->assertSessionHasErrors('person_id');
});

it('answers 422 for every missing required field', function () {
    $person = Person::factory()->create();

    $this->actingAs(saver())->postJson(route('case-studies.store'), ['person_id' => $person->id, 'person' => ['full_name' => $person->full_name]])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['person.gender', 'person.marital_status', 'family_size', 'housing_type', 'case_description']);
});

it('accepts a family size from 1 to 99 only', function (int $size, bool $ok) {
    $person = Person::factory()->create();
    $response = $this->actingAs(saver())->postJson(
        route('case-studies.store'),
        Form::body($person->id, ['full_name' => $person->full_name], ['family_size' => $size]),
    );

    $ok ? $response->assertRedirect() : $response->assertJsonValidationErrors('family_size');
})->with([[0, false], [100, false], [1, true], [99, true]]);

it('requires the rent and its currency together and only for a rented home', function () {
    $person = Person::factory()->create();
    $user = saver();
    $post = fn (array $study) => $this->actingAs($user)->postJson(
        route('case-studies.store'),
        Form::body($person->id, ['full_name' => $person->full_name], $study),
    );

    $post(['housing_type' => 'rented'])->assertJsonValidationErrors(['rent_amount', 'rent_currency']);
    $post(['housing_type' => 'rented', 'rent_amount' => '300'])->assertJsonValidationErrors('rent_currency');
    $post(['housing_type' => 'owned', 'rent_amount' => '300', 'rent_currency' => 'USD'])->assertJsonValidationErrors(['rent_amount', 'rent_currency']);
    $post(['housing_type' => 'rented', 'rent_amount' => '300', 'rent_currency' => 'ILS'])->assertRedirect();
    $post(['housing_type' => 'bogus'])->assertJsonValidationErrors('housing_type');
});

it('accepts Arabic-Indic digits in the numbers', function () {
    $person = Person::factory()->create();

    $this->actingAs(saver())->post(
        route('case-studies.store'),
        Form::body($person->id, ['full_name' => $person->full_name], ['family_size' => '٥', 'housing_type' => 'rented', 'rent_amount' => '١٢٠٫٥', 'rent_currency' => 'ILS']),
    )->assertSessionHasNoErrors();

    $study = CaseStudy::query()->firstOrFail();
    expect($study->family_size)->toBe(5)->and($study->rent_amount)->toBe('120.50');
});

it('stores a script in the description as plain text', function () {
    $person = Person::factory()->create();
    $text = '<script>alert(1)</script>';

    $this->actingAs(saver())->post(
        route('case-studies.store'),
        Form::body($person->id, ['full_name' => $person->full_name], ['case_description' => $text]),
    );

    expect(CaseStudy::query()->firstOrFail()->case_description)->toBe($text);
});

it('undoes the person update, the study, the audit entry and the number when a later step fails', function () {
    $person = Person::factory()->create(['gender' => null, 'marital_status' => null]);
    $failing = Mockery::mock(EloquentCaseStudyRepository::class)->makePartial();
    $failing->shouldReceive('insert')->once()->andThrow(new RuntimeException('forced'));
    app()->instance(CaseStudyRepository::class, $failing);
    $version = DataVersion::current();

    $this->actingAs(saver())->withoutExceptionHandling();
    expect(fn () => $this->post(route('case-studies.store'), Form::body($person->id, ['full_name' => $person->full_name])))
        ->toThrow(RuntimeException::class);

    expect($person->fresh()->gender)->toBeNull()
        ->and(CaseStudy::query()->count())->toBe(0)
        ->and(Activity::query()->whereIn('log_name', ['person', 'case_study'])->count())->toBe(0)
        ->and(DB::table('document_sequences')->count())->toBe(0)
        ->and(DataVersion::current())->toBe($version);
});

it('shows the study page from its snapshot with no-store, and 404 once deleted', function () {
    $person = Person::factory()->create();
    $user = saver();
    $this->actingAs($user)->post(route('case-studies.store'), Form::body($person->id, ['full_name' => $person->full_name]));
    $study = CaseStudy::query()->firstOrFail();

    $this->actingAs($user)->get(route('case-studies.show', $study->id))
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertInertia(fn ($page) => $page->component('case-studies/show')
            ->where('study.number', '1/'.$study->outgoing_year)
            ->where('study.person.full_name', $person->full_name)
            ->where('can_print', false)
            ->where('study.amount', null)
            ->where('study.currency_label', null));

    $study->delete();
    $this->actingAs($user)->get(route('case-studies.show', $study->id))->assertNotFound();
});

it('refuses the study page without case_studies.view', function () {
    $study = CaseStudy::factory()->create();

    $this->actingAs(Form::user(['case_studies.create']))->get(route('case-studies.show', $study->id))->assertForbidden();
});

it('does not copy the letter parties into the study, so the letter follows the settings', function () {
    $person = Person::factory()->create();
    $this->actingAs(saver())->post(route('case-studies.store'), Form::body($person->id, ['full_name' => $person->full_name]));

    expect(Schema::hasColumns('case_studies', ['recipient_name', 'recipient_title', 'signatory_name']))->toBeFalse()
        ->and(CaseStudy::query()->count())->toBe(1);
});
