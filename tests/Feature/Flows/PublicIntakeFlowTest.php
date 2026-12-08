<?php

use App\Enums\IntakeTicketStatus;
use App\Models\MemberRequest;
use App\Models\Person;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\FakeViteManifest;
use Tests\Support\IntakeTestKit;
use Tests\Support\PublicIntakeKit as Kit;

uses(RefreshDatabase::class);

beforeEach(fn () => FakeViteManifest::install());

afterEach(fn () => FakeViteManifest::remove());

// The path of one member: start page, check, prefilled form, save, thank-you page. The member's browser carries the
// session between the steps; the test hands the state over the way the cookie does.
it('takes a member from the ticket to a saved request and a used ticket', function () {
    ['governorate' => $governorate, 'person' => $person, 'ticket' => $ticket] = Kit::make();

    $this->get(Kit::url('/'))->assertOk()->assertInertia(fn ($page) => $page->component('intake/start'));

    $this->post(Kit::url('verify'), ['code' => Kit::CODE, 'national_id' => $person->national_id])
        ->assertRedirect(Kit::url('request'));
    $verified = ['intake.verified' => session('intake.verified')];
    expect($verified['intake.verified'])->not->toBeNull();

    $this->withSession($verified)->get(Kit::url('request'))->assertOk()
        ->assertInertia(fn ($page) => $page->component('intake/form')->has('options.genders')
            ->where('prefill.full_name', $person->full_name)->missing('person'));
    expect($ticket->fresh()->verified_person_id)->toBe($person->id);

    $this->withSession($verified)->post(Kit::url('request'), Kit::form(['full_name' => 'اسم يكتبه العضو']))
        ->assertRedirect(Kit::url('done'));
    $done = ['intake.done' => true];

    $this->withSession($done)->get(Kit::url('done'))->assertOk()->assertInertia(fn ($page) => $page->component('intake/done'));

    $request = MemberRequest::query()->sole();
    $ticket->refresh();
    expect($request->person_id)->toBe($person->id)->and($request->governorate_id)->toBe($governorate->id)
        ->and($ticket->status)->toBe(IntakeTicketStatus::Used)->and($ticket->active_code_hmac)->toBeNull()
        ->and($ticket->used_request_id)->toBe($request->id);

    $this->post(Kit::url('verify'), ['code' => Kit::CODE, 'national_id' => $person->national_id])
        ->assertSessionHasErrors(['verification' => Kit::FAILED]);
});

it('locks a ticket on its first id: a second member of the same governorate cannot open it', function () {
    ['governorate' => $governorate, 'person' => $person] = Kit::make();
    $second = Person::factory()->create(['governorate_id' => $governorate->id]);

    $this->post(Kit::url('verify'), ['code' => Kit::CODE, 'national_id' => $person->national_id])->assertRedirect(Kit::url('request'));
    $this->flushSession();

    $this->post(Kit::url('verify'), ['code' => Kit::CODE, 'national_id' => $second->national_id])
        ->assertSessionHasErrors(['verification' => Kit::FAILED]);
    $this->get(Kit::url('request'))->assertRedirect();
});

it('keeps a member out of the form once the ticket is spent, even with the old session', function () {
    ['person' => $person, 'ticket' => $ticket] = Kit::make();
    $state = Kit::verified($ticket, $person);

    $this->withSession($state)->post(Kit::url('request'), Kit::form())->assertRedirect(Kit::url('done'));
    $this->withSession($state)->post(Kit::url('request'), Kit::form())->assertSessionHasErrors(['verification' => Kit::FAILED]);

    expect(MemberRequest::query()->count())->toBe(1);
});

it('does not let junk numbers lock a member out, and still opens a ticket issued with 8 digits', function () {
    ['person' => $person] = Kit::make();

    // Someone who knows the member's id tries random numbers: they count against the sender, not against the id.
    foreach (range(1, 8) as $n) {
        $this->post(Kit::url('verify'), ['code' => '9999990'.$n, 'national_id' => $person->national_id])
            ->assertSessionHasErrors(['verification' => Kit::FAILED]);
    }

    // The member with the real ticket (8 digits, issued before numbers grew to 10) is not locked out, from another address.
    expect(config('intake.code_digits'))->toBe(10);
    $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.77'])
        ->post(Kit::url('verify'), ['code' => Kit::CODE, 'national_id' => $person->national_id])
        ->assertRedirect(Kit::url('request'));
});

it('keeps a rejected member out of the link for good, with any new ticket', function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    ['governorate' => $governorate, 'person' => $person, 'ticket' => $ticket] = Kit::make();
    $this->withSession(Kit::verified($ticket, $person))->post(Kit::url('request'), Kit::form())->assertRedirect(Kit::url('done'));

    $account = User::factory()->governorateAccount($governorate)->create()->assignRole('governorate_staff');
    $request = MemberRequest::query()->sole();
    $this->actingAs($account)->post(route('governorate.member-requests.reject', $request), ['reason' => 'بيانات ناقصة'])
        ->assertSessionHasNoErrors();
    expect($request->fresh()->active_person_id)->toBe($person->id);
    auth()->logout();

    IntakeTestKit::ticket($governorate, [], '13579000');
    $this->post(Kit::url('verify'), ['code' => '13579000', 'national_id' => $person->national_id])
        ->assertSessionHasErrors(['verification' => Kit::FAILED]);
    expect(MemberRequest::query()->count())->toBe(1);
});
