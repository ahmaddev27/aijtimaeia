<?php

use App\Enums\AuditEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

it('stamps last_login_at on a successful login without touching updated_at or the audit log', function () {
    $this->freezeTime();
    $user = User::factory()->create(['username' => 'last.login', 'last_login_at' => null]);
    $updatedAt = $user->fresh()->updated_at;
    $this->travel(5)->minutes();

    $this->post(route('login.store'), ['username' => 'last.login', 'password' => 'password'])->assertRedirect();

    $fresh = $user->fresh();
    expect($fresh->last_login_at?->toIso8601String())->toBe(now()->toIso8601String())
        ->and($fresh->updated_at?->toIso8601String())->toBe($updatedAt?->toIso8601String())
        ->and(Activity::query()->where('event', '!=', AuditEvent::Login->value)->count())->toBe(0);
});

it('leaves last_login_at empty after a failed login', function () {
    $user = User::factory()->create(['username' => 'last.login', 'last_login_at' => null]);

    $this->post(route('login.store'), ['username' => 'last.login', 'password' => 'wrong-password']);

    expect($user->fresh()->last_login_at)->toBeNull();
});
