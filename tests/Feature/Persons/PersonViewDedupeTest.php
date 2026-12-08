<?php

use App\Jobs\RecordPersonView;
use App\Services\Persons\PersonViewService;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;

it('audits the next open when the first dispatch failed, instead of waiting out the dedupe window', function () {
    $bus = Mockery::mock(Dispatcher::class);
    $bus->shouldReceive('dispatch')->andThrow(new RuntimeException('queue down'));
    $this->app->instance(Dispatcher::class, $bus);

    expect(fn () => app(PersonViewService::class)->record(7, 3))->toThrow(RuntimeException::class);
    expect(Cache::has('person-view:3:7'))->toBeFalse();
});

it('still dedupes a repeated view within the window after a successful dispatch', function () {
    Bus::fake();

    app(PersonViewService::class)->record(7, 3);
    app(PersonViewService::class)->record(7, 3);

    Bus::assertDispatchedTimes(RecordPersonView::class, 1);
});
