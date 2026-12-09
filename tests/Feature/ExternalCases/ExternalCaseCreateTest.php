<?php

use App\Enums\ExternalCaseStatus;
use App\Models\ExternalCase;
use App\Models\ExternalPerson;
use App\Models\Governorate;
use App\Models\Person;
use App\Services\OutgoingNumberService;
use App\Services\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\ExternalCaseHelpers as Ext;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->alpha = Governorate::factory()->create();
    $this->north = Governorate::factory()->create();
});

it('creates the person and a pending request with a number from the external series', function () {
    $user = Ext::clerk($this->alpha);
    $payload = Ext::payload($this->alpha);

    $response = $this->actingAs($user)->post(route('external-cases.store'), $payload);

    $case = ExternalCase::query()->firstOrFail();
    $response->assertRedirect(route('external-cases.show', $case->id));
    expect($case->status)->toBe(ExternalCaseStatus::PendingGovernorate)
        ->and($case->governorate_id)->toBe($this->alpha->id)
        ->and($case->outgoing_number)->toBe(1)
        ->and($case->signatory_name)->toBe(app(SettingsService::class)->letter()->signatoryName)
        ->and($case->created_by)->toBe($user->id)
        ->and($case->person_snapshot['national_id'])->toBe($payload['national_id'])
        ->and($case->person_snapshot['full_name'])->toBe('اسم تجريبي للشخص')
        ->and(ExternalPerson::query()->count())->toBe(1);
});

it('takes the number from its own series and leaves the case-study series alone', function () {
    $this->actingAs(Ext::clerk($this->alpha))->post(route('external-cases.store'), Ext::payload($this->alpha));
    $this->actingAs(Ext::clerk($this->alpha))->post(route('external-cases.store'), Ext::payload($this->alpha));

    $series = DB::table('document_sequences')->where('year', now(config('app.business_timezone'))->year)->pluck('last_number', 'name');

    expect($series[OutgoingNumberService::EXTERNAL_CASE_SEQUENCE])->toBe(2)
        ->and($series->has(OutgoingNumberService::SEQUENCE))->toBeFalse()
        ->and(ExternalCase::query()->orderBy('id')->pluck('outgoing_number')->all())->toBe([1, 2]);
});

it('reuses the external person of a known national id and updates their data', function () {
    $person = ExternalPerson::factory()->create(['governorate_id' => $this->alpha->id, 'full_name' => 'اسم قديم']);
    $payload = Ext::payload($this->alpha, ['national_id' => $person->national_id]);

    $this->actingAs(Ext::clerk($this->alpha))->post(route('external-cases.store'), $payload)->assertRedirect();

    expect(ExternalPerson::query()->count())->toBe(1)
        ->and($person->fresh()->full_name)->toBe('اسم تجريبي للشخص')
        ->and(ExternalCase::query()->where('external_person_id', $person->id)->count())->toBe(1);
});

it('restores a deleted external person instead of inserting a duplicate', function () {
    $person = ExternalPerson::factory()->create(['governorate_id' => $this->alpha->id]);
    $person->delete();

    $this->actingAs(Ext::clerk($this->alpha))
        ->post(route('external-cases.store'), Ext::payload($this->alpha, ['national_id' => $person->national_id]))
        ->assertRedirect();

    expect(ExternalPerson::query()->count())->toBe(1)->and($person->fresh()->trashed())->toBeFalse();
});

it('refuses an id that belongs to the structure, without saving anything', function () {
    $member = Person::factory()->create();

    $this->actingAs(Ext::clerk($this->alpha))
        ->post(route('external-cases.store'), Ext::payload($this->alpha, ['national_id' => $member->national_id]))
        ->assertSessionHasErrors('national_id');

    expect(ExternalPerson::query()->count())->toBe(0)->and(ExternalCase::query()->count())->toBe(0);
});

it('refuses the id of a deleted structure member too', function () {
    $member = Person::factory()->create();
    $member->delete();

    $this->actingAs(Ext::clerk($this->alpha))
        ->post(route('external-cases.store'), Ext::payload($this->alpha, ['national_id' => $member->national_id]))
        ->assertSessionHasErrors('national_id');
});

it('refuses a scoped user who names another governorate', function () {
    $this->actingAs(Ext::clerk($this->alpha))
        ->post(route('external-cases.store'), Ext::payload($this->north))
        ->assertSessionHasErrors('person.governorate_id');

    expect(ExternalCase::query()->count())->toBe(0)->and(ExternalPerson::query()->count())->toBe(0);
});

it('forces a scoped user to their own governorate when none is sent', function () {
    $payload = Ext::payload($this->alpha);
    unset($payload['person']['governorate_id']);

    $this->actingAs(Ext::clerk($this->alpha))->post(route('external-cases.store'), $payload)->assertRedirect();

    expect(ExternalCase::query()->firstOrFail()->governorate_id)->toBe($this->alpha->id);
});

it('refuses a scoped user an id whose person belongs to another governorate', function () {
    $person = ExternalPerson::factory()->create(['governorate_id' => $this->north->id]);

    $this->actingAs(Ext::clerk($this->alpha))
        ->post(route('external-cases.store'), Ext::payload($this->alpha, ['national_id' => $person->national_id]))
        ->assertSessionHasErrors('national_id');

    expect(ExternalCase::query()->count())->toBe(0)->and($person->fresh()->governorate_id)->toBe($this->north->id);
});

it('lets a holder of all_governorates choose the governorate', function () {
    $user = Ext::user(['external_cases.view', 'external_cases.create', 'external_cases.all_governorates']);

    $this->actingAs($user)->post(route('external-cases.store'), Ext::payload($this->north))->assertRedirect();

    expect(ExternalCase::query()->firstOrFail()->governorate_id)->toBe($this->north->id);
});

it('refuses a user with no governorate and no all_governorates', function () {
    $this->actingAs(Ext::clerk(null))->post(route('external-cases.store'), Ext::payload($this->alpha))->assertForbidden();
});

it('refuses an unusable national id', function () {
    $this->actingAs(Ext::clerk($this->alpha))
        ->post(route('external-cases.store'), Ext::payload($this->alpha, ['national_id' => '12ab']))
        ->assertSessionHasErrors('national_id');
});

it('requires the rent fields for a rented house only', function () {
    $this->actingAs(Ext::clerk($this->alpha))
        ->post(route('external-cases.store'), Ext::payload($this->alpha, ['housing_type' => 'rented']))
        ->assertSessionHasErrors(['rent_amount', 'rent_currency']);
});

it('writes audit rows for the person and the request', function () {
    $user = Ext::clerk($this->alpha);

    $this->actingAs($user)->post(route('external-cases.store'), Ext::payload($this->alpha))->assertRedirect();

    $rows = Activity::query()->where('log_name', 'external_case')->orderBy('id')->get();
    expect($rows->pluck('event')->all())->toBe(['created', 'created'])
        ->and($rows->pluck('subject_type')->all())->toBe([ExternalPerson::class, ExternalCase::class])
        ->and($rows->pluck('causer_id')->unique()->all())->toBe([$user->id]);
});

it('opens the entry form for a clerk', function () {
    $this->actingAs(Ext::clerk($this->alpha))->get(route('external-cases.create'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('external-cases/create')->where('governorate.all', false)->where('governorate.own_id', $this->alpha->id));
});
