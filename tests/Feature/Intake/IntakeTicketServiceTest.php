<?php

use App\Enums\IntakeTicketDisplayStatus;
use App\Enums\IntakeTicketStatus;
use App\Enums\RoleName;
use App\Models\Governorate;
use App\Models\GovernorateIntakeQuota;
use App\Models\IntakeTicket;
use App\Models\IntakeTicketBatch;
use App\Services\Intake\GovernorateIntakeService;
use App\Services\Intake\IntakeTicketFilters;
use App\Services\Intake\IntakeTicketService;
use App\Support\IntakePeriod;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;
use Tests\Support\IntakeTestKit;

uses(RefreshDatabase::class);

beforeEach(function () {
    IntakeTestKit::useKey();
    $this->governorate = Governorate::factory()->create();
    $this->admin = IntakeTestKit::manager();
    $this->staff = IntakeTestKit::scopedManager($this->governorate);
    $this->period = IntakePeriod::current();
    $this->tickets = app(IntakeTicketService::class);
});

function auditDump(): string
{
    return Activity::query()->get()->toJson();
}

describe('the generated count is the quota', function () {
    it('raises the quota to the total generated and never lowers it', function () {
        $this->tickets->generate($this->admin, $this->governorate->id, $this->period, 3);
        $this->tickets->generate($this->admin, $this->governorate->id, $this->period, 2);

        expect(GovernorateIntakeQuota::query()->count())->toBe(1)
            ->and(GovernorateIntakeQuota::query()->first()->quota)->toBe(5);

        $other = Governorate::factory()->create();
        IntakeTestKit::quota($other, 20);
        $this->tickets->generate($this->admin, $other->id, $this->period, 4);

        expect(GovernorateIntakeQuota::query()->where('governorate_id', $other->id)->value('quota'))->toBe(20);
    });

    it('refuses a month in the past or beyond a year ahead', function (string $modifier) {
        $period = IntakePeriod::current()->modify($modifier);

        expect(fn () => $this->tickets->generate($this->admin, $this->governorate->id, $period, 5))
            ->toThrow(ValidationException::class);
    })->with(['-1 month', '+14 months']);

    it('records every generation as a batch that its tickets point to', function () {
        $this->tickets->generate($this->admin, $this->governorate->id, $this->period, 3);
        $this->tickets->generate($this->admin, $this->governorate->id, $this->period, 2);

        $batches = IntakeTicketBatch::query()->orderBy('id')->get();

        expect($batches->pluck('ticket_count')->all())->toBe([3, 2])
            ->and($batches->pluck('created_by')->unique()->all())->toBe([$this->admin->id])
            ->and(IntakeTicket::query()->where('batch_id', $batches[0]->id)->count())->toBe(3)
            ->and(IntakeTicket::query()->where('batch_id', $batches[1]->id)->count())->toBe(2);
    });

    it('records no batch when the generation is refused', function () {
        expect(fn () => $this->tickets->generate($this->staff, $this->governorate->id, $this->period, 1))
            ->toThrow(ValidationException::class);

        expect(IntakeTicketBatch::query()->count())->toBe(0)->and(IntakeTicket::query()->count())->toBe(0);
    });
});

