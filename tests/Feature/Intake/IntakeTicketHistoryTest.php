<?php

use App\Enums\AuditEvent;
use App\Enums\AuditLogName;
use App\Enums\IntakeTicketStatus;
use App\Enums\SearchType;
use App\Models\Governorate;
use App\Models\IntakeTicket;
use App\Models\IntakeTicketBatch;
use App\Models\MemberRequest;
use App\Models\Person;
use App\Models\User;
use App\Repositories\Contracts\IntakeTicketAuditRepository;
use App\Repositories\Contracts\PersonSearchRepository;
use App\Services\Audit\AuditLogger;
use App\Services\Intake\IntakeTicketTimelineService;
use App\Services\Search\SearchQuery;
use App\Support\IntakePeriod;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\FakeNationalId;
use Tests\Support\FakeViteManifest;
use Tests\Support\IntakeTestKit;
use Tests\Support\PublicIntakeKit as Kit;

uses(RefreshDatabase::class);

beforeEach(function () {
    FakeViteManifest::install();
    IntakeTestKit::useKey();
    RateLimiter::clear('intake-verify-ip');
    $this->governorate = Governorate::factory()->create(['intake_open' => true]);
    $this->maker = User::factory()->create(['name' => 'مولد التذاكر']);
    $this->viewer = IntakeTestKit::userWith(['intake_tickets.manage', 'member_requests.all_governorates', 'persons.view']);
    $this->blind = IntakeTestKit::userWith(['intake_tickets.manage', 'member_requests.all_governorates']);
    $this->person = Person::factory()->create(['governorate_id' => $this->governorate->id, 'full_name' => 'سالم خالد منصور']);
    $this->batch = IntakeTicketBatch::query()->create([
        'governorate_id' => $this->governorate->id, 'period' => IntakePeriod::toDate(IntakePeriod::current()), 'ticket_count' => 3, 'created_by' => $this->maker->id,
    ]);
    $this->make = fn (array $state = []) => IntakeTestKit::ticket($this->governorate, ['created_by' => $this->maker->id, 'batch_id' => $this->batch->id, ...$state]);
    $this->page = fn (User $user, array $query = []) => $this->actingAs($user)
        ->get(route('admin.intake-tickets.index', ['governorate_id' => $this->governorate->id, ...$query]));
});

afterEach(fn () => FakeViteManifest::remove());

function usedTicket(object $test, array $state = []): IntakeTicket
{
    $ticket = ($test->make)(['status' => IntakeTicketStatus::Used, 'used_at' => now(), 'used_person_id' => $test->person->id, ...$state]);
    $request = MemberRequest::factory()->added()->create(['governorate_id' => $test->governorate->id, 'person_id' => $test->person->id, 'ticket_id' => $ticket->id]);

    return tap($ticket)->update(['used_request_id' => $request->id]);
}

it('shows who generated, used and revoked each ticket and its failed attempts', function () {
    $used = usedTicket($this);
    ($this->make)(['status' => IntakeTicketStatus::Revoked, 'revoked_at' => now(), 'revoked_by' => $this->maker->id]);
    ($this->make)(['failed_attempts' => 2, 'last_failed_at' => now()]);

    ($this->page)($this->viewer)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('tickets.data', 3)
        ->has('tickets.data.2', fn (Assert $row) => $row->where('id', $used->id)
            ->where('generated.by', 'مولد التذاكر')
            ->where('used.person.name', 'سالم خالد منصور')->where('used.person.national_id', $this->person->national_id)
            ->where('used.request_id', $used->fresh()->used_request_id)
            ->where('revoked', null)->etc())
        ->where('tickets.data.1.revoked.by', 'مولد التذاكر')
        ->where('tickets.data.0.failed_attempts', 2)->has('tickets.data.0.last_failed_at'));
});

it('hides the name and national id of whoever used a ticket from a user who may not see persons', function () {
    usedTicket($this);

    $response = ($this->page)($this->blind);

    $response->assertOk()->assertInertia(fn (Assert $page) => $page->where('tickets.data.0.used.person', null)->where('canFilterByPerson', false));
    expect($response->getContent())->not->toContain($this->person->national_id)->not->toContain('سالم خالد منصور');
});

