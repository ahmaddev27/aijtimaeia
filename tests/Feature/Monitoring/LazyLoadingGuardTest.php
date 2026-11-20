<?php

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\LazyLoadingViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

class LazyLoadingProbe extends Model
{
    protected $table = 'users';

    public function sameRows(): HasMany
    {
        return $this->hasMany(self::class, 'id', 'id');
    }
}

it('prevents lazy loading outside production', function () {
    expect(Model::preventsLazyLoading())->toBeTrue();
});

it('throws on a lazily loaded relation (N+1)', function () {
    User::factory()->count(2)->create();

    $first = LazyLoadingProbe::query()->get()->first();

    expect(fn () => $first->sameRows)->toThrow(LazyLoadingViolationException::class);
});

it('allows an eager loaded relation', function () {
    User::factory()->count(2)->create();

    $first = LazyLoadingProbe::query()->with('sameRows')->get()->first();

    expect($first->sameRows)->toHaveCount(1);
});
