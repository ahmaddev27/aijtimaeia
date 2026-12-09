<?php

use App\Models\ExternalCase;
use App\Models\ExternalPerson;
use App\Models\Governorate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\ExternalCaseHelpers as Ext;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->alpha = Governorate::factory()->create();
    $this->north = Governorate::factory()->create();
    $this->everything = Ext::user(['external_cases.view', 'external_cases.create', 'external_cases.all_governorates']);
});

it('refuses to move an external person who has a request to another governorate', function () {
    $person = ExternalPerson::factory()->create(['governorate_id' => $this->alpha->id, 'full_name' => 'اسم قديم']);
    ExternalCase::factory()->create(['external_person_id' => $person->id, 'governorate_id' => $this->alpha->id]);
    $payload = Ext::payload($this->north, ['national_id' => $person->national_id]);

    $this->actingAs($this->everything)->post(route('external-cases.store'), $payload)
        ->assertSessionHasErrors(['person.governorate_id' => 'لا يمكن تغيير محافظة شخص لديه طلبات سابقة.']);

    expect($person->fresh())->governorate_id->toBe($this->alpha->id)->full_name->toBe('اسم قديم')
        ->and(ExternalCase::query()->count())->toBe(1);
});

it('lets the same governorate update the person as before', function () {
    $person = ExternalPerson::factory()->create(['governorate_id' => $this->alpha->id]);
    ExternalCase::factory()->create(['external_person_id' => $person->id, 'governorate_id' => $this->alpha->id]);

    $this->actingAs($this->everything)->post(route('external-cases.store'), Ext::payload($this->alpha, ['national_id' => $person->national_id]))->assertRedirect();

    expect(ExternalCase::query()->where('external_person_id', $person->id)->count())->toBe(2);
});

it('lets a person with no request left change governorate', function () {
    $person = ExternalPerson::factory()->create(['governorate_id' => $this->alpha->id]);
    ExternalCase::factory()->create(['external_person_id' => $person->id, 'governorate_id' => $this->alpha->id])->delete();

    $this->actingAs($this->everything)->post(route('external-cases.store'), Ext::payload($this->north, ['national_id' => $person->national_id]))->assertRedirect();

    expect($person->fresh()->governorate_id)->toBe($this->north->id);
});
