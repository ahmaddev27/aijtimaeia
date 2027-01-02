<?php

use App\Enums\IntakeTicketStatus;
use App\Models\CaseStudy;
use App\Models\Governorate;
use App\Models\IntakeTicket;
use App\Models\MemberRequest;
use App\Models\Person;
use App\Services\Intake\TicketCodeCodec;
use App\Support\NumericText;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\FakeNationalId;
use Tests\Support\FakeViteManifest;
use Tests\Support\IntakeTestKit;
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
    $arabic = fn (string $digits): string => strtr($digits, array_flip(array_slice(NumericText::DIGITS, 0, 10)));

    ($this->check)($arabic(Kit::CODE), $arabic($this->person->national_id))
        ->assertRedirect(Kit::url('request'));
});

describe('every failing condition gives the same answer', function () {
    it('says the same thing for', function (string $case) {
        $other = Governorate::factory()->create(['intake_open' => true]);
        $id = $this->person->national_id;
        $code = Kit::CODE;

        match ($case) {
            'an unknown number' => $code = '99999900',
            'a malformed number' => $code = 'abc',
            'an unknown id' => $id = FakeNationalId::withChecksum(),
            'a malformed id' => $id = '123',
            'an id of another governorate' => $id = Person::factory()->create(['governorate_id' => $other->id])->national_id,
            'an id that already made a request' => MemberRequest::factory()->create(['person_id' => $this->person->id, 'governorate_id' => $this->governorate->id]),
            'an id that already has a case study' => CaseStudy::factory()->create(['person_id' => $this->person->id]),
            'a used ticket' => $this->ticket->forceFill(['status' => IntakeTicketStatus::Used, 'active_code_hmac' => null])->save(),
            'a revoked ticket' => $this->ticket->forceFill(['status' => IntakeTicketStatus::Revoked, 'active_code_hmac' => null])->save(),
            'an expired ticket that was not released yet' => $this->ticket->forceFill(['expires_at' => now()->subMinute()])->save(),
            'a deleted person' => $this->person->delete(),
        };

        ($this->check)($code, $id)->assertSessionHasErrors(['verification' => Kit::FAILED]);
        expect(session('intake.verified'))->toBeNull();
    })->with([
        'an unknown number', 'a malformed number', 'an unknown id', 'a malformed id', 'an id of another governorate',
        'an id that already made a request', 'an id that already has a case study', 'a used ticket', 'a revoked ticket', 'an expired ticket that was not released yet', 'a deleted person',
    ]);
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
        ($this->check)('99999900', FakeNationalId::withChecksum());

        expect($this->ticket->fresh()->failed_attempts)->toBe(0);
    });
});

describe('a person who already has a case study', function () {
    it('is refused whatever the status of the study, and the try counts on the ticket', function (string $state) {
        $study = CaseStudy::factory();
        ($state === 'pending' ? $study : $study->{$state}())->create(['person_id' => $this->person->id]);

        ($this->check)()->assertSessionHasErrors(['verification' => Kit::FAILED]);

        expect($this->ticket->fresh())->failed_attempts->toBe(1)->verified_person_id->toBeNull();
    })->with(['pending', 'disbursed', 'rejected']);

    it('verifies again once the study is deleted', function () {
        CaseStudy::factory()->create(['person_id' => $this->person->id])->delete();

        ($this->check)()->assertRedirect(Kit::url('request'))->assertSessionHasNoErrors();
    });

    it('does not stop another person', function () {
        CaseStudy::factory()->create();

        ($this->check)()->assertRedirect(Kit::url('request'))->assertSessionHasNoErrors();
    });

    it('reads the case studies on a miss too, so the answer does not take a different path', function () {
        $reads = 0;
        DB::listen(function ($query) use (&$reads) {
            $reads += str_contains($query->sql, 'from `case_studies`') ? 1 : 0;
        });

        ($this->check)('99999900', FakeNationalId::withChecksum())->assertSessionHasErrors(['verification' => Kit::FAILED]);

        expect($reads)->toBe(1);
    });
});

