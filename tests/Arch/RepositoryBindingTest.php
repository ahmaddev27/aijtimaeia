<?php

use App\Providers\RepositoryServiceProvider;

const CONTRACT_PREFIX = 'App\\Repositories\\Contracts\\';

it('binds every repository contract', function () {
    $contracts = appClasses('Repositories/Contracts', 'App\\Repositories\\Contracts');

    expect(array_diff($contracts, array_keys(RepositoryServiceProvider::BINDINGS)))->toBe([]);
});

it('resolves every contract to an implementation of that contract', function () {
    $wrong = array_filter(
        RepositoryServiceProvider::BINDINGS,
        fn (string $implementation, string $contract) => ! (app($contract) instanceof $implementation)
            || ! (app($contract) instanceof $contract),
        ARRAY_FILTER_USE_BOTH,
    );

    expect($wrong)->toBe([]);
});

it('binds every Eloquent repository to a contract', function () {
    $classes = appClasses('Repositories/Eloquent', 'App\\Repositories\\Eloquent');

    expect(array_diff($classes, array_values(RepositoryServiceProvider::BINDINGS)))->toBe([]);
});

it('makes every Eloquent repository implement a contract from the Contracts folder', function () {
    $classes = appClasses('Repositories/Eloquent', 'App\\Repositories\\Eloquent');

    $withoutContract = array_filter($classes, fn (string $class) => array_filter(
        class_implements($class),
        fn (string $interface) => str_starts_with($interface, CONTRACT_PREFIX),
    ) === []);

    expect($withoutContract)->toBe([]);
});