it('refuses the person filter to a user who may not see persons', function () {
    ($this->page)($this->blind, ['person' => $this->person->national_id])->assertSessionHasErrors('person');
});

it('finds the ticket a person used by national id', function () {
    $used = usedTicket($this);
    ($this->make)();

    ($this->page)($this->viewer, ['person' => $this->person->national_id])
        ->assertInertia(fn (Assert $page) => $page->has('tickets.data', 1)->where('tickets.data.0.id', $used->id));
});

it('finds nothing for a person search that is too short to mean anything', function () {
    usedTicket($this);

    ($this->page)($this->viewer, ['person' => '12'])->assertInertia(fn (Assert $page) => $page->has('tickets.data', 0));
});

it('filters by the user who generated the tickets', function () {
    $mine = ($this->make)();
    ($this->make)(['created_by' => $this->viewer->id]);

    ($this->page)($this->viewer, ['created_by' => $this->maker->id])
        ->assertInertia(fn (Assert $page) => $page->has('tickets.data', 1)->where('tickets.data.0.id', $mine->id)->where('filters.created_by', $this->maker->id));
});

it('filters by the day of use, both ends included', function () {
    $early = usedTicket($this, ['used_at' => '2026-12-10 09:00:00']);
    $inside = usedTicket($this, ['used_at' => '2026-12-12 20:00:00']);
    usedTicket($this, ['used_at' => '2026-12-15 09:00:00']);
    ($this->make)();

    ($this->page)($this->viewer, ['used_from' => '2026-12-10', 'used_to' => '2026-12-12'])
        ->assertInertia(fn (Assert $page) => $page->has('tickets.data', 2)->where('tickets.data.0.id', $inside->id)->where('tickets.data.1.id', $early->id));
});

it('rejects a range that ends before it starts', function () {
    ($this->page)($this->viewer, ['used_from' => '2026-12-12', 'used_to' => '2026-12-10'])->assertSessionHasErrors('used_to');
});

it('keeps a governorate user to their own governorate', function () {
    $other = Governorate::factory()->create();
    $scoped = IntakeTestKit::scopedManager($other);
    ($this->make)();

    ($this->page)($scoped)->assertForbidden();
});

it('records the count and time of a failed verification and never the id that was typed', function () {
    $ticket = IntakeTestKit::ticket($this->governorate, ['created_by' => $this->maker->id], Kit::CODE);
    $typed = FakeNationalId::withChecksum();

    $this->post(Kit::url('verify'), ['code' => Kit::CODE, 'national_id' => $typed]);

    $fresh = $ticket->fresh();
    expect($fresh->failed_attempts)->toBe(1)->and($fresh->last_failed_at)->not->toBeNull();
    $dump = json_encode(DB::table('intake_tickets')->get()).json_encode(DB::table('activity_log')->get());
    expect($dump)->not->toContain($typed);
});

it('tells the story of a ticket in order, from the audit log and the ticket row', function () {
    $ticket = usedTicket($this, ['used_at' => now()->addMinutes(2), 'failed_attempts' => 1, 'last_failed_at' => now()->addMinute()]);
    $this->actingAs($this->maker);
    app(AuditLogger::class)->event(AuditLogName::Intake, AuditEvent::Viewed, $ticket, ['ticket_id' => $ticket->id]);
    app(AuditLogger::class)->event(AuditLogName::Intake, AuditEvent::Updated, $ticket, ['fields' => ['note']]);
    $ticket->update(['status' => IntakeTicketStatus::Revoked, 'revoked_at' => now()->addMinutes(3), 'revoked_by' => null]);

    ($this->page)($this->viewer, ['ticket_id' => $ticket->id])->assertOk()->assertInertia(fn (Assert $page) => $page
        ->missing('timeline')
        ->loadDeferredProps('timeline', fn (Assert $props) => $props->has('timeline', 6)
            ->where('timeline.0.kind', 'generated')->where('timeline.0.by', 'مولد التذاكر')
            ->where('timeline.1.kind', 'viewed')->where('timeline.1.by', 'مولد التذاكر')
            ->where('timeline.2.kind', 'note_changed')
            ->where('timeline.3.kind', 'failed_attempts')
            ->where('timeline.4.kind', 'used')
            ->where('timeline.5.kind', 'revoked')->where('timeline.5.by', null)));
});

