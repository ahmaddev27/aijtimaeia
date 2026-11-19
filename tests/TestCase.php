<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Laravel\Fortify\Features;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /** Parallel worktrees use aijtimaeia_testing_<n>; anything else may be the dev DB. */
    public static function isTestingDatabase(?string $name): bool
    {
        return $name !== null && preg_match('/_testing(_[a-z0-9]+)?$/', $name) === 1;
    }

    protected function setUp(): void
    {
        parent::setUp();

        $database = config('database.connections.'.config('database.default').'.database');

        if (! self::isTestingDatabase($database)) {
            throw new RuntimeException(
                "Refusing to run tests against database [{$database}]: its name must end with _testing or _testing_<n>."
            );
        }
    }

    protected function skipUnlessFortifyFeature(string $feature, ?string $message = null): void
    {
        if (! Features::enabled($feature)) {
            $this->markTestSkipped($message ?? "Fortify feature [{$feature}] is not enabled.");
        }
    }
}
