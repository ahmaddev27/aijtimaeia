<?php

use Tests\TestCase;

pest()->extend(TestCase::class)->in('Feature', 'Unit', 'Arch');

/**
 * Class names found under app/<directory>, for tests that scan a layer.
 *
 * @return list<class-string>
 */
function appClasses(string $directory, string $namespace): array
{
    $files = glob(app_path($directory).'/*.php') ?: [];

    return array_map(
        fn (string $file) => $namespace.'\\'.basename($file, '.php'),
        $files,
    );
}
