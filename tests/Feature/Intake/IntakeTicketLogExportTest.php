<?php

use App\Enums\IntakeTicketStatus;
use App\Models\Governorate;
use App\Models\Person;
use App\Models\User;
use App\Support\IntakePeriod;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\IntakeTestKit;

uses(RefreshDatabase::class);

const LOG_USED_CODE = '33333300';

beforeEach(function () {
    IntakeTestKit::useKey();
    RateLimiter::clear('export');
    $this->governorate = Governorate::factory()->create();
    $this->maker = User::factory()->create(['name' => 'مولد التذاكر']);
    $this->person = Person::factory()->create(['governorate_id' => $this->governorate->id, 'full_name' => 'سالم خالد منصور']);
    $this->viewer = IntakeTestKit::userWith(['intake_tickets.manage', 'member_requests.all_governorates', 'persons.view']);
    $this->blind = IntakeTestKit::userWith(['intake_tickets.manage', 'member_requests.all_governorates']);
    IntakeTestKit::ticket($this->governorate, [
        'status' => IntakeTicketStatus::Used, 'used_at' => now(), 'used_person_id' => $this->person->id, 'created_by' => $this->maker->id, 'note' => 'desk',
    ], LOG_USED_CODE);
    IntakeTestKit::ticket($this->governorate, ['status' => IntakeTicketStatus::Revoked, 'revoked_at' => now(), 'failed_attempts' => 3, 'last_failed_at' => now()], '44444400');
    $this->query = ['type' => 'intake_ticket_log', 'governorate_id' => $this->governorate->id, 'period' => IntakePeriod::toMonth(IntakePeriod::current())];
    $this->export = fn (User $user, array $more = []) => $this->actingAs($user)->get(route('exports.download', $this->query + $more));
});

it('writes who generated, used and revoked each ticket, and never a ticket number', function () {
    $response = ($this->export)($this->viewer);
    $rows = IntakeTestKit::sheetRows($response->streamedContent());
    $text = json_encode($rows, JSON_UNESCAPED_UNICODE);

    $response->assertOk();
    expect($rows)->toHaveCount(3)
        ->and($text)->toContain('مولد التذاكر')->toContain('سالم خالد منصور')->toContain($this->person->national_id)->toContain('تلقائياً')
        ->and($text)->not->toContain(LOG_USED_CODE)->not->toContain('44444400');
});

it('leaves the name and national id of whoever used a ticket out for a user who may not see persons', function () {
    $text = json_encode(IntakeTestKit::sheetRows(($this->export)($this->blind)->streamedContent()), JSON_UNESCAPED_UNICODE);

    expect($text)->toContain('مولد التذاكر')->not->toContain('سالم خالد منصور')->not->toContain($this->person->national_id);
});

it('exports under the same filters as the list', function () {
    $rows = IntakeTestKit::sheetRows(($this->export)($this->viewer, ['status' => 'used', 'created_by' => $this->maker->id])->streamedContent());

    expect($rows)->toHaveCount(2)->and(json_encode($rows, JSON_UNESCAPED_UNICODE))->not->toContain('تلقائياً');
});

it('audits the export with the filter keys and the row count only', function () {
    ($this->export)($this->viewer, ['person' => $this->person->national_id])->streamedContent();

    $entry = Activity::query()->where('log_name', 'export')->latest('id')->first();
    expect($entry->properties['table'])->toBe('intake_ticket_log')
        ->and($entry->properties['rows'])->toBe(2)
        ->and($entry->toJson())->not->toContain($this->person->national_id)->not->toContain(LOG_USED_CODE);
});

it('forbids the export without the manage permission, for another governorate, and the person filter without persons.view', function () {
    $this->actingAs(IntakeTestKit::userWith(['member_requests.view']))->get(route('exports.download', $this->query))->assertForbidden();
    ($this->export)(IntakeTestKit::scopedManager(Governorate::factory()->create()))->assertForbidden();
    ($this->export)($this->blind, ['person' => $this->person->national_id])->assertStatus(422)->assertJsonValidationErrors('person');
});
