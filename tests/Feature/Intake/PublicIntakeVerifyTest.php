<?php

use App\Enums\IntakeTicketStatus;
use App\Models\Governorate;
use App\Models\IntakeTicket;
use App\Models\MemberRequest;
use App\Models\Person;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\FakeNationalId;
use Tests\Support\FakeViteManifest;
use Tests\Support\PublicIntakeKit as Kit;

uses(RefreshDatabase::class);

beforeEach(function () {
    FakeViteManifest::install();
    ['governorate' => $this->governorate, 'person' => $this->person, 'ticket' => $this->ticket] = Kit::make();
    $this->check = fn (?string $code = null, ?string $id = null) => $this->post(Kit::url('verify'), [
        'code' => $code ?? Kit::CODE, 'national_id' => $id ?? $this->person->national_id,
    ]);
});

afterEach(function () {
    FakeViteManifest::remove();
    RateLimiter::clear('intake-verify-ip');
});

it('verifies a ticket and an id of its governorate and opens the form', function () {
    ($this->check)()->assertRedirect(Kit::url('request'))->assertSessionHasNoErrors();

    expect(session('intake.verified'))->toMatchArray(['ticket_id' => $this->ticket->id, 'person_id' => $this->person->id]);
});

it('keeps the typed number and id out of the session', function () {
    ($this->check)();

    expect(json_encode(session()->all()))->not->toContain(Kit::CODE)->not->toContain($this->person->national_id);
});

it('accepts Arabic-Indic digits', function () {
    ($this->check)(strtr(Kit::CODE, '0123456789', '٠١٢٣٤٥٦٧٨٩'), strtr($this->person->national_id, '0123456789', '٠١٢٣٤٥٦٧٨٩'))
        ->assertRedirect(Kit::url('request'));
});

describe('every failing condition gives the same answer', function () {
    it('says the same thing for', function (string $case) {
        $other = Governorate::factory()->create(['intake_open' => true]);
        $id = $this->person->national_id;
        $code = Kit::CODE;

        match ($case) {
            'an unknown number' => $code = '999999',
            'a malformed number' => $code = 'abc',
            'an unknown id' => $id = FakeNationalId::withChecksum(),
            'a malformed id' => $id = '123',
            'an id of another governorate' => $id = Person::factory()->create(['governorate_id' => $other->id])->national_id,
            'an id that already made a request' => MemberRequest::factory()->create(['person_id' => $this->person->id, 'governorate_id' => $this->governorate->id]),
            'a used ticket' => $this->ticket->forceFill(['status' => IntakeTicketStatus::Used, 'active_code_hmac' => null])->save(),
            'a revoked ticket' => $this->ticket->forceFill(['status' => IntakeTicketStatus::Revoked, 'active_code_hmac' => null])->save(),
            'an expired ticket that was not released yet' => $this->ticket->forceFill(['expires_at' => now()->subMinute()])->save(),
            'a deleted person' => $this->person->delete(),
        };

        ($this->check)($code, $id)->assertSessionHasErrors(['verification' => Kit::FAILED]);
        expect(session('intake.verified'))->toBeNull();
    })->with([
        'an unknown number', 'a malformed number', 'an unknown id', 'a malformed id', 'an id of another governorate',
        'an id that already made a request', 'a used ticket', 'a revoked ticket', 'an expired ticket that was not released yet', 'a deleted person',
    ]);
});

it('keeps the time of a failure above the floor whatever failed', function () {
    config(['intake.verify_min_ms' => 120]);

    foreach ([['999999', null], [Kit::CODE, FakeNationalId::withChecksum()], [Kit::CODE, null]] as [$code, $id]) {
        $started = hrtime(true);
        ($this->check)($code, $id);
        expect((hrtime(true) - $started) / 1_000_000)->toBeGreaterThanOrEqual(115);
    }
});

