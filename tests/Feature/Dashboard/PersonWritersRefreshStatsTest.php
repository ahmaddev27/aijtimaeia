<?php

use App\Jobs\RefreshDashboardStatsJob;
use App\Models\Person;
use App\Models\User;
use App\Services\PersonService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->actingAs(User::factory()->create());
    Queue::fake();
});

it('refreshes the dashboard stats after PersonService::create', function () {
    app(PersonService::class)->create(['full_name' => 'شخص اختبار']);

    Queue::assertPushed(RefreshDashboardStatsJob::class, 1);
});

it('refreshes the dashboard stats after PersonService::update', function () {
    $person = Person::factory()->create();
    Queue::fake();

    app(PersonService::class)->update($person, ['full_name' => 'اسم جديد للاختبار']);

    Queue::assertPushed(RefreshDashboardStatsJob::class, 1);
});

it('queues nothing when PersonService::update changes no value', function () {
    $person = Person::factory()->create();
    Queue::fake();

    app(PersonService::class)->update($person, ['full_name' => $person->full_name]);

    Queue::assertNothingPushed();
});
