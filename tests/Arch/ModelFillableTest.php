<?php

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Both styles are allowed: the $fillable property or the #[Fillable([...])] attribute (User uses the attribute).
 * Never an empty list, and never $guarded = [] (which opens every column to mass assignment).
 */
function declaresExplicitFillable(ReflectionClass $class): bool
{
    $attributes = $class->getAttributes(Fillable::class);
    if ($attributes !== [] && ($attributes[0]->getArguments()[0] ?? []) !== []) {
        return true;
    }

    $defaults = $class->getDefaultProperties();

    return ($defaults['fillable'] ?? []) !== [] && $class->getProperty('fillable')->getDeclaringClass()->getName() === $class->getName();
}

function declaresOpenGuard(ReflectionClass $class): bool
{
    return ($class->getDefaultProperties()['guarded'] ?? ['*']) === [];
}

it('declares fillable fields explicitly on every model', function () {
    $missing = [];
    foreach (appClasses('Models', 'App\\Models') as $model) {
        $class = new ReflectionClass($model);
        if ($class->isSubclassOf(Model::class) && ! declaresExplicitFillable($class)) {
            $missing[] = $model;
        }
    }

    expect($missing)->toBe([]);
});

it('never opens mass assignment with an empty guarded list', function () {
    $open = [];
    foreach (appClasses('Models', 'App\\Models') as $model) {
        if (declaresOpenGuard(new ReflectionClass($model))) {
            $open[] = $model;
        }
    }

    expect($open)->toBe([]);
});

it('detects a model without explicit fillable fields', function () {
    $bare = new class extends Model {};
    $open = new class extends Model
    {
        protected $guarded = [];
    };
    $property = new class extends Model
    {
        protected $fillable = ['name'];
    };

    expect(declaresExplicitFillable(new ReflectionClass($bare)))->toBeFalse()
        ->and(declaresOpenGuard(new ReflectionClass($open)))->toBeTrue()
        ->and(declaresExplicitFillable(new ReflectionClass($property)))->toBeTrue();
});
