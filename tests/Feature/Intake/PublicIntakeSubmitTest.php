<?php

use App\Enums\IntakeTicketStatus;
use App\Exceptions\IntakeSubmissionRefused;
use App\Models\Governorate;
use App\Models\IntakeTicket;
use App\Models\MemberRequest;
use App\Repositories\Contracts\MemberRequestRepository;
use App\Services\Audit\AuditLogger;
use App\Services\CaseStudies\CaseStudyFieldRules;
use App\Services\Intake\MemberRequestData;
use App\Services\Intake\MemberRequestService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\FakeViteManifest;
use Tests\Support\IntakeTestKit;
use Tests\Support\PublicIntakeKit as Kit;

uses(RefreshDatabase::class);

beforeEach(function () {
    FakeViteManifest::install();
    ['governorate' => $this->governorate, 'person' => $this->person, 'ticket' => $this->ticket] = Kit::make();
    $this->submit = fn (array $body = []) => $this->withSession(Kit::verified($this->ticket, $this->person))
        ->post(Kit::url('request'), Kit::form($body));
});

afterEach(fn () => FakeViteManifest::remove());

it('saves the request and ends with a used ticket that holds no number', function () {
    ($this->submit)()->assertRedirect(Kit::url('done'));

    $request = MemberRequest::query()->sole();
    $ticket = $this->ticket->fresh();

    expect($request)->person_id->toBe($this->person->id)->governorate_id->toBe($this->governorate->id)
        ->active_person_id->toBe($this->person->id)->ticket_id->toBe($this->ticket->id)->full_name->toBe('اسم تجريبي للطلب')
        ->and($ticket->status)->toBe(IntakeTicketStatus::Used)
        ->and($ticket->active_code_hmac)->toBeNull()
        ->and($ticket->used_at)->not->toBeNull()
        ->and($ticket->used_person_id)->toBe($this->person->id)
        ->and($ticket->used_request_id)->toBe($request->id);
});

it('stores the typed name and leaves the registry person untouched', function () {
    $before = $this->person->fresh()->toArray();

    ($this->submit)(['full_name' => 'اسم آخر مكتوب'])->assertRedirect(Kit::url('done'));

    expect($this->person->fresh()->toArray())->toBe($before)->and(MemberRequest::query()->value('full_name'))->toBe('اسم آخر مكتوب');
});

it('writes one audit entry for the request and one for the ticket, with internal ids only', function () {
    ($this->submit)();

    $json = Activity::query()->get()->toJson();
    expect(Activity::query()->where('subject_type', MemberRequest::class)->count())->toBe(1)
        ->and($json)->not->toContain($this->person->national_id)->not->toContain(Kit::CODE)->not->toContain($this->person->full_name);
});

it('validates the same field rules as the staff form', function () {
    ($this->submit)(['full_name' => '', 'family_size' => 'abc', 'gender' => 'nope'])
        ->assertSessionHasErrors(['full_name', 'family_size', 'gender']);

    expect(MemberRequest::query()->count())->toBe(0)->and($this->ticket->fresh()->status)->toBe(IntakeTicketStatus::Active);
});

describe('refusals', function () {
    it('sends a visitor without a verified state back to the start', function () {
        $this->post(Kit::url('request'), Kit::form())->assertRedirect(Kit::url('/'))->assertSessionHasErrors(['verification' => Kit::FAILED]);

        expect(MemberRequest::query()->count())->toBe(0);
    });

    it('treats an expired verified state as none', function () {
        $state = Kit::verified($this->ticket, $this->person);
        $state['intake.verified']['expires_at'] = now()->subMinute()->getTimestamp();

        $this->withSession($state)->post(Kit::url('request'), Kit::form())->assertSessionHasErrors('verification');
        expect(MemberRequest::query()->count())->toBe(0);
    });

    it('refuses a ticket revoked, expired or used after the check, with the uniform message, and spends nothing', function (string $case) {
        match ($case) {
            'revoked' => $this->ticket->forceFill(['status' => IntakeTicketStatus::Revoked, 'active_code_hmac' => null])->save(),
            'expired' => $this->ticket->forceFill(['expires_at' => now()->subMinute()])->save(),
            'used' => $this->ticket->forceFill(['status' => IntakeTicketStatus::Used, 'active_code_hmac' => null])->save(),
        };
        $before = $this->ticket->fresh();

        ($this->submit)()->assertRedirect(Kit::url('/'))->assertSessionHasErrors(['verification' => Kit::FAILED]);

        expect(MemberRequest::query()->count())->toBe(0)
            ->and($this->ticket->fresh()->status)->toBe($before->status)
            ->and($this->ticket->fresh()->used_request_id)->toBeNull();
    })->with(['revoked', 'expired', 'used']);

    it('rechecks the ticket on a locked row inside the transaction, whatever the session says', function () {
        $service = app(MemberRequestService::class);
        $data = new MemberRequestData([...array_fill_keys([...MemberRequestData::PERSON_FIELDS, ...array_keys(CaseStudyFieldRules::studyRules())], null), ...Kit::form()]);
        $this->ticket->forceFill(['status' => IntakeTicketStatus::Revoked, 'active_code_hmac' => null])->save();
        DB::enableQueryLog();

        expect(fn () => $service->submit($this->ticket->id, $this->person->id, $data))->toThrow(IntakeSubmissionRefused::class);

        $locked = collect(DB::getQueryLog())->contains(fn (array $q) => str_contains($q['query'], 'intake_tickets') && str_contains($q['query'], 'for update'));
        expect($locked)->toBeTrue()->and(MemberRequest::query()->count())->toBe(0);
    });

    it('says the intake is closed when it was switched off after the check', function () {
        $this->governorate->forceFill(['intake_open' => false])->save();

        ($this->submit)()->assertSessionHasErrors(['verification' => Kit::CLOSED]);
        expect(MemberRequest::query()->count())->toBe(0)->and($this->ticket->fresh()->status)->toBe(IntakeTicketStatus::Active);
    });

    it('refuses a person who moved to another governorate after the check', function () {
        $this->person->forceFill(['governorate_id' => Governorate::factory()->create()->id])->save();

        ($this->submit)()->assertSessionHasErrors(['verification' => Kit::FAILED]);
        expect(MemberRequest::query()->count())->toBe(0);
    });

    it('forgets the verified state after a refusal', function () {
        $this->governorate->forceFill(['intake_open' => false])->save();
        ($this->submit)();

        expect(session('intake.verified'))->toBeNull();
    });
});