describe('the binding of the ticket to the first verified id', function () {
    beforeEach(function () {
        $this->second = Person::factory()->create(['governorate_id' => $this->governorate->id]);
    });

    it('binds the ticket to the first id that verifies', function () {
        ($this->check)()->assertRedirect(Kit::url('request'));

        expect($this->ticket->fresh()->verified_person_id)->toBe($this->person->id);
    });

    it('fails a second id of the same governorate with the uniform message and counts it', function () {
        ($this->check)()->assertRedirect(Kit::url('request'));
        session()->flush();

        ($this->check)(null, $this->second->national_id)->assertSessionHasErrors(['verification' => Kit::FAILED]);

        $ticket = $this->ticket->fresh();
        expect(session('intake.verified'))->toBeNull()->and($ticket->failed_attempts)->toBe(1)
            ->and($ticket->verified_person_id)->toBe($this->person->id);
    });

    it('revokes the ticket on the third failure, bound or not', function () {
        ($this->check)();

        foreach (range(1, 3) as $_) {
            ($this->check)(null, $this->second->national_id)->assertSessionHasErrors('verification');
        }

        expect($this->ticket->fresh())->status->toBe(IntakeTicketStatus::Revoked)->active_code_hmac->toBeNull();
        ($this->check)()->assertSessionHasErrors(['verification' => Kit::FAILED]);
    });

    it('lets the bound id verify again, without counting a failure', function () {
        ($this->check)()->assertRedirect(Kit::url('request'));
        ($this->check)()->assertRedirect(Kit::url('request'))->assertSessionHasNoErrors();

        expect($this->ticket->fresh())->failed_attempts->toBe(0)->verified_person_id->toBe($this->person->id);
    });

    it('does not tell a bound ticket from a wrong id: the answer and the counting are the same', function () {
        ($this->check)();

        ($this->check)(null, FakeNationalId::withChecksum())->assertSessionHasErrors(['verification' => Kit::FAILED]);
        ($this->check)(null, $this->second->national_id)->assertSessionHasErrors(['verification' => Kit::FAILED]);

        expect($this->ticket->fresh()->failed_attempts)->toBe(2);
    });

    it('answers the uniform failure, not the closed message, to a second id on a bound ticket', function () {
        ($this->check)();
        $this->governorate->forceFill(['intake_open' => false])->save();

        ($this->check)(null, $this->second->national_id)->assertSessionHasErrors(['verification' => Kit::FAILED]);
    });

    it('lets only one of two ids racing on one ticket bind it: the loser fails and counts', function () {
        // This simulates a stale read: the other id binds the ticket right after this request read it and before the
        // lock. RefreshDatabase runs in one connection, so it cannot show real lock contention; it proves that the
        // binding is judged again on the row read under the lock.
        $raced = false;
        DB::listen(function ($query) use (&$raced) {
            if ($raced || ! str_contains($query->sql, 'from `persons`')) {
                return;
            }
            $raced = true;
            DB::table('intake_tickets')->where('id', $this->ticket->id)->update(['verified_person_id' => $this->second->id]);
        });

        ($this->check)()->assertSessionHasErrors(['verification' => Kit::FAILED]);

        $ticket = $this->ticket->fresh();
        expect(session('intake.verified'))->toBeNull()->and($raced)->toBeTrue()
            ->and($ticket->verified_person_id)->toBe($this->second->id)->and($ticket->failed_attempts)->toBe(1);
    });

    it('gives the same uniform answer on a success of the bound id, a miss and a counted failure', function () {
        ($this->check)()->assertRedirect(Kit::url('request'));
        ($this->check)('99999900', FakeNationalId::withChecksum())->assertSessionHasErrors(['verification' => Kit::FAILED]);
        ($this->check)(null, FakeNationalId::withChecksum())->assertSessionHasErrors(['verification' => Kit::FAILED]);

        expect($this->ticket->fresh()->failed_attempts)->toBe(1);
    });

    it('keeps the ticket unbound after a failed check', function () {
        ($this->check)(null, FakeNationalId::withChecksum());

        expect($this->ticket->fresh()->verified_person_id)->toBeNull();
    });
});

describe('the closed switch', function () {
    it('shows the closed message only after the whole check passed', function () {
        $this->governorate->forceFill(['intake_open' => false])->save();

        ($this->check)()->assertSessionHasErrors(['verification' => Kit::CLOSED]);
        ($this->check)('99999900')->assertSessionHasErrors(['verification' => Kit::FAILED]);
        ($this->check)(null, FakeNationalId::withChecksum())->assertSessionHasErrors(['verification' => Kit::FAILED]);
    });

    it('does not tell a closed governorate from an open one to a caller who does not know a matching id', function (string $case) {
        $this->governorate->forceFill(['intake_open' => false])->save();
        $other = Person::factory()->create(['governorate_id' => Governorate::factory()->create(['intake_open' => true])->id]);
        $id = $case === 'an id of another governorate' ? $other->national_id : FakeNationalId::withChecksum();

        ($this->check)(null, $id)->assertSessionHasErrors(['verification' => Kit::FAILED]);
    })->with(['an unknown id', 'an id of another governorate']);

    it('does not tell closed from open to an id that already made a request', function () {
        $this->governorate->forceFill(['intake_open' => false])->save();
        MemberRequest::factory()->create(['person_id' => $this->person->id, 'governorate_id' => $this->governorate->id]);

        ($this->check)()->assertSessionHasErrors(['verification' => Kit::FAILED]);
    });

    it('does not tell a closed governorate from a wrong id with an expired ticket', function () {
        $this->governorate->forceFill(['intake_open' => false])->save();
        $this->ticket->forceFill(['expires_at' => now()->subMinute()])->save();

        ($this->check)()->assertSessionHasErrors(['verification' => Kit::FAILED]);
    });

    it('counts a wrong id on a closed governorate like any other', function () {
        $this->governorate->forceFill(['intake_open' => false])->save();

        foreach (range(1, 3) as $_) {
            ($this->check)(null, FakeNationalId::withChecksum());
        }

        expect($this->ticket->fresh()->status)->toBe(IntakeTicketStatus::Revoked);
    });
});

