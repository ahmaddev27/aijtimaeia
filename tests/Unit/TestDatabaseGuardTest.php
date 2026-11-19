<?php

use Tests\TestCase;

it('accepts testing database names', function (string $name) {
    expect(TestCase::isTestingDatabase($name))->toBeTrue();
})->with(['aijtimaeia_testing', 'aijtimaeia_testing_7']);

it('rejects names that could be the dev database', function (?string $name) {
    expect(TestCase::isTestingDatabase($name))->toBeFalse();
})->with(['aijtimaeia', 'aijtimaeia_testing_', 'testing_aijtimaeia', null]);
