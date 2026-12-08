<?php

use App\Enums\RoleName;
use App\Models\Governorate;
use App\Models\IntakeTicket;
use App\Support\IntakePeriod;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Spatie\Permission\Models\Role;
use Tests\Support\FakeViteManifest;
use Tests\Support\IntakeTestKit;

uses(RefreshDatabase::class);

beforeEach(function () {
    FakeViteManifest::install();
    IntakeTestKit::useKey();
    RateLimiter::clear('export');
    $this->own = Governorate::factory()->create();
    $this->foreign = Governorate::factory()->create();
    $this->scoped = IntakeTestKit::scopedManager($this->own);
    $this->scopedQuota = IntakeTestKit::userWith(['intake_tickets.manage', 'intake_tickets.set_quota'], $this->own);
    $this->month = IntakePeriod::toMonth(IntakePeriod::current());
    $this->foreignTicket = IntakeTestKit::ticket($this->foreign, [], '24681000');
    $this->ownTicket = IntakeTestKit::ticket($this->own, [], '13579100');
});

afterEach(fn () => FakeViteManifest::remove());

describe('another governorate is refused', function () {
    it('on every write and on the reveal', function () {
        $scope = ['governorate_id' => $this->foreign->id, 'period' => $this->month];
        $as = fn () => $this->actingAs($this->scoped);

        $this->actingAs($this->scopedQuota)->postJson(route('admin.intake-tickets.generate'), $scope + ['count' => 5])->assertForbidden();
        $this->flushSession();
        $as()->postJson(route('admin.intake-tickets.generate'), $scope + ['count' => 1])->assertForbidden();
        $as()->postJson(route('admin.intake-tickets.revoke-all'), $scope)->assertForbidden();
        $as()->patchJson(route('admin.intake-tickets.note', $this->foreignTicket->id), ['note' => 'x'])->assertForbidden();
        $as()->postJson(route('admin.intake-tickets.revoke', $this->foreignTicket->id))->assertForbidden();
        $as()->postJson(route('admin.intake-tickets.reveal', $this->foreignTicket->id))->assertForbidden();

        expect($this->foreignTicket->refresh()->status->value)->toBe('active')->and($this->foreignTicket->note)->toBeNull();
    });

    it('with the same 403 as a ticket that does not exist, so ids cannot be probed', function () {
        $missing = $this->foreignTicket->id + 1000;
        $as = fn () => $this->actingAs($this->scoped);

        foreach (['revoke', 'reveal'] as $action) {
            $foreign = $as()->postJson(route("admin.intake-tickets.{$action}", $this->foreignTicket->id));
            $unknown = $as()->postJson(route("admin.intake-tickets.{$action}", $missing));

            expect($unknown->getStatusCode())->toBe(403)->and($foreign->getStatusCode())->toBe(403);
        }
        $as()->patchJson(route('admin.intake-tickets.note', $missing), ['note' => 'x'])->assertForbidden();
    });

    it('on the list and the export', function () {
        $this->actingAs($this->scoped)
            ->get(route('admin.intake-tickets.index', ['governorate_id' => $this->foreign->id]))->assertForbidden();
        $this->actingAs($this->scoped)
            ->get(route('exports.download', ['type' => 'intake_tickets', 'governorate_id' => $this->foreign->id, 'period' => $this->month]))
            ->assertForbidden();
    });
});

describe('the own governorate is served', function () {
    it('on every action', function () {
        IntakeTestKit::quota($this->own, 5);
        $scope = ['governorate_id' => $this->own->id, 'period' => $this->month];
        $as = fn () => $this->actingAs($this->scoped);

        // The capped user generates within the earlier quota first; the uncapped one may then pass it.
        $as()->postJson(route('admin.intake-tickets.generate'), $scope + ['count' => 1])->assertCreated();
        $this->flushSession();
        $this->actingAs($this->scopedQuota)->postJson(route('admin.intake-tickets.generate'), $scope + ['count' => 6])->assertCreated();
        $this->flushSession();
        $as()->postJson(route('admin.intake-tickets.reveal', $this->ownTicket->id))->assertOk()->assertExactJson(['code' => '13579100']);
        $as()->patchJson(route('admin.intake-tickets.note', $this->ownTicket->id), ['note' => 'x'])->assertRedirect();
        $as()->postJson(route('admin.intake-tickets.revoke', $this->ownTicket->id))->assertRedirect();
        $as()->postJson(route('admin.intake-tickets.revoke-all'), $scope)->assertRedirect();
        $as()->get(route('admin.intake-tickets.index', ['governorate_id' => $this->own->id]))->assertOk();
    });

    it('lists only the reachable governorates in the overview and the history', function () {
        $manager = IntakeTestKit::manager();
        $this->actingAs($manager)->postJson(route('admin.intake-tickets.generate'), ['governorate_id' => $this->foreign->id, 'period' => $this->month, 'count' => 1])->assertCreated();
        $this->actingAs($manager)->postJson(route('admin.intake-tickets.generate'), ['governorate_id' => $this->own->id, 'period' => $this->month, 'count' => 1])->assertCreated();

        $this->actingAs($this->scoped)->get(route('admin.intake-tickets.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->has('overview', 1)->where('overview.0.id', $this->own->id)
                ->has('batches', 1)->where('batches.0.governorate_id', $this->own->id));
    });
});

it('shows nothing to a manager with no governorate and no all-governorates permission', function () {
    $nobody = IntakeTestKit::userWith(['intake_tickets.manage']);

    $this->actingAs($nobody)->get(route('admin.intake-tickets.index'))
        ->assertOk()->assertInertia(fn ($page) => $page->has('overview', 0));
    $this->actingAs($nobody)->postJson(route('admin.intake-tickets.reveal', $this->ownTicket->id))->assertForbidden();
    $this->actingAs($nobody)->postJson(route('admin.intake-tickets.generate'), ['governorate_id' => $this->own->id, 'period' => $this->month, 'count' => 1])
        ->assertForbidden();
});

it('lets the all-governorates holder reach every governorate', function () {
    $this->actingAs(IntakeTestKit::manager())->get(route('admin.intake-tickets.index'))
        ->assertOk()->assertInertia(fn ($page) => $page->has('overview', 2));
});

it('lets the super admin through Gate::before', function () {
    $super = IntakeTestKit::userWith(['intake_tickets.manage']);
    $super->assignRole(Role::findOrCreate(RoleName::SuperAdmin->value, 'web'));

    $this->actingAs($super)->postJson(route('admin.intake-tickets.reveal', $this->foreignTicket->id))
        ->assertOk()->assertExactJson(['code' => '24681000']);
    $this->actingAs($super)->get(route('admin.intake-tickets.index'))
        ->assertOk()->assertInertia(fn ($page) => $page->has('overview', 2));
    expect(IntakeTicket::query()->count())->toBe(2);
});