it('puts the used person in the timeline only for a user who may see persons', function () {
    $ticket = usedTicket($this);
    $detail = fn (User $user) => collect(app(IntakeTicketTimelineService::class)->for($user, $ticket->id))->firstWhere('kind', 'used')['detail'];

    expect($detail($this->viewer))->toContain('سالم خالد منصور')->and($detail($this->blind))->not->toContain('سالم خالد منصور')->not->toContain($this->person->national_id);
});

it('answers 403 for the timeline of a ticket of another governorate or one that does not exist', function () {
    $other = Governorate::factory()->create();
    $foreign = IntakeTestKit::ticket($other);
    $scoped = IntakeTestKit::scopedManager($this->governorate);
    $service = app(IntakeTicketTimelineService::class);

    expect(fn () => $service->for($scoped, $foreign->id))->toThrow(AuthorizationException::class)
        ->and(fn () => $service->for($scoped, 999999))->toThrow(AuthorizationException::class);
});

it('reads the names of a whole page with one query for staff and one for persons', function () {
    foreach (range(1, 6) as $i) {
        usedTicket($this, ['created_by' => User::factory()->create()->id]);
    }
    $queries = [];
    DB::listen(function ($query) use (&$queries): void {
        $queries[] = $query->sql;
    });

    ($this->page)($this->viewer)->assertOk();

    $named = fn (string $table) => count(array_filter($queries, fn (string $sql): bool => str_contains($sql, 'from `'.$table.'`') && ! str_contains($sql, 'permission')));
    expect($named('persons'))->toBe(1);
    expect(count(array_filter($queries, fn (string $sql): bool => str_contains($sql, 'from `users` where `id` in'))))->toBe(2); // the ticket rows, and the batch history beside them
});

it('still finds the ticket of a person deleted later, in this filter only', function () {
    $used = usedTicket($this);
    $this->person->delete();

    ($this->page)($this->viewer, ['person' => $this->person->national_id])
        ->assertInertia(fn (Assert $page) => $page->has('tickets.data', 1)->where('tickets.data.0.id', $used->id));

    $search = app(PersonSearchRepository::class);
    $query = new SearchQuery(SearchType::NationalId, $this->person->national_id);

    expect($search->personIdsQuery($query)->count())->toBe(0)
        ->and($search->personIdsQuery($query, withTrashed: true)->count())->toBe(1);
});

it('reads the newest hundred audit entries of a ticket, not the oldest', function () {
    $ticket = ($this->make)();
    $base = now()->subDays(2)->startOfMinute();
    $rows = [];

    foreach (range(1, 105) as $minute) {
        $rows[] = [
            'log_name' => AuditLogName::Intake->value, 'description' => 'viewed', 'event' => AuditEvent::Viewed->value,
            'subject_type' => $ticket->getMorphClass(), 'subject_id' => $ticket->id,
            'created_at' => $base->copy()->addMinutes($minute), 'updated_at' => $base->copy()->addMinutes($minute),
        ];
    }
    DB::table('activity_log')->insert($rows);

    $entries = app(IntakeTicketAuditRepository::class)->entriesOf($ticket->id, 100);
    $times = array_map(fn (array $entry): string => $entry['created_at']->toDateTimeString(), $entries);

    expect($entries)->toHaveCount(100)
        ->and($times)->toContain($base->copy()->addMinutes(105)->toDateTimeString())
        ->and($times)->not->toContain($base->copy()->addMinutes(1)->toDateTimeString())
        ->and($times)->not->toContain($base->copy()->addMinutes(5)->toDateTimeString())
        ->and($times)->toContain($base->copy()->addMinutes(6)->toDateTimeString());
});