describe('one request per id', function () {
    it('refuses a second request of the same person with another ticket', function () {
        ($this->submit)()->assertRedirect(Kit::url('done'));
        $second = IntakeTestKit::ticket($this->governorate, [], '13579000');

        $this->withSession(Kit::verified($second, $this->person))->post(Kit::url('request'), Kit::form())
            ->assertSessionHasErrors(['verification' => Kit::FAILED]);

        expect(MemberRequest::query()->count())->toBe(1)->and($second->fresh()->status)->toBe(IntakeTicketStatus::Active);
    });

    it('is enforced by the database when two submits race past the check', function () {
        MemberRequest::factory()->create([
            'person_id' => $this->person->id, 'governorate_id' => $this->governorate->id,
        ]);

        expect(fn () => MemberRequest::factory()->create(['person_id' => $this->person->id, 'governorate_id' => $this->governorate->id]))
            ->toThrow(UniqueConstraintViolationException::class);
    });

    it('answers the uniform message when the unique key stops the second insert', function () {
        $race = Mockery::mock(MemberRequestRepository::class);
        $race->shouldReceive('existsActiveForPerson')->andReturn(false);
        $race->shouldReceive('create')->andThrow(new UniqueConstraintViolationException('mysql', 'insert', [], new Exception));
        $this->app->instance(MemberRequestRepository::class, $race);

        ($this->submit)()->assertSessionHasErrors(['verification' => Kit::FAILED]);
        expect($this->ticket->fresh()->status)->toBe(IntakeTicketStatus::Active);
    });

    it('allows a new request once the old one no longer counts (the override seam)', function () {
        $old = MemberRequest::factory()->create(['person_id' => $this->person->id, 'governorate_id' => $this->governorate->id]);
        $old->forceFill(['active_person_id' => null])->save();

        ($this->submit)()->assertRedirect(Kit::url('done'));

        expect(MemberRequest::query()->where('person_id', $this->person->id)->count())->toBe(2);
    });
});

it('rolls everything back when a step of the transaction fails', function () {
    $this->mock(AuditLogger::class, fn ($mock) => $mock->shouldReceive('event')->andThrow(new RuntimeException('forced')));
    $this->withoutExceptionHandling();

    expect(fn () => ($this->submit)())->toThrow(RuntimeException::class, 'forced');

    $ticket = $this->ticket->fresh();
    expect(MemberRequest::query()->count())->toBe(0)
        ->and($ticket->status)->toBe(IntakeTicketStatus::Active)
        ->and($ticket->active_code_hmac)->not->toBeNull()
        ->and($ticket->used_at)->toBeNull()
        ->and($ticket->used_request_id)->toBeNull();
});

describe('cleaning what a visitor types', function () {
    it('strips bidi overrides and isolates and control characters, and keeps joiners and direction marks', function () {
        ($this->submit)([
            'full_name' => "اسم\u{202E}\u{2066} تجريبي\u{2069}\u{202A}\x07\u{200C}\u{200E}للطلب",
            'address' => "شارع\u{202B}\u{202D}\u{2067}\u{2068}\x00 الأول\x1F\n\u{200D}\u{200F}ا",
        ])->assertRedirect(Kit::url('done'));

        $request = MemberRequest::query()->sole();

        expect($request->full_name)->toBe("اسم تجريبي\u{200C}\u{200E}للطلب")
            ->and($request->address)->toBe("شارع الأول\u{200D}\u{200F}ا");
    });

    it('keeps the line breaks of the case description only', function () {
        ($this->submit)([
            'case_description' => "السطر الأول\r\nالسطر الثاني\x07\n\u{202E}الثالث\x0B",
            'housing_condition' => "سطر\nثانٍ",
        ])->assertRedirect(Kit::url('done'));

        $request = MemberRequest::query()->sole();

        expect($request->case_description)->toBe("السطر الأول\nالسطر الثاني\nالثالث")
            ->and($request->housing_condition)->toBe('سطرثانٍ');
    });

    it('accepts digits, plus, space and dash in the phone and turns Arabic-Indic digits into Western ones', function () {
        ($this->submit)(['phone_primary' => '+٩٧٠ 59-123 4567'])->assertRedirect(Kit::url('done'));

        expect(MemberRequest::query()->value('phone_primary'))->toBe('+970 59-123 4567');
    });

    it('refuses a phone with letters or other signs', function (string $phone) {
        ($this->submit)(['phone_primary' => $phone])->assertSessionHasErrors('phone_primary');

        expect(MemberRequest::query()->count())->toBe(0);
    })->with(['letters' => '0599abc123', 'a bracket' => '(059) 123', 'a slash' => '059/123456', 'a script' => '<b>059</b>']);
});
