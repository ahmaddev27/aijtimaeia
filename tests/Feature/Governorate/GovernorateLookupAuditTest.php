<?php

use App\Enums\AuditEvent;
use App\Enums\AuditLogName;
use App\Enums\MemberRequestStatus;
use App\Models\Governorate;
use App\Models\MemberRequest;
use App\Models\Person;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\GovernorateTestKit as Kit;
use Tests\Support\IntakeTestKit;

uses(RefreshDatabase::class);

// A hit of the portal lookup shows registry data, so it is audited like a staff person view (#317): internal ids only.
beforeEach(fn () => IntakeTestKit::useKey());

function lookupViews(): int
{
    return Activity::query()->where('log_name', AuditLogName::PersonView->value)->count();
}

it('writes one person-view entry with the account and the person for a hit', function () {
    $account = Kit::account();
    $person = Person::factory()->create(['governorate_id' => $account->governorate_id]);

    $this->actingAs($account)->postJson(route('governorate.cases.lookup'), ['national_id' => $person->national_id])->assertOk();

    $entry = Activity::query()->where('log_name', AuditLogName::PersonView->value)->sole();
    expect($entry->event)->toBe(AuditEvent::Viewed->value)
        ->and($entry->subject_type)->toBe(Person::class)
        ->and($entry->subject_id)->toBe($person->id)
        ->and($entry->causer_type)->toBe(User::class)
        ->and($entry->causer_id)->toBe($account->id)
        ->and(json_encode($entry->properties))->not->toContain($person->national_id)->not->toContain((string) $person->full_name);
});

it('writes one entry for the same hit repeated within the window', function () {
    $account = Kit::account();
    $person = Person::factory()->create(['governorate_id' => $account->governorate_id]);

    $this->actingAs($account);
    $this->postJson(route('governorate.cases.lookup'), ['national_id' => $person->national_id])->assertOk();
    $this->postJson(route('governorate.cases.lookup'), ['national_id' => $person->national_id])->assertOk();

    expect(lookupViews())->toBe(1);
});

it('writes nothing for an id outside the registry, another governorate or an id with an open request', function () {
    $account = Kit::account();
    $other = Person::factory()->create(['governorate_id' => Governorate::factory()]);
    $open = Person::factory()->create(['governorate_id' => $account->governorate_id]);
    MemberRequest::factory()->create(['governorate_id' => $account->governorate_id, 'person_id' => $open->id, 'status' => MemberRequestStatus::Pending]);

    $this->actingAs($account);
    $this->postJson(route('governorate.cases.lookup'), ['national_id' => $other->national_id])->assertStatus(422);
    $this->postJson(route('governorate.cases.lookup'), ['national_id' => Person::factory()->make()->national_id])->assertOk();
    $this->postJson(route('governorate.cases.lookup'), ['national_id' => $open->national_id])->assertStatus(422);

    expect(lookupViews())->toBe(0);
});