describe('generate', function () {
    it('makes exactly the requested count of eight-digit unique numbers', function () {
        $codes = $this->tickets->generate($this->admin, $this->governorate->id, $this->period, 40);

        expect($codes)->toHaveCount(40)->and(array_unique($codes))->toHaveCount(40);
        foreach ($codes as $code) {
            expect($code)->toMatch('/^\d{8}$/');
        }
        expect(IntakeTicket::query()->count())->toBe(40)
            ->and(IntakeTicket::query()->where('status', 'active')->count())->toBe(40);
    });

    it('expires tickets after the configured days', function () {
        config(['intake.ticket_days' => 10]);

        $this->tickets->generate($this->admin, $this->governorate->id, $this->period, 1);

        expect(IntakeTicket::query()->first()->expires_at->diffInDays(now(), true))->toBeBetween(9, 10.01);
    });

    it('lets a user without the quota permission use only what an earlier quota still leaves, and writes nothing beyond it', function () {
        IntakeTestKit::quota($this->governorate, 5);
        $this->tickets->generate($this->staff, $this->governorate->id, $this->period, 3);

        expect(fn () => $this->tickets->generate($this->staff, $this->governorate->id, $this->period, 3))
            ->toThrow(ValidationException::class);
        expect(IntakeTicket::query()->count())->toBe(3)
            ->and(GovernorateIntakeQuota::query()->first()->quota)->toBe(5);
    });

    it('refuses a user without the quota permission when no quota was ever set', function () {
        expect(fn () => $this->tickets->generate($this->staff, $this->governorate->id, $this->period, 1))
            ->toThrow(ValidationException::class);
    });

    it('keeps revoked tickets counted so revoking does not free the allowance', function () {
        IntakeTestKit::quota($this->governorate, 4);
        $this->tickets->generate($this->staff, $this->governorate->id, $this->period, 4);
        $this->tickets->revokeAll($this->staff, $this->governorate->id, $this->period);

        expect(fn () => $this->tickets->generate($this->staff, $this->governorate->id, $this->period, 1))
            ->toThrow(ValidationException::class);
    });

    it('lets a user with the quota permission generate beyond any earlier quota', function () {
        IntakeTestKit::quota($this->governorate, 2);

        $codes = $this->tickets->generate($this->admin, $this->governorate->id, $this->period, 7);

        expect($codes)->toHaveCount(7)->and(GovernorateIntakeQuota::query()->first()->quota)->toBe(7);
    });

    it('stores no plain number in any column and none in the audit', function () {
        $codes = $this->tickets->generate($this->admin, $this->governorate->id, $this->period, 8);

        $dump = json_encode(DB::table('intake_tickets')->get()).auditDump();
        foreach ($codes as $code) {
            expect($dump)->not->toContain('"'.$code.'"')->and($dump)->not->toContain($code);
        }
        $entry = Activity::query()->latest('id')->first();
        expect($entry->properties->get('count'))->toBe(8);
    });

    it('finds a ticket by the hash of its number', function () {
        [$code] = $this->tickets->generate($this->admin, $this->governorate->id, $this->period, 1);

        expect($this->tickets->findByCode($code)?->governorate_id)->toBe($this->governorate->id)
            ->and($this->tickets->findByCode('00000000'))->toBeNull()
            ->and($this->tickets->findByCode('abc'))->toBeNull();
    });
});

describe('reveal', function () {
    it('returns the number of an active ticket and audits the id only', function () {
        $ticket = IntakeTestKit::ticket($this->governorate, [], '12345600');

        expect($this->tickets->reveal($this->admin, $ticket->id))->toBe('12345600');

        $entry = Activity::query()->latest('id')->first();
        expect($entry->properties->get('ticket_id'))->toBe($ticket->id)
            ->and(auditDump())->not->toContain('12345600');
    });

    it('refuses used, revoked and expired tickets', function (array $state) {
        $ticket = IntakeTestKit::ticket($this->governorate, $state, '65432100');

        expect(fn () => $this->tickets->reveal($this->admin, $ticket->id))->toThrow(ValidationException::class);
        expect(Activity::query()->count())->toBe(0);
    })->with([
        'used' => [['status' => IntakeTicketStatus::Used]],
        'revoked' => [['status' => IntakeTicketStatus::Revoked]],
        'expired' => [['expires_at' => now()->subMinute()]],
    ]);
});

describe('revoke', function () {
    it('revokes one active ticket and records who and when', function () {
        $ticket = IntakeTestKit::ticket($this->governorate);

        $this->tickets->revoke($this->admin, $ticket->id);

        $ticket->refresh();
        expect($ticket->status)->toBe(IntakeTicketStatus::Revoked)
            ->and($ticket->revoked_by)->toBe($this->admin->id)
            ->and($ticket->revoked_at)->not->toBeNull();
    });

    it('refuses a ticket that is not active', function () {
        $ticket = IntakeTestKit::ticket($this->governorate, ['status' => IntakeTicketStatus::Used]);

        expect(fn () => $this->tickets->revoke($this->admin, $ticket->id))->toThrow(ValidationException::class);
    });

    it('revokes every active ticket of the month and nothing else', function () {
        $other = Governorate::factory()->create();
        IntakeTestKit::ticket($this->governorate);
        IntakeTestKit::ticket($this->governorate);
        $used = IntakeTestKit::ticket($this->governorate, ['status' => IntakeTicketStatus::Used]);
        $elsewhere = IntakeTestKit::ticket($other);
        IntakeTestKit::quota($this->governorate, 5);

        $count = $this->tickets->revokeAll($this->admin, $this->governorate->id, $this->period);

        expect($count)->toBe(2)
            ->and($used->refresh()->status)->toBe(IntakeTicketStatus::Used)
            ->and($elsewhere->refresh()->status)->toBe(IntakeTicketStatus::Active)
            ->and(IntakeTicket::query()->where('status', 'revoked')->count())->toBe(2);
    });
});

