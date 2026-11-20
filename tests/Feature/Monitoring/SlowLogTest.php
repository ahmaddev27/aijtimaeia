<?php

use App\Models\User;
use App\Support\SlowQueryLogger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

uses(RefreshDatabase::class);

it('logs a query slower than 500 ms with its SQL and without bindings', function () {
    $secret = 'binding-must-not-be-logged';
    Log::spy();

    DB::select('select ? as value, sleep(0.6)', [$secret]);

    Log::shouldHaveReceived('warning')->withArgs(function (string $message, array $context) use ($secret) {
        return $message === 'slow_query'
            && str_contains($context['sql'], 'sleep(0.6)')
            && ! str_contains(json_encode($context), $secret);
    })->once();
});

it('does not log a fast query', function () {
    Log::spy();

    DB::select('select 1');

    Log::shouldNotHaveReceived('warning');
});

it('logs a slow request with the route name and internal user id only', function () {
    SlowQueryLogger::register(queryThresholdMs: 500, requestThresholdMs: 0);
    $user = User::factory()->create();
    Log::spy();

    $this->actingAs($user)->withoutVite()->get(route('dashboard'))->assertOk();

    Log::shouldHaveReceived('warning')->withArgs(function (string $message, array $context) use ($user) {
        return $message === 'slow_request'
            && $context['route'] === 'dashboard'
            && $context['user_id'] === $user->id
            && ! str_contains(json_encode($context, JSON_UNESCAPED_UNICODE), $user->name)
            && ! str_contains(json_encode($context), $user->username);
    })->once();
});