describe('the limits', function () {
    it('answers 429 once the address used its checks', function () {
        config(['intake.limits.verify_per_ip' => 3, 'intake.limits.verify_global' => 100]);

        foreach (range(1, 3) as $_) {
            ($this->check)('99999900')->assertSessionHasErrors('verification');
        }

        ($this->check)('99999900')->assertStatus(429)->assertSee(__('intake_public.errors.throttled'));
    });

    it('answers 429 once the whole link used its checks, whoever asks', function () {
        config(['intake.limits.verify_per_ip' => 100, 'intake.limits.verify_global' => 2]);

        foreach (['10.0.0.1', '10.0.0.2'] as $ip) {
            $this->withServerVariables(['REMOTE_ADDR' => $ip])->post(Kit::url('verify'), ['code' => '99999900', 'national_id' => '1']);
        }

        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.3'])->post(Kit::url('verify'), ['code' => '99999900', 'national_id' => '1'])->assertStatus(429);
    });

    it('holds neither the number nor the id in its keys', function () {
        $request = Request::create(Kit::url('verify'), 'POST', ['code' => Kit::CODE, 'national_id' => $this->person->national_id]);

        foreach (['intake-verify-ip', 'intake-submit-ip', 'intake-verify-global', 'intake-ip', 'intake-global'] as $name) {
            $limit = RateLimiter::limiter($name)($request);
            expect((string) $limit->key)->not->toContain(Kit::CODE)->not->toContain($this->person->national_id);
        }
    });

    it('writes nothing about the number or id to the log', function () {
        $logged = [];
        Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$logged): void {
            $logged[] = $event->message.json_encode($event->context);
        });

        ($this->check)('99999900', FakeNationalId::withChecksum());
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

describe('the brake per source', function () {
    it('fails every check of a source once it failed the limit in the hour, whatever the id', function () {
        config(['intake.limits.failed_per_source_hour' => 3, 'intake.limits.verify_per_ip' => 100]);

        foreach (range(1, 3) as $_) {
            ($this->check)('99999900', FakeNationalId::withChecksum())->assertSessionHasErrors('verification');
        }

        ($this->check)()->assertSessionHasErrors(['verification' => Kit::FAILED]);
        expect(session('intake.verified'))->toBeNull();
    });

    it('does not slow another source down', function () {
        config(['intake.limits.failed_per_source_hour' => 3, 'intake.limits.verify_per_ip' => 100]);

        foreach (range(1, 4) as $_) {
            ($this->check)('99999900', FakeNationalId::withChecksum());
        }

        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.9'])->post(Kit::url('verify'), ['code' => Kit::CODE, 'national_id' => $this->person->national_id])
            ->assertRedirect(Kit::url('request'));
    });

    it('counts the addresses of one IPv6 /64 together', function () {
        config(['intake.limits.failed_per_source_hour' => 2, 'intake.limits.verify_per_ip' => 100]);
        $from = fn (string $ip, string $code) => $this->withServerVariables(['REMOTE_ADDR' => $ip])
            ->post(Kit::url('verify'), ['code' => $code, 'national_id' => $this->person->national_id]);

        $from('2001:db8:1:2::1', '99999900');
        $from('2001:db8:1:2::2', '99999900');

        $from('2001:db8:1:2::3', Kit::CODE)->assertSessionHasErrors(['verification' => Kit::FAILED]);
    });

    it('counts a failure of an unknown number on the source', function () {
        ($this->check)('99999900', $this->person->national_id);

        expect(RateLimiter::attempts('intake-failed-source:127.0.0.1'))->toBe(1);
    });

    it('still verifies a ticket issued with 8 digits while new numbers have 10', function () {
        expect(config('intake.code_digits'))->toBe(10)->and(strlen(Kit::CODE))->toBe(8);

        ($this->check)()->assertRedirect(Kit::url('request'));
    });
});

describe('the brake per national id', function () {
    it('fails the right pair too once the id failed five times on real tickets in the hour', function () {
        $id = $this->person->national_id;
        $other = Governorate::factory()->create(['intake_open' => true]);

        foreach (range(1, 5) as $n) {
            IntakeTestKit::ticket($other, [], '7000000'.$n);
            ($this->check)('7000000'.$n, $id)->assertSessionHasErrors(['verification' => Kit::FAILED]);
        }

        ($this->check)(Kit::CODE, $id)->assertSessionHasErrors(['verification' => Kit::FAILED]);
        expect(session('intake.verified'))->toBeNull();
    });

    it('does not count an id when the number is unknown, so a stranger cannot lock a member out', function () {
        $id = $this->person->national_id;

        foreach (range(1, 8) as $_) {
            ($this->check)('99999900', $id)->assertSessionHasErrors(['verification' => Kit::FAILED]);
        }

        $key = 'intake-failed-id:'.app(TicketCodeCodec::class)->hashIdentity($id);
        expect(RateLimiter::attempts($key))->toBe(0);
        ($this->check)()->assertRedirect(Kit::url('request'));
    });

    it('does not slow another id down', function () {
        foreach (range(1, 6) as $_) {
            ($this->check)('99999900', FakeNationalId::withChecksum());
        }

        ($this->check)()->assertRedirect(Kit::url('request'));
    });

    it('keeps the id out of the key, which holds a keyed hash', function () {
        $other = Governorate::factory()->create(['intake_open' => true]);
        IntakeTestKit::ticket($other, [], '70000099');
        ($this->check)('70000099', $this->person->national_id);

        $key = 'intake-failed-id:'.app(TicketCodeCodec::class)->hashIdentity($this->person->national_id);

        expect($key)->toMatch('/^intake-failed-id:[0-9a-f]{64}$/')->not->toContain($this->person->national_id)
            ->and(RateLimiter::attempts($key))->toBe(1);
    });

    it('warns about a flood of failures with a count only', function () {
        config(['intake.limits.failed_alert_per_hour' => 3]);
        $logged = [];
        Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$logged): void {
            $logged[] = [$event->level, $event->message, $event->context];
        });

        foreach (range(1, 3) as $_) {
            ($this->check)('99999900', FakeNationalId::withChecksum());
        }

        $warnings = collect($logged)->where(0, 'warning')->where(1, 'intake.verify.failures_high');
        expect($warnings)->toHaveCount(1)->and($warnings->first()[2])->toBe(['failures_this_hour' => 3]);
    });
});