describe('note and stats', function () {
    it('saves a trimmed note, clears an empty one and audits the field name only', function () {
        $ticket = IntakeTestKit::ticket($this->governorate);

        $this->tickets->updateNote($this->admin, $ticket->id, '  for the field team  ');
        expect($ticket->refresh()->note)->toBe('for the field team')
            ->and(auditDump())->not->toContain('field team');

        $this->tickets->updateNote($this->admin, $ticket->id, '   ');
        expect($ticket->refresh()->note)->toBeNull();
    });

    it('counts generated, used, active, expired and revoked per governorate', function () {
        IntakeTestKit::ticket($this->governorate);
        IntakeTestKit::ticket($this->governorate);
        IntakeTestKit::ticket($this->governorate, ['expires_at' => now()->subDay()]);
        IntakeTestKit::ticket($this->governorate, ['status' => IntakeTicketStatus::Used]);
        IntakeTestKit::ticket($this->governorate, ['status' => IntakeTicketStatus::Revoked]);

        $row = collect($this->tickets->overview($this->admin, $this->period))->firstWhere('id', $this->governorate->id);

        expect($row)->toMatchArray([
            'generated' => 5, 'active' => 2, 'expired' => 1, 'used' => 1, 'revoked' => 1, 'allowance' => null,
        ]);
    });

    it('lists by display status and by searched number, never exposing the number', function () {
        IntakeTestKit::ticket($this->governorate, [], '11111100');
        IntakeTestKit::ticket($this->governorate, ['status' => IntakeTicketStatus::Revoked], '22222200');
        IntakeTestKit::ticket($this->governorate, ['expires_at' => now()->subDay()], '33333300');
        $list = fn (?IntakeTicketDisplayStatus $status = null, ?string $code = null) => $this->tickets->list(
            $this->admin,
            new IntakeTicketFilters($this->period, $this->governorate->id, $status, $code),
        );

        expect($list()->total())->toBe(3)
            ->and($list(IntakeTicketDisplayStatus::Active)->total())->toBe(1)
            ->and($list(IntakeTicketDisplayStatus::Expired)->total())->toBe(1)
            ->and($list(IntakeTicketDisplayStatus::Revoked)->total())->toBe(1)
            ->and($list(null, '22222200')->total())->toBe(1)
            ->and($list(null, '99999900')->total())->toBe(0)
            ->and($list()->items()[0]->toArray())->not->toHaveKeys(['code_hmac', 'code_encrypted']);
    });
});

describe('governorate switch', function () {
    it('lets a holder switch their own governorate only', function () {
        $user = IntakeTestKit::userWith(['member_requests.toggle_intake'], $this->governorate);
        $other = Governorate::factory()->create();
        $service = app(GovernorateIntakeService::class);

        $service->setOpen($user, $this->governorate->id, true);
        expect($this->governorate->refresh()->intake_open)->toBeTrue();

        expect(fn () => $service->setOpen($user, $other->id, true))->toThrow(AuthorizationException::class);
        expect($other->refresh()->intake_open)->toBeFalse()
            ->and(collect($service->controllableBy($user))->pluck('id')->all())->toBe([$this->governorate->id]);
    });

    it('lets all-governorates holders switch any governorate', function () {
        $user = IntakeTestKit::userWith(['member_requests.toggle_intake', 'member_requests.all_governorates']);

        app(GovernorateIntakeService::class)->setOpen($user, $this->governorate->id, true);

        expect($this->governorate->refresh()->intake_open)->toBeTrue();
    });

    it('refuses a user without the toggle permission or without a governorate', function () {
        $viewer = IntakeTestKit::userWith(['member_requests.view'], $this->governorate);
        $homeless = IntakeTestKit::userWith(['member_requests.toggle_intake']);
        $service = app(GovernorateIntakeService::class);

        expect(fn () => $service->setOpen($viewer, $this->governorate->id, true))->toThrow(AuthorizationException::class)
            ->and(fn () => $service->setOpen($homeless, $this->governorate->id, true))->toThrow(AuthorizationException::class);
    });

    it('lets the super admin switch any governorate and audits the change', function () {
        $super = IntakeTestKit::userWith([]);
        $super->assignRole(Role::findOrCreate(RoleName::SuperAdmin->value, 'web'));

        app(GovernorateIntakeService::class)->setOpen($super, $this->governorate->id, true);

        expect($this->governorate->refresh()->intake_open)->toBeTrue()
            ->and(Activity::query()->count())->toBe(1);
    });
});