describe('wrong ids on one ticket', function () {
    it('revokes the ticket on the third and frees its number', function () {
        foreach (range(1, 2) as $_) {
            ($this->check)(null, FakeNationalId::withChecksum())->assertSessionHasErrors('verification');
        }
        expect($this->ticket->fresh())->status->toBe(IntakeTicketStatus::Active)->failed_attempts->toBe(2);

        ($this->check)(null, FakeNationalId::withChecksum());

        $ticket = $this->ticket->fresh();
        expect($ticket->status)->toBe(IntakeTicketStatus::Revoked)->and($ticket->active_code_hmac)->toBeNull()
            ->and($ticket->revoked_at)->not->toBeNull();
    });

    it('refuses even the right id once the ticket is revoked', function () {
        foreach (range(1, 3) as $_) {
            ($this->check)(null, FakeNationalId::withChecksum());
        }

        ($this->check)()->assertSessionHasErrors(['verification' => Kit::FAILED]);
    });

    it('does not count an unknown number against any ticket', function () {
        ($this->check)('999999', FakeNationalId::withChecksum());

        expect($this->ticket->fresh()->failed_attempts)->toBe(0);
    });
});

describe('the closed switch', function () {
    it('shows the closed message only after the ticket itself is valid', function () {
        $this->governorate->forceFill(['intake_open' => false])->save();

        ($this->check)()->assertSessionHasErrors(['verification' => Kit::CLOSED]);
        ($this->check)('999999')->assertSessionHasErrors(['verification' => Kit::FAILED]);
        ($this->check)(null, FakeNationalId::withChecksum())->assertSessionHasErrors(['verification' => Kit::CLOSED]);
    });

    it('does not tell a closed governorate from a wrong id with an expired ticket', function () {
        $this->governorate->forceFill(['intake_open' => false])->save();
        $this->ticket->forceFill(['expires_at' => now()->subMinute()])->save();

        ($this->check)()->assertSessionHasErrors(['verification' => Kit::FAILED]);
    });

    it('does not count attempts on a closed governorate', function () {
        $this->governorate->forceFill(['intake_open' => false])->save();

        foreach (range(1, 4) as $_) {
            ($this->check)(null, FakeNationalId::withChecksum());
        }

        expect($this->ticket->fresh()->status)->toBe(IntakeTicketStatus::Active);
    });
});

describe('the limits', function () {
    it('answers 429 once the address used its checks', function () {
        config(['intake.limits.verify_per_ip' => 3, 'intake.limits.verify_global' => 100]);

        foreach (range(1, 3) as $_) {
            ($this->check)('999999')->assertSessionHasErrors('verification');
        }

        ($this->check)('999999')->assertStatus(429)->assertSee(__('intake_public.errors.throttled'));
    });

    it('answers 429 once the whole link used its checks, whoever asks', function () {
        config(['intake.limits.verify_per_ip' => 100, 'intake.limits.verify_global' => 2]);

        foreach (['10.0.0.1', '10.0.0.2'] as $ip) {
            $this->withServerVariables(['REMOTE_ADDR' => $ip])->post(Kit::url('verify'), ['code' => '999999', 'national_id' => '1']);
        }

        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.3'])->post(Kit::url('verify'), ['code' => '999999', 'national_id' => '1'])->assertStatus(429);
    });

    it('holds neither the number nor the id in its keys', function () {
        $request = Request::create(Kit::url('verify'), 'POST', ['code' => Kit::CODE, 'national_id' => $this->person->national_id]);

        foreach (['intake-verify-ip', 'intake-verify-global', 'intake-ip', 'intake-global'] as $name) {
            $limit = RateLimiter::limiter($name)($request);
            expect((string) $limit->key)->not->toContain(Kit::CODE)->not->toContain($this->person->national_id);
        }
    });

    it('writes nothing about the number or id to the log', function () {
        $logged = [];
        Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$logged): void {
            $logged[] = $event->message.json_encode($event->context);
        });

        ($this->check)('999999', FakeNationalId::withChecksum());
        foreach (range(1, 3) as $_) {
            ($this->check)(null, FakeNationalId::withChecksum());
        }
        ($this->check)();

        expect(implode(' ', $logged))->not->toContain(Kit::CODE)->not->toContain($this->person->national_id);
    });
});

it('keeps the number and the id out of the audit trail of a revocation', function () {
    foreach (range(1, 3) as $_) {
        ($this->check)(null, FakeNationalId::withChecksum());
    }

    $entries = Activity::query()->get()->toJson();
    expect($entries)->not->toContain(Kit::CODE)->not->toContain($this->person->national_id)->and(IntakeTicket::query()->count())->toBe(1);
});
