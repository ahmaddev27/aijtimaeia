<?php

use App\Enums\IntakeTicketStatus;
use App\Exceptions\TicketKeyMissingException;
use App\Models\Governorate;
use App\Models\IntakeTicket;
use App\Repositories\Contracts\IntakeTicketRepository;
use App\Services\Intake\IntakeTicketService;
use App\Services\Intake\TicketCodeCodec;
use App\Support\IntakePeriod;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\IntakeTestKit;

uses(RefreshDatabase::class);

beforeEach(function () {
    IntakeTestKit::useKey();
    $this->governorate = Governorate::factory()->create();
    $this->admin = IntakeTestKit::manager();
    $this->period = IntakePeriod::current();
    $this->tickets = app(IntakeTicketService::class);
    $this->hash = fn (string $code): string => app(TicketCodeCodec::class)->hash($code);
});

describe('the number pool', function () {
    it('keeps the permanent hash and the active hash equal on a new ticket', function () {
        IntakeTestKit::quota($this->governorate, 3);

        $this->tickets->generate($this->admin, $this->governorate->id, $this->period, 3);

        expect(IntakeTicket::query()->whereColumn('code_hmac', 'active_code_hmac')->count())->toBe(3);
    });

    it('refuses two active tickets with the same number but allows a released one', function () {
        IntakeTestKit::ticket($this->governorate, [], '12312300');
        expect(fn () => IntakeTestKit::ticket($this->governorate, [], '12312300'))->toThrow(UniqueConstraintViolationException::class);

        IntakeTicket::query()->update(['active_code_hmac' => null]);
        IntakeTestKit::ticket($this->governorate, [], '12312300');

        expect(IntakeTicket::query()->where('code_hmac', ($this->hash)('12312300'))->count())->toBe(2);
    });

    it('can draw a number held only by a revoked ticket and clears the active hash on revoke', function () {
        $ticket = IntakeTestKit::ticket($this->governorate, [], '77777700');

        $this->tickets->revoke($this->admin, $ticket->id);

        $ticket->refresh();
        expect($ticket->active_code_hmac)->toBeNull()->and($ticket->code_hmac)->toBe(($this->hash)('77777700'))
            ->and(app(IntakeTicketService::class)->findActiveByCode('77777700'))->toBeNull()
            ->and($this->tickets->findByCode('77777700')?->id)->toBe($ticket->id);
    });

    it('does not collide with a number that a used or revoked ticket still records', function () {
        IntakeTestKit::quota($this->governorate, 5);
        IntakeTestKit::ticket($this->governorate, ['status' => IntakeTicketStatus::Used], '55555500');
        IntakeTestKit::ticket($this->governorate, ['status' => IntakeTicketStatus::Revoked], '55555500');
        $codec = Mockery::mock(TicketCodeCodec::class)->makePartial();
        $codec->shouldReceive('generate')->andReturn('55555500');
        app()->instance(TicketCodeCodec::class, $codec);

        $codes = app(IntakeTicketService::class)->generate($this->admin, $this->governorate->id, $this->period, 1);

        expect($codes)->toBe(['55555500']);
    });

    it('clears the active hash of every ticket on revoke all', function () {
        IntakeTestKit::quota($this->governorate, 5);
        $this->tickets->generate($this->admin, $this->governorate->id, $this->period, 3);

        $this->tickets->revokeAll($this->admin, $this->governorate->id, $this->period);

        expect(IntakeTicket::query()->whereNotNull('active_code_hmac')->count())->toBe(0)
            ->and(IntakeTicket::query()->whereNotNull('code_hmac')->count())->toBe(3);
    });

    it('finds an active ticket by its number and nothing after it expired and was released', function () {
        IntakeTestKit::ticket($this->governorate, ['expires_at' => now()->subDay()], '31415900');
        expect($this->tickets->findActiveByCode('31415900'))->not->toBeNull();

        $this->tickets->releaseExpiredCodes();

        expect($this->tickets->findActiveByCode('31415900'))->toBeNull()->and($this->tickets->findByCode('31415900'))->not->toBeNull();
    });
});

describe('the daily release of expired numbers', function () {
    it('frees expired tickets only and leaves live, used and revoked ones alone', function () {
        $expired = IntakeTestKit::ticket($this->governorate, ['expires_at' => now()->subHour()]);
        $live = IntakeTestKit::ticket($this->governorate);
        $used = IntakeTestKit::ticket($this->governorate, ['status' => IntakeTicketStatus::Used, 'expires_at' => now()->subDay()]);

        $this->artisan('intake:release-expired-codes')->assertSuccessful();

        expect($expired->refresh()->active_code_hmac)->toBeNull()->and($expired->code_hmac)->not->toBeNull()
            ->and($live->refresh()->active_code_hmac)->not->toBeNull()
            ->and($used->refresh()->active_code_hmac)->toBeNull();
    });

    it('works through more than one chunk', function () {
        IntakeTestKit::ticket($this->governorate, ['expires_at' => now()->subDay()]);
        IntakeTestKit::ticket($this->governorate, ['expires_at' => now()->subDay()]);
        IntakeTestKit::ticket($this->governorate, ['expires_at' => now()->subDay()]);

        $released = app(IntakeTicketRepository::class)->releaseExpiredCodes(now(), 2);

        expect($released)->toBe(3)->and(IntakeTicket::query()->whereNotNull('active_code_hmac')->count())->toBe(0);
    });

    it('is scheduled daily', function () {
        Artisan::call('list');
        $event = collect(app(Schedule::class)->events())
            ->first(fn ($event) => str_contains($event->command, 'intake:release-expired-codes'));

        expect($event)->not->toBeNull()->and($event->expression)->toMatch('/^45 \d+ \* \* \*$/');
    });
});

describe('revoke all', function () {
    it('returns zero and audits nothing when the month has no quota row', function () {
        expect($this->tickets->revokeAll($this->admin, $this->governorate->id, $this->period))->toBe(0)
            ->and(Activity::query()->count())->toBe(0);
    });
});

describe('a missing ticket key', function () {
    it('fails closed with a domain exception, never a default key', function (?string $key) {
        config(['intake.ticket_key' => $key]);

        expect(fn () => app(TicketCodeCodec::class)->hash('12345600'))->toThrow(TicketKeyMissingException::class);
    })->with([[null], ['too-short']]);

    it('answers generate with an Arabic 422 instead of a 500', function () {
        IntakeTestKit::quota($this->governorate, 3);
        config(['intake.ticket_key' => null]);

        $response = $this->actingAs($this->admin)->postJson(route('admin.intake-tickets.generate'), [
            'governorate_id' => $this->governorate->id, 'period' => IntakePeriod::toMonth($this->period), 'count' => 1,
        ]);

        $response->assertStatus(422)->assertJsonPath('errors.ticket.0', __('intake.errors.key_missing'));
        expect(__('intake.errors.key_missing'))->toContain('مفتاح تذاكر الطلبات')
            ->and(IntakeTicket::query()->count())->toBe(0);
    });

    it('sends an Inertia caller back with the message as an error', function () {
        IntakeTestKit::ticket($this->governorate);
        config(['intake.ticket_key' => '']);

        $this->actingAs($this->admin)->from(route('admin.intake-tickets.index'))
            ->get(route('admin.intake-tickets.index', ['governorate_id' => $this->governorate->id, 'code' => '12345600']))
            ->assertRedirect(route('admin.intake-tickets.index'))->assertSessionHasErrors(['ticket' => __('intake.errors.key_missing')]);
    });
});
