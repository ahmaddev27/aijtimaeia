<?php

use Tests\TestCase;

pest()->extend(TestCase::class)->in('Feature', 'Unit', 'Arch', 'Perf');

/**
 * Class names found under app/<directory>, including its sub-folders, for tests that scan a layer.
 *
 * @return list<class-string>
 */
function appClasses(string $directory, string $namespace): array
{
    $root = app_path($directory);
    $classes = [];
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));

    foreach ($files as $file) {
        if ($file->getExtension() !== 'php') {
            continue;
        }

        $relative = substr($file->getPathname(), strlen($root) + 1, -strlen('.php'));
        $classes[] = $namespace.'\\'.str_replace(DIRECTORY_SEPARATOR, '\\', $relative);
    }

    sort($classes);

    return $classes;
}