describe('what the form of the check accepts', function () {
    it('answers the uniform failure, with no field error, to a field that is empty, missing, too long or an array', function (array $body) {
        $this->post(Kit::url('verify'), $body)
            ->assertRedirect()
            ->assertSessionHasErrors(['verification' => Kit::FAILED])
            ->assertSessionDoesntHaveErrors(['code', 'national_id']);
    })->with([
        'empty' => [['code' => '', 'national_id' => '']],
        'missing' => [[]],
        'too long' => [['code' => str_repeat('9', 500), 'national_id' => str_repeat('1', 500)]],
        'arrays' => [['code' => ['1'], 'national_id' => ['1']]],
    ]);

    it('follows the configured number length', function () {
        config(['intake.code_digits' => 12]);
        $codec = app(TicketCodeCodec::class);

        expect($codec->generate())->toMatch('/^\d{12}$/')->and($codec->isWellFormed('123456789012'))->toBeTrue()->and($codec->isWellFormed('1234567'))->toBeFalse();
    });
});

it('keys the limits of an IPv6 client on its /64', function () {
    $key = fn (string $ip): string => (string) RateLimiter::limiter('intake-verify-ip')(Request::create(Kit::url('verify'), 'POST', [], [], [], ['REMOTE_ADDR' => $ip]))->key;

    expect($key('2001:db8:1:2:aaaa:bbbb:cccc:dddd'))->toBe($key('2001:db8:1:2:1:2:3:4'))
        ->and($key('2001:db8:1:3::1'))->not->toBe($key('2001:db8:1:2::1'))
        ->and($key('10.0.0.1'))->toBe('10.0.0.1');
});

it('counts the limits before the session starts: a limited request opens no session', function () {
    config(['intake.limits.requests_per_ip' => 1, 'intake.limits.verify_per_ip' => 100]);

    $this->get(Kit::url('/'));
    $response = $this->get(Kit::url('/'));

    $response->assertStatus(429)->assertHeader('X-Frame-Options', 'DENY')->assertHeader('Cache-Control');
    expect($response->headers->get('Cache-Control'))->toContain('no-store')
        ->and($response->headers->get('Content-Security-Policy'))->toContain("default-src 'self'")
        ->and($response->headers->getCookies())->toBeEmpty();
});
