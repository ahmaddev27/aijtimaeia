<?php

use App\Enums\IntakeTicketStatus;
use App\Models\Governorate;
use App\Models\Person;
use App\Support\ArabicNormalizer;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\CommittedData;
use Tests\Support\FakeViteManifest;
use Tests\Support\IntakeTestKit;

// InnoDB FULLTEXT only sees committed rows, so this cannot run inside a rolled-back transaction.
uses(DatabaseTruncation::class);

beforeEach(function () {
    CommittedData::track();
    FakeViteManifest::install();
    IntakeTestKit::useKey();
});
afterEach(fn () => FakeViteManifest::remove());
afterAll(fn () => CommittedData::purge());

function ticketUsedBy(Governorate $governorate, string $name): int
{
    $person = Person::factory()->create(['governorate_id' => $governorate->id, 'full_name' => $name, 'search_name' => ArabicNormalizer::forSearch($name)]);

    return IntakeTestKit::ticket($governorate, ['status' => IntakeTicketStatus::Used, 'used_at' => now(), 'used_person_id' => $person->id])->id;
}

it('finds the tickets a person used by name, in any word order, any subset and with hamza variants', function (string $search) {
    $governorate = Governorate::factory()->create();
    $wanted = ticketUsedBy($governorate, 'أحمد سهيل عبد الرحيم جبر');
    ticketUsedBy($governorate, 'سامر يوسف خليل');
    $viewer = IntakeTestKit::userWith(['intake_tickets.manage', 'member_requests.all_governorates', 'persons.view']);

    $this->actingAs($viewer)->get(route('admin.intake-tickets.index', ['governorate_id' => $governorate->id, 'person' => $search]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('tickets.data', 1)->where('tickets.data.0.id', $wanted));
})->with(['hamza' => 'احمد جبر', 'reversed' => 'جبر احمد', 'subset' => 'عبد الرحيم', 'short word' => 'سهيل جبر']);
